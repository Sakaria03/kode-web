<?php

session_start();
require_once '../config.php';

if (!isset($_SESSION['admin_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Belum login']);
    exit;
}

header('Content-Type: application/json');

$action = isset($_POST['action']) ? trim($_POST['action']) : '';
$db = getDB();

switch ($action) {

    case 'list':
        $stmt = $db->prepare("SELECT * FROM persekutuan ORDER BY id ASC");
        $stmt->execute();
        echo json_encode(['success' => true, 'data' => $stmt->fetchAll()]);
        break;

    case 'stats':
        $idPersekutuan = (int)($_POST['id_persekutuan'] ?? 0);
        if (!$idPersekutuan) {
            echo json_encode(['success' => false, 'message' => 'ID tidak valid']);
            break;
        }

        $month = trim($_POST['bulan'] ?? date('Y-m'));
        $today = date('Y-m-d');

        $stmt = $db->prepare("SELECT COUNT(*) FROM anggota WHERE id_persekutuan = ? AND aktif = 1");
        $stmt->execute([$idPersekutuan]);
        $totalAnggota = (int)$stmt->fetchColumn();

        $stmt = $db->prepare("
            SELECT COUNT(*) FROM absensi ab
            JOIN sesi_ibadah s ON ab.id_sesi = s.id
            WHERE ab.id_persekutuan = ? AND DATE(s.tanggal) = ?
        ");
        $stmt->execute([$idPersekutuan, $today]);
        $hadirHariIni = (int)$stmt->fetchColumn();

        $stmt = $db->prepare("
            SELECT COUNT(*) FROM absensi ab
            JOIN sesi_ibadah s ON ab.id_sesi = s.id
            WHERE ab.id_persekutuan = ? AND DATE_FORMAT(s.tanggal, '%Y-%m') = ?
        ");
        $stmt->execute([$idPersekutuan, $month]);
        $hadirBulanIni = (int)$stmt->fetchColumn();

        $stmt = $db->prepare("SELECT COUNT(*) FROM absensi WHERE id_persekutuan = ?");
        $stmt->execute([$idPersekutuan]);
        $totalHadir = (int)$stmt->fetchColumn();

        echo json_encode([
            'success' => true,
            'data' => [
                'total_anggota'   => $totalAnggota,
                'hadir_hari_ini'  => $hadirHariIni,
                'hadir_bulan_ini' => $hadirBulanIni,
                'total_hadir'     => $totalHadir,
                'bulan'           => $month,
            ]
        ]);
        break;

    case 'anggota':
        $idPersekutuan = (int)($_POST['id_persekutuan'] ?? 0);
        $search = '%' . trim($_POST['search'] ?? '') . '%';
        $month  = trim($_POST['bulan'] ?? date('Y-m'));

        if (!$idPersekutuan) {
            echo json_encode(['success' => false, 'message' => 'ID tidak valid']);
            break;
        }

        $stmt = $db->prepare("
            SELECT a.id, a.nama, a.rfid_uid, a.no_telepon, a.alamat, a.aktif
            FROM anggota a
            WHERE a.id_persekutuan = ?
              AND (a.nama LIKE ? OR a.rfid_uid LIKE ? OR a.no_telepon LIKE ?)
            ORDER BY a.nama ASC
        ");
        $stmt->execute([$idPersekutuan, $search, $search, $search]);
        $data = $stmt->fetchAll();

       
        foreach ($data as &$row) {
            $stmt2 = $db->prepare("
                SELECT COUNT(*) FROM absensi ab
                JOIN sesi_ibadah s ON ab.id_sesi = s.id
                WHERE ab.id_anggota = ? AND DATE_FORMAT(s.tanggal, '%Y-%m') = ?
            ");
            $stmt2->execute([$row['id'], $month]);
            $row['hadir_bulan_ini'] = (int)$stmt2->fetchColumn();
        }
        unset($row);

        echo json_encode(['success' => true, 'data' => $data]);
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Action tidak valid', 'action' => $action]);
        break;
}
?>