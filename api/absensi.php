<?php


require_once '../config.php';
requireLogin();

$action = clean($_POST['action'] ?? '');
$db = getDB();

switch ($action) {

    case 'scan_rfid':
        $uid    = strtoupper(clean($_POST['uid'] ?? ''));
        $idSesi = (int)($_POST['id_sesi'] ?? 0);

        if (!$uid) {
            jsonResponse(['success' => false, 'message' => 'UID kartu tidak valid']);
        }

        if (!$idSesi) {
            jsonResponse(['success' => false, 'message' => 'Pilih sesi ibadah terlebih dahulu']);
        }

        $stmt = $db->prepare("
            SELECT a.*, p.nama as persekutuan FROM anggota a
            LEFT JOIN persekutuan p ON a.id_persekutuan = p.id
            WHERE a.rfid_uid = ? AND a.aktif = 1
        ");
        $stmt->execute([$uid]);
        $anggota = $stmt->fetch();

        if (!$anggota) {
            
            jsonResponse([
                'success' => false,
                'type'    => 'unknown',
                'message' => "Kartu RFID '$uid' tidak terdaftar. Silakan daftarkan kartu terlebih dahulu.",
                'uid'     => $uid,
            ]);
        }
        $stmtCek = $db->prepare("SELECT id FROM absensi WHERE id_sesi = ? AND id_anggota = ? LIMIT 1");
        $stmtCek->execute([$idSesi, $anggota['id']]);
        if ($stmtCek->fetch()) {
            jsonResponse([
                'success' => false,
                'type'    => 'duplicate',
                'message' => $anggota['nama'] . ' sudah absen di sesi ini',
                'nama'    => $anggota['nama'],
                'uid'     => $uid,
            ]);
        }

        
        try {
            $stmt = $db->prepare("
                INSERT INTO absensi (id_sesi, id_anggota, rfid_uid, id_persekutuan, metode, tanggal)
                VALUES (?, ?, ?, ?, 'rfid', CURDATE())
            ");
            $stmt->execute([$idSesi, $anggota['id'], $uid, $anggota['id_persekutuan']]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
              
                jsonResponse([
                    'success' => false,
                    'type'    => 'duplicate',
                    'message' => $anggota['nama'] . ' sudah absen di sesi ini',
                    'nama'    => $anggota['nama'],
                    'uid'     => $uid,
                ]);
            }
            jsonResponse(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
        }

        jsonResponse([
            'success' => true,
            'message' => 'Absensi berhasil dicatat',
            'data'    => [
                'nama'        => $anggota['nama'],
                'persekutuan' => $anggota['persekutuan'] ?? '-',
                'waktu'       => date('H:i:s'),
                'metode'      => 'rfid',
            ]
        ]);
        break;

    case 'manual':
        $nama          = clean($_POST['nama'] ?? '');
        $idPersekutuan = (int)($_POST['id_persekutuan'] ?? 0);
        $idSesi        = (int)($_POST['id_sesi'] ?? 0);

        if (!$nama)   { jsonResponse(['success' => false, 'message' => 'Nama harus diisi']); }
        if (!$idSesi) { jsonResponse(['success' => false, 'message' => 'Pilih sesi ibadah']); }

        $stmt = $db->prepare("
            INSERT INTO absensi (id_sesi, nama_manual, id_persekutuan, metode)
            VALUES (?, ?, ?, 'manual')
        ");
        $stmt->execute([$idSesi, $nama, $idPersekutuan ?: null]);

        jsonResponse(['success' => true, 'message' => 'Absensi manual berhasil']);
        break;

    case 'list':
        $idSesi = (int)($_POST['id_sesi'] ?? 0);
        $search = '%' . clean($_POST['search'] ?? '') . '%';

        $where  = "WHERE 1=1";
        $params = [];

        if ($idSesi) {
            $where   .= " AND a.id_sesi = ?";
            $params[] = $idSesi;
        }

        if ($_POST['search'] ?? '') {
            $where   .= " AND (COALESCE(ang.nama, a.nama_manual) LIKE ?)";
            $params[] = $search;
        }

        $stmt = $db->prepare("
            SELECT
                a.id,
                COALESCE(ang.nama, a.nama_manual) as nama,
                COALESCE(p.nama, '-') as persekutuan,
                k.nama as kategori_ibadah,
                TIME_FORMAT(a.waktu_absen, '%H:%i:%s') as waktu_absen,
                a.metode,
                s.tanggal
            FROM absensi a
            LEFT JOIN anggota ang ON a.id_anggota = ang.id
            LEFT JOIN persekutuan p ON a.id_persekutuan = p.id
            LEFT JOIN sesi_ibadah s ON a.id_sesi = s.id
            LEFT JOIN kategori_ibadah k ON s.id_kategori = k.id
            $where
            ORDER BY a.waktu_absen DESC
            LIMIT 200
        ");
        $stmt->execute($params);
        $data = $stmt->fetchAll();

        jsonResponse(['success' => true, 'data' => $data]);
        break;

    case 'terkini':
        $limit = (int)($_POST['limit'] ?? 10);
        $stmt  = $db->prepare("
            SELECT
                COALESCE(ang.nama, a.nama_manual) as nama,
                COALESCE(p.nama, '-') as persekutuan,
                TIME_FORMAT(a.waktu_absen, '%H:%i:%s') as waktu_absen,
                a.metode
            FROM absensi a
            LEFT JOIN anggota ang ON a.id_anggota = ang.id
            LEFT JOIN persekutuan p ON a.id_persekutuan = p.id
            WHERE DATE(a.waktu_absen) = CURDATE()
            ORDER BY a.waktu_absen DESC
            LIMIT ?
        ");
        $stmt->execute([$limit]);
        $data = $stmt->fetchAll();

        jsonResponse(['success' => true, 'data' => $data]);
        break;

    case 'hapus':
        $id = (int)($_POST['id'] ?? 0);
        if (!$id) { jsonResponse(['success' => false, 'message' => 'ID tidak valid']); }

        $stmt = $db->prepare("DELETE FROM absensi WHERE id = ?");
        $stmt->execute([$id]);

        jsonResponse(['success' => true, 'message' => 'Data absensi dihapus']);
        break;

    case 'cari_anggota':
        $keyword = '%' . clean($_POST['keyword'] ?? '') . '%';
        $idSesi  = (int)($_POST['id_sesi'] ?? 0);

        $stmt = $db->prepare("
            SELECT a.id, a.nama, a.rfid_uid, a.no_telepon, p.nama AS persekutuan,
                   a.id_persekutuan
            FROM anggota a
            LEFT JOIN persekutuan p ON p.id = a.id_persekutuan
            WHERE a.aktif = 1
              AND (a.nama LIKE ? OR a.rfid_uid LIKE ?)
            ORDER BY a.nama ASC
            LIMIT 15
        ");
        $stmt->execute([$keyword, $keyword]);
        $rows = $stmt->fetchAll();

        if ($idSesi && $rows) {
            $ids          = array_column($rows, 'id');
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmtCek      = $db->prepare("
                SELECT id_anggota FROM absensi
                WHERE id_sesi = ? AND id_anggota IN ($placeholders)
            ");
            $stmtCek->execute(array_merge([$idSesi], $ids));
            $sudahAbsenIds = $stmtCek->fetchAll(PDO::FETCH_COLUMN);

            foreach ($rows as &$row) {
                $row['sudah_absen'] = in_array($row['id'], $sudahAbsenIds);
            }
            unset($row);
        }

        jsonResponse(['success' => true, 'data' => $rows]);
        break;

    case 'manual_terdaftar':
        $idAnggota = (int)($_POST['id_anggota'] ?? 0);
        $idSesi    = (int)($_POST['id_sesi'] ?? 0);

        if (!$idAnggota) { jsonResponse(['success' => false, 'message' => 'ID anggota tidak valid']); }
        if (!$idSesi)    { jsonResponse(['success' => false, 'message' => 'Sesi tidak dipilih']); }

        $stmtA = $db->prepare("
            SELECT a.*, p.nama AS persekutuan FROM anggota a
            LEFT JOIN persekutuan p ON p.id = a.id_persekutuan
            WHERE a.id = ? AND a.aktif = 1
        ");
        $stmtA->execute([$idAnggota]);
        $anggota = $stmtA->fetch();
        if (!$anggota) { jsonResponse(['success' => false, 'message' => 'Anggota tidak ditemukan']); }

        
        $stmtCek = $db->prepare("SELECT id FROM absensi WHERE id_sesi = ? AND id_anggota = ? LIMIT 1");
        $stmtCek->execute([$idSesi, $idAnggota]);
        if ($stmtCek->fetch()) {
            jsonResponse(['success' => false, 'message' => $anggota['nama'] . ' sudah tercatat hadir di sesi ini']);
        }

        try {
            $stmt = $db->prepare("
                INSERT INTO absensi (id_sesi, id_anggota, rfid_uid, id_persekutuan, metode, tanggal)
                VALUES (?, ?, ?, ?, 'manual', CURDATE())
            ");
            $stmt->execute([
                $idSesi,
                $idAnggota,
                $anggota['rfid_uid'],
                $anggota['id_persekutuan'],
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                jsonResponse(['success' => false, 'message' => $anggota['nama'] . ' sudah tercatat hadir di sesi ini']);
            }
            jsonResponse(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
        }

        jsonResponse([
            'success' => true,
            'message' => 'Absensi berhasil dicatat',
            'data'    => [
                'nama'        => $anggota['nama'],
                'persekutuan' => $anggota['persekutuan'] ?? '-',
                'waktu'       => date('H:i:s'),
                'metode'      => 'manual',
            ]
        ]);
        break;

    default:
        jsonResponse(['success' => false, 'message' => 'Action tidak valid']);
}
?>