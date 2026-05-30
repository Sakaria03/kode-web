<?php

require_once '../config.php';
requireLogin();

$action = clean($_POST['action'] ?? '');
$bulan  = clean($_POST['bulan'] ?? date('Y-m'));
$today  = date('Y-m-d');
$db     = getDB();

switch ($action) {

    case 'stats':
        $stmt = $db->prepare("
            SELECT COUNT(*) FROM absensi a
            JOIN sesi_ibadah s ON a.id_sesi = s.id
            WHERE DATE(s.tanggal) = ?
        ");
        $stmt->execute([$today]);
        $totalHariIni = (int)$stmt->fetchColumn();

        $stmt = $db->prepare("SELECT COUNT(*) FROM sesi_ibadah WHERE status = 'aktif' AND tanggal = ?");
        $stmt->execute([$today]);
        $sesiAktif = (int)$stmt->fetchColumn();

        $stmt = $db->prepare("SELECT COUNT(*) FROM anggota WHERE aktif = 1");
        $stmt->execute();
        $totalAnggota = (int)$stmt->fetchColumn();

        $stmt = $db->prepare("
            SELECT COUNT(*) FROM absensi a
            JOIN sesi_ibadah s ON a.id_sesi = s.id
            WHERE DATE_FORMAT(s.tanggal, '%Y-%m') = ?
        ");
        $stmt->execute([$bulan]);
        $totalBulanIni = (int)$stmt->fetchColumn();

        jsonResponse([
            'success' => true,
            'data' => [
                'total_hari_ini'  => $totalHariIni,
                'sesi_aktif'      => $sesiAktif,
                'total_anggota'   => $totalAnggota,
                'total_bulan_ini' => $totalBulanIni,
            ]
        ]);
        break;

    case 'sesi_aktif_list':
        $stmt = $db->prepare("
            SELECT s.id, s.tanggal, s.waktu_mulai, s.lokasi, s.status,
                   k.nama AS nama_kategori,
                   DATE_FORMAT(s.tanggal, '%Y-%m') AS bulan_key,
                   DATE_FORMAT(s.tanggal, '%M %Y') AS bulan_label,
                   (SELECT COUNT(*) FROM absensi ab WHERE ab.id_sesi = s.id) AS total_hadir
            FROM sesi_ibadah s
            JOIN kategori_ibadah k ON s.id_kategori = k.id
            ORDER BY s.tanggal DESC, s.waktu_mulai DESC
        ");
        $stmt->execute();
        jsonResponse(['success' => true, 'data' => $stmt->fetchAll()]);
        break;


    case 'chart_by_sesi':
        $id_sesi = (int)($_POST['id_sesi'] ?? 0);
        if (!$id_sesi) {
            jsonResponse(['success' => false, 'message' => 'ID sesi tidak valid']);
        }

       
        $stmtInfo = $db->prepare("
            SELECT s.tanggal, s.waktu_mulai, s.lokasi, k.nama AS nama_kategori
            FROM sesi_ibadah s
            JOIN kategori_ibadah k ON s.id_kategori = k.id
            WHERE s.id = ?
        ");
        $stmtInfo->execute([$id_sesi]);
        $sesiInfo = $stmtInfo->fetch();

        if (!$sesiInfo) {
            jsonResponse(['success' => false, 'message' => 'Sesi tidak ditemukan']);
        }

    
        $stmt = $db->prepare("
            SELECT p.nama, COUNT(ab.id) AS jumlah
            FROM persekutuan p
            LEFT JOIN absensi ab ON ab.id_persekutuan = p.id AND ab.id_sesi = ?
            GROUP BY p.id, p.nama
            ORDER BY p.id
        ");
        $stmt->execute([$id_sesi]);
        $rows = $stmt->fetchAll();

        $stmtTotal = $db->prepare("SELECT COUNT(*) FROM absensi WHERE id_sesi = ?");
        $stmtTotal->execute([$id_sesi]);
        $totalHadir = (int)$stmtTotal->fetchColumn();

        jsonResponse([
            'success'   => true,
            'sesi_info' => [
                'nama_kategori' => $sesiInfo['nama_kategori'],
                'tanggal'       => $sesiInfo['tanggal'],
                'waktu_mulai'   => $sesiInfo['waktu_mulai'],
                'lokasi'        => $sesiInfo['lokasi'],
                'total_hadir'   => $totalHadir,
            ],
            'data' => [
                'labels' => array_column($rows, 'nama'),
                'values' => array_map('intval', array_column($rows, 'jumlah')),
            ]
        ]);
        break;

    case 'chart_persekutuan':
        $stmt = $db->prepare("
            SELECT p.nama, COUNT(ab.id) as jumlah
            FROM persekutuan p
            LEFT JOIN absensi ab ON ab.id_persekutuan = p.id
                AND ab.id_sesi IN (
                    SELECT id FROM sesi_ibadah WHERE DATE_FORMAT(tanggal, '%Y-%m') = ?
                )
            GROUP BY p.id, p.nama
            ORDER BY p.id
        ");
        $stmt->execute([$bulan]);
        $rows = $stmt->fetchAll();
        jsonResponse([
            'success' => true,
            'data' => [
                'labels' => array_column($rows, 'nama'),
                'values' => array_map('intval', array_column($rows, 'jumlah')),
            ]
        ]);
        break;

    case 'chart_mingguan':
        $stmt = $db->prepare("
            SELECT p.nama, COUNT(ab.id) as jumlah
            FROM persekutuan p
            LEFT JOIN absensi ab ON ab.id_persekutuan = p.id
                AND ab.id_sesi IN (
                    SELECT id FROM sesi_ibadah WHERE DATE_FORMAT(tanggal, '%Y-%m') = ?
                )
            GROUP BY p.id, p.nama
            ORDER BY p.id
        ");
        $stmt->execute([$bulan]);
        $rows = $stmt->fetchAll();
        jsonResponse([
            'success' => true,
            'data' => [
                'labels' => array_column($rows, 'nama'),
                'values' => array_map('intval', array_column($rows, 'jumlah')),
            ]
        ]);
        break;

    default:
        jsonResponse(['success' => false, 'message' => 'Action tidak valid']);
}
?>