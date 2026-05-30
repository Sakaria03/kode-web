<?php

require_once '../config.php';
requireLogin();

$action = clean($_POST['action'] ?? '');
$db = getDB();

switch ($action) {

    case 'list':
        $stmt = $db->prepare("
            SELECT s.*, k.nama as nama_kategori
            FROM sesi_ibadah s
            JOIN kategori_ibadah k ON s.id_kategori = k.id
            ORDER BY s.tanggal DESC, s.waktu_mulai DESC
        ");
        $stmt->execute();
        jsonResponse(['success' => true, 'data' => $stmt->fetchAll()]);
        break;

    case 'aktif':
        $stmt = $db->prepare("
            SELECT s.*, k.nama as nama_kategori
            FROM sesi_ibadah s
            JOIN kategori_ibadah k ON s.id_kategori = k.id
            WHERE s.status = 'aktif'
            ORDER BY s.tanggal DESC, s.waktu_mulai DESC
            LIMIT 20
        ");
        $stmt->execute();
        jsonResponse(['success' => true, 'data' => $stmt->fetchAll()]);
        break;

    case 'create':
        $stmt = $db->prepare("
            INSERT INTO sesi_ibadah (id_kategori, tanggal, waktu_mulai, waktu_selesai, lokasi, status)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            (int)($_POST['id_kategori'] ?? 0),
            clean($_POST['tanggal'] ?? ''),
            clean($_POST['waktu_mulai'] ?? '') ?: null,
            clean($_POST['waktu_selesai'] ?? '') ?: null,
            clean($_POST['lokasi'] ?? ''),
            clean($_POST['status'] ?? 'aktif'),
        ]);

        jsonResponse(['success' => true, 'message' => 'Sesi ibadah ditambahkan']);
        break;

    case 'update':
        $id = (int)($_POST['id'] ?? 0);
        if (!$id) jsonResponse(['success' => false, 'message' => 'ID tidak valid']);

        $stmt = $db->prepare("
            UPDATE sesi_ibadah 
            SET id_kategori=?, tanggal=?, waktu_mulai=?, waktu_selesai=?, lokasi=?, status=?
            WHERE id=?
        ");
        $stmt->execute([
            (int)($_POST['id_kategori'] ?? 0),
            clean($_POST['tanggal'] ?? ''),
            clean($_POST['waktu_mulai'] ?? '') ?: null,
            clean($_POST['waktu_selesai'] ?? '') ?: null,
            clean($_POST['lokasi'] ?? ''),
            clean($_POST['status'] ?? 'aktif'),
            $id,
        ]);

        jsonResponse(['success' => true, 'message' => 'Sesi diperbarui']);
        break;

    case 'auto_selesai':
       
        $stmt = $db->prepare("
            UPDATE sesi_ibadah
            SET status = 'selesai'
            WHERE status = 'aktif'
              AND waktu_selesai IS NOT NULL
              AND CONCAT(tanggal, ' ', waktu_selesai) <= NOW()
        ");
        $stmt->execute();
        $jumlah = $stmt->rowCount();

    
        $selesai = [];
        if ($jumlah > 0) {
            $stmt2 = $db->prepare("
                SELECT s.id, k.nama as nama_kategori, s.tanggal, s.waktu_selesai
                FROM sesi_ibadah s
                JOIN kategori_ibadah k ON s.id_kategori = k.id
                WHERE s.status = 'selesai'
                  AND CONCAT(s.tanggal, ' ', s.waktu_selesai) >= DATE_SUB(NOW(), INTERVAL 2 MINUTE)
            ");
            $stmt2->execute();
            $selesai = $stmt2->fetchAll();
        }

        jsonResponse([
            'success'         => true,
            'jumlah_diupdate' => $jumlah,
            'sesi_selesai'    => $selesai,
        ]);
        break;

    case 'hapus':
        $id = (int)($_POST['id'] ?? 0);
        if (!$id) jsonResponse(['success' => false, 'message' => 'ID tidak valid']);

        // Hapus absensi terkait dulu
        $db->prepare("DELETE FROM absensi WHERE id_sesi = ?")->execute([$id]);
        $db->prepare("DELETE FROM sesi_ibadah WHERE id = ?")->execute([$id]);

        jsonResponse(['success' => true, 'message' => 'Sesi dan data absensi terkait dihapus']);
        break;

    default:
        jsonResponse(['success' => false, 'message' => 'Action tidak valid']);
}
?>