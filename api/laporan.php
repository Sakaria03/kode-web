<?php

require_once '../config.php';
requireLogin();

$action = clean($_POST['action'] ?? '');
$db = getDB();

switch ($action) {
    case 'list':
        $tipe          = clean($_POST['tipe'] ?? 'harian');
        $tanggal       = clean($_POST['tanggal'] ?? date('Y-m-d'));
        $bulan         = clean($_POST['bulan'] ?? date('Y-m'));
        $idKategori    = (int)($_POST['id_kategori'] ?? 0);
        $idPersekutuan = (int)($_POST['id_persekutuan'] ?? 0);

        $where  = "WHERE 1=1";
        $params = [];

        if ($tipe === 'harian') {
            $where   .= " AND DATE(s.tanggal) = ?";
            $params[] = $tanggal;
        } else {
            $where   .= " AND DATE_FORMAT(s.tanggal, '%Y-%m') = ?";
            $params[] = $bulan;
        }

        if ($idKategori) {
            $where   .= " AND s.id_kategori = ?";
            $params[] = $idKategori;
        }

        if ($idPersekutuan) {
            $where   .= " AND a.id_persekutuan = ?";
            $params[] = $idPersekutuan;
        }

        $stmt = $db->prepare("
            SELECT 
                COALESCE(ang.nama, a.nama_manual) as nama,
                COALESCE(p.nama, '-') as persekutuan,
                k.nama as kategori_ibadah,
                DATE_FORMAT(s.tanggal, '%d-%m-%Y') as tanggal,
                TIME_FORMAT(a.waktu_absen, '%H:%i:%s') as waktu_absen,
                a.metode
            FROM absensi a
            LEFT JOIN anggota ang ON a.id_anggota = ang.id
            LEFT JOIN persekutuan p ON a.id_persekutuan = p.id
            LEFT JOIN sesi_ibadah s ON a.id_sesi = s.id
            LEFT JOIN kategori_ibadah k ON s.id_kategori = k.id
            $where
            ORDER BY s.tanggal DESC, a.waktu_absen ASC
        ");
        $stmt->execute($params);
        $data = $stmt->fetchAll();

            $stmt2 = $db->prepare("
            SELECT p.nama, COUNT(a.id) as jumlah
            FROM absensi a
            LEFT JOIN persekutuan p ON a.id_persekutuan = p.id
            LEFT JOIN sesi_ibadah s ON a.id_sesi = s.id
            " . str_replace("WHERE 1=1", "WHERE p.id IS NOT NULL", $where) . "
            GROUP BY p.id, p.nama
        ");
        $stmt2->execute($params);
        $perPersekutuan = $stmt2->fetchAll();

        jsonResponse([
            'success' => true,
            'data' => $data,
            'total' => count($data),
            'per_persekutuan' => $perPersekutuan,
        ]);
        break;

    default:
        jsonResponse(['success' => false, 'message' => 'Action tidak valid']);
}
?>