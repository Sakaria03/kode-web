<?php


require_once __DIR__ . '/config.php';

if (php_sapi_name() !== 'cli') {
    die("Jalankan via CLI: php mqtt_bridge.php\n");
}
if (!file_exists(__DIR__ . '/vendor/autoload.php')) {
    die("Jalankan dulu: composer require bluerhinos/phpmqtt\n");
}

require __DIR__ . '/vendor/autoload.php';

function log_msg(string $msg): void {
    echo '[' . date('H:i:s') . '] ' . $msg . PHP_EOL;
}

function isGoneAway(\PDOException $e): bool {
    $code = (int)$e->errorInfo[1];
    return $code === 2006 || $code === 2013;
}

function newPDO(): PDO {
    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => 5,
    ]);
    log_msg("DB koneksi baru dibuat (" . DB_HOST . "/" . DB_NAME . ")");
    return $pdo;
}

function bridgeDB(bool $forceNew = false): PDO {
    static $pdo = null;
    if ($forceNew || $pdo === null) {
        $pdo = newPDO();
    }
    return $pdo;
}

function withDB(callable $fn) {
    try {
        return $fn(bridgeDB());
    } catch (\PDOException $e) {
        if (isGoneAway($e)) {
            log_msg("DB gone away — reconnect dan retry...");
            try {
                return $fn(bridgeDB(true));
            } catch (\PDOException $e2) {
                log_msg("DB retry gagal: " . $e2->getMessage());
                throw $e2;
            }
        }
        throw $e;
    }
}

if (!defined('MQTT_TOPIC_TIMESYNC')) {
    define('MQTT_TOPIC_TIMESYNC', 'gkkd/rfid/timesync');
}

$broker       = MQTT_BROKER;
$port         = MQTT_PORT;
$clientId     = 'gkkd_bridge_' . uniqid();
$subQos       = 1;
$pubQos       = 1;
$scanCache    = [];
$scanCacheTTL = 1.5;

log_msg("Bridge v11 | sub QoS:{$subQos} pub QoS:{$pubQos} | {$broker}:{$port}");

try {
    bridgeDB();
    log_msg("DB startup OK");
} catch (\PDOException $e) {
    log_msg("FATAL: Tidak bisa konek DB — " . $e->getMessage());
    exit(1);
}

while (true) {
    $mqtt = new Bluerhinos\phpMQTT($broker, $port, $clientId);

    if (!$mqtt->connect(true)) {
        log_msg("Gagal konek broker, retry 5 detik...");
        sleep(5);
        continue;
    }

    log_msg("Terhubung ke broker MQTT");

    
    $mqtt->subscribe([
        MQTT_TOPIC_RFID => ['qos' => $subQos, 'function' => 'handleRFID'],
        MQTT_TOPIC_SYNC => ['qos' => $subQos, 'function' => 'handleSyncOffline'],
    ], 0);

    publishTimeSync();

    while ($mqtt->proc(true)) {
        $now = microtime(true);
        foreach ($GLOBALS['scanCache'] as $uid => $t) {
            if (($now - $t) >= $GLOBALS['scanCacheTTL']) {
                unset($GLOBALS['scanCache'][$uid]);
            }
        }
        usleep(25000);
    }

    log_msg("Koneksi broker terputus, reconnect 3 detik...");
    $mqtt->close();
    sleep(3);
}

function handleRFID(string $topic, string $payload): void {
    global $mqtt, $pubQos;

    log_msg("<< {$payload}");

    $data = json_decode($payload, true);

    if (!is_array($data)) {
        $data = ['uid' => trim($payload), 'sesi_id' => 0];
    }

    $uid    = strtoupper(str_replace([':', ' ', '-'], '', trim($data['uid'] ?? '')));
    $sesiId = (int)($data['sesi_id'] ?? 0);

    if (!$uid) {
        log_msg("ERROR: UID kosong, abaikan");
        return;
    }

    $now = microtime(true);
    if (isset($GLOBALS['scanCache'][$uid]) &&
        ($now - $GLOBALS['scanCache'][$uid]) < $GLOBALS['scanCacheTTL']) {
        log_msg("DEBOUNCE: {$uid} — abaikan");
        return;
    }
    $GLOBALS['scanCache'][$uid] = $now;

    try {
        $sesiId = withDB(function($db) use ($sesiId) {
            if ($sesiId > 0) return $sesiId;
            $st  = $db->query("SELECT id FROM sesi_ibadah WHERE status='aktif' ORDER BY id DESC LIMIT 1");
            $row = $st->fetch();
            return $row ? (int)$row['id'] : 0;
        });

        if (!$sesiId) {
            publishStatus(['status' => 'no_session', 'uid' => $uid, 'ts' => time()]);
            log_msg("ERROR: Tidak ada sesi aktif");
            return;
        }

        $anggota = withDB(function($db) use ($uid) {
            $st = $db->prepare("
                SELECT a.id, a.nama, a.id_persekutuan, p.nama AS nama_persekutuan
                FROM anggota a
                LEFT JOIN persekutuan p ON p.id = a.id_persekutuan
                WHERE a.rfid_uid = ? AND a.aktif = 1
                LIMIT 1
            ");
            $st->execute([$uid]);
            return $st->fetch();
        });

        if (!$anggota) {
            publishStatus(['status' => 'unknown', 'uid' => $uid, 'waktu' => date('H:i:s'), 'ts' => time()]);
            log_msg("UNKNOWN: {$uid}");
            return;
        }

        $isDuplicate = withDB(function($db) use ($sesiId, $anggota) {
            $st = $db->prepare("SELECT id FROM absensi WHERE id_sesi = ? AND id_anggota = ? LIMIT 1");
            $st->execute([$sesiId, $anggota['id']]);
            return (bool)$st->fetch();
        });

        if ($isDuplicate) {
            publishStatus([
                'status' => 'duplicate',
                'uid'    => $uid,
                'nama'   => mb_substr($anggota['nama'], 0, 20),
                'waktu'  => date('H:i:s'),
                'ts'     => time()
            ]);
            log_msg("DUPLIKAT: {$anggota['nama']}");
            return;
        }

        $waktuServer = date('H:i:s');
        $tglServer   = date('Y-m-d');

        try {
            withDB(function($db) use ($sesiId, $anggota, $uid, $tglServer, $waktuServer) {
                $db->prepare("
                    INSERT INTO absensi
                    (id_sesi, id_anggota, rfid_uid, id_persekutuan, metode, tanggal, waktu_absen)
                    VALUES (?, ?, ?, ?, 'rfid', ?, CONCAT(?, ' ', ?))
                ")->execute([
                    $sesiId,
                    $anggota['id'],
                    $uid,
                    $anggota['id_persekutuan'],
                    $tglServer,
                    $tglServer,
                    $waktuServer,
                ]);
            });
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                publishStatus([
                    'status' => 'duplicate',
                    'uid'    => $uid,
                    'nama'   => mb_substr($anggota['nama'], 0, 20),
                    'waktu'  => $waktuServer,
                    'ts'     => time()
                ]);
                log_msg("DUPLIKAT (UNIQUE constraint): {$anggota['nama']}");
                return;
            }
            log_msg("INSERT ERROR [" . $e->getCode() . "]: " . $e->getMessage());
            return;
        }

        publishStatus([
            'status'      => 'success',
            'uid'         => $uid,
            'nama'        => mb_substr($anggota['nama'], 0, 20),
            'persekutuan' => mb_substr($anggota['nama_persekutuan'] ?? '', 0, 20),
            'waktu'       => $waktuServer,
            'ts'          => time(),
        ]);
        log_msg("OK: {$anggota['nama']} @ {$tglServer} {$waktuServer} (waktu server)");

    } catch (\PDOException $e) {
        log_msg("PDO ERROR [" . $e->getCode() . "]: " . $e->getMessage());
    }
}

function handleSyncOffline(string $topic, string $payload): void {
    log_msg("[SYNC] << {$payload}");

    $data = json_decode($payload, true);

    if (!is_array($data)) {
        log_msg("[SYNC] ERROR: Payload tidak valid, abaikan");
        return;
    }

    $uid       = strtoupper(str_replace([':', ' ', '-'], '', trim($data['uid'] ?? '')));
    $timestamp = trim($data['timestamp'] ?? ''); // format: "2024-01-15 08:30:00"
    $source    = trim($data['source'] ?? 'offline_sync');

    if (!$uid) {
        log_msg("[SYNC] ERROR: UID kosong, abaikan");
        return;
    }

    $tglAbsen   = date('Y-m-d');
    $waktuAbsen = date('H:i:s');

    if ($timestamp && preg_match('/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2}:\d{2})$/', $timestamp, $m)) {
        $tglAbsen   = $m[1]; 
        $waktuAbsen = $m[2]; 
        log_msg("[SYNC] Timestamp asli dipakai: {$tglAbsen} {$waktuAbsen}");
    } else {
        log_msg("[SYNC] Timestamp tidak valid ('{$timestamp}'), pakai waktu sekarang");
    }

   
    $cacheKey = $uid . '_' . $tglAbsen . '_' . $waktuAbsen;
    $now      = microtime(true);
    if (isset($GLOBALS['scanCache'][$cacheKey]) &&
        ($now - $GLOBALS['scanCache'][$cacheKey]) < 10.0) { 
        log_msg("[SYNC] DEBOUNCE: {$uid} @ {$tglAbsen} {$waktuAbsen} — sudah diproses");
        return;
    }

    $GLOBALS['scanCache'][$cacheKey] = $now;

    try {
        $sesiId = withDB(function($db) use ($tglAbsen) {
            $st = $db->prepare("
                SELECT id FROM sesi_ibadah
                WHERE tanggal = ? AND status = 'aktif'
                ORDER BY id DESC LIMIT 1
            ");
            $st->execute([$tglAbsen]);
            $row = $st->fetch();
            if ($row) return (int)$row['id'];

            $st = $db->prepare("
                SELECT id FROM sesi_ibadah
                WHERE tanggal = ?
                ORDER BY id DESC LIMIT 1
            ");
            $st->execute([$tglAbsen]);
            $row = $st->fetch();
            if ($row) return (int)$row['id'];

            $st = $db->query("SELECT id FROM sesi_ibadah WHERE status='aktif' ORDER BY id DESC LIMIT 1");
            $row = $st->fetch();
            return $row ? (int)$row['id'] : 0;
        });

        if (!$sesiId) {
            log_msg("[SYNC] Tidak ada sesi untuk tanggal {$tglAbsen}, UID {$uid} diabaikan");
            return;
        }

        $anggota = withDB(function($db) use ($uid) {
            $st = $db->prepare("
                SELECT a.id, a.nama, a.id_persekutuan, p.nama AS nama_persekutuan
                FROM anggota a
                LEFT JOIN persekutuan p ON p.id = a.id_persekutuan
                WHERE a.rfid_uid = ? AND a.aktif = 1
                LIMIT 1
            ");
            $st->execute([$uid]);
            return $st->fetch();
        });

        if (!$anggota) {
            log_msg("[SYNC] UNKNOWN UID: {$uid} — tidak terdaftar, diabaikan");
            return;
        }

        $isDuplicate = withDB(function($db) use ($sesiId, $anggota) {
            $st = $db->prepare("SELECT id FROM absensi WHERE id_sesi = ? AND id_anggota = ? LIMIT 1");
            $st->execute([$sesiId, $anggota['id']]);
            return (bool)$st->fetch();
        });

        if ($isDuplicate) {
            log_msg("[SYNC] DUPLIKAT: {$anggota['nama']} sudah absen di sesi {$sesiId}, skip");
            return;
        }
        $waktuAbsenFull = $tglAbsen . ' ' . $waktuAbsen; 

        try {
            withDB(function($db) use ($sesiId, $anggota, $uid, $tglAbsen, $waktuAbsenFull) {
                
                $db->prepare("
                    INSERT INTO absensi
                        (id_sesi, id_anggota, rfid_uid, id_persekutuan, metode, tanggal, waktu_absen)
                    VALUES
                        (?, ?, ?, ?, 'rfid', ?, ?)
                ")->execute([
                    $sesiId,
                    $anggota['id'],
                    $uid,
                    $anggota['id_persekutuan'],
                    $tglAbsen,
                    $waktuAbsenFull,   
                ]);
            });
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                log_msg("[SYNC] DUPLIKAT (UNIQUE constraint): {$anggota['nama']}, skip");
                return;
            }
            log_msg("[SYNC] INSERT ERROR [" . $e->getCode() . "]: " . $e->getMessage());
            return;
        }

        log_msg("[SYNC] OK: {$anggota['nama']} @ {$tglAbsen} {$waktuAbsen} → sesi {$sesiId}");

        publishStatus([
            'status'      => 'success',
            'uid'         => $uid,
            'nama'        => mb_substr($anggota['nama'], 0, 20),
            'persekutuan' => mb_substr($anggota['nama_persekutuan'] ?? '', 0, 20),
            'waktu'       => $waktuAbsen,
            'ts'          => time(),
            'source'      => 'offline_sync',
        ]);

    } catch (\PDOException $e) {
        log_msg("[SYNC] PDO ERROR [" . $e->getCode() . "]: " . $e->getMessage());
    }
}

function publishStatus(array $data): void {
    global $mqtt, $pubQos;
    $json = json_encode($data, JSON_UNESCAPED_UNICODE);
    $mqtt->publish(MQTT_TOPIC_STATUS, $json, false, $pubQos);
    log_msg(">> " . $json);
}

function publishTimeSync(): void {
    global $mqtt, $pubQos;
    $now  = time();
    $data = [
        'unix'     => $now,
        'datetime' => date('Y-m-d H:i:s', $now),
        'date'     => date('Y-m-d', $now),
        'time'     => date('H:i:s', $now),
    ];
    $json = json_encode($data);
    $mqtt->publish(MQTT_TOPIC_TIMESYNC, $json, false, $pubQos);
    log_msg("[TIMESYNC] Kirim waktu server: " . $data['datetime']);
}