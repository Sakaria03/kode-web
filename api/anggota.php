<?php
require_once '../config.php';
requireLogin();

$action = clean($_POST['action'] ?? '');
$db = getDB();

switch ($action) {

    case 'list':
        $search = '%' . clean($_POST['search'] ?? '') . '%';
        $stmt = $db->prepare("
            SELECT a.*, p.nama as persekutuan
            FROM anggota a
            LEFT JOIN persekutuan p ON a.id_persekutuan = p.id
            WHERE a.nama LIKE ? OR a.rfid_uid LIKE ? OR a.no_telepon LIKE ?
            ORDER BY a.nama ASC
        ");
        $stmt->execute([$search, $search, $search]);
        jsonResponse(['success' => true, 'data' => $stmt->fetchAll()]);
        break;

    case 'create':
        $rfid = strtoupper(clean($_POST['rfid_uid'] ?? ''));

        // Cek RFID duplikat
        if ($rfid) {
            $stmt = $db->prepare("SELECT id FROM anggota WHERE rfid_uid = ?");
            $stmt->execute([$rfid]);
            if ($stmt->fetch()) {
                jsonResponse(['success' => false, 'message' => 'RFID UID sudah digunakan anggota lain!']);
            }
        }

        $stmt = $db->prepare("
            INSERT INTO anggota (nama, rfid_uid, no_telepon, alamat, id_persekutuan, aktif)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            clean($_POST['nama'] ?? ''),
            $rfid ?: null,
            clean($_POST['no_telepon'] ?? ''),
            clean($_POST['alamat'] ?? ''),
            (int)($_POST['id_persekutuan'] ?? 0) ?: null,
            (int)($_POST['aktif'] ?? 1),
        ]);

        jsonResponse(['success' => true, 'message' => 'Anggota berhasil ditambahkan', 'id' => $db->lastInsertId()]);
        break;

    case 'update':
        $id = (int)($_POST['id'] ?? 0);
        $rfid = strtoupper(clean($_POST['rfid_uid'] ?? ''));

        if (!$id) jsonResponse(['success' => false, 'message' => 'ID tidak valid']);

        if ($rfid) {
            $stmt = $db->prepare("SELECT id FROM anggota WHERE rfid_uid = ? AND id != ?");
            $stmt->execute([$rfid, $id]);
            if ($stmt->fetch()) {
                jsonResponse(['success' => false, 'message' => 'RFID UID sudah digunakan anggota lain!']);
            }
        }

        $stmt = $db->prepare("
            UPDATE anggota 
            SET nama=?, rfid_uid=?, no_telepon=?, alamat=?, id_persekutuan=?, aktif=?
            WHERE id=?
        ");
        $stmt->execute([
            clean($_POST['nama'] ?? ''),
            $rfid ?: null,
            clean($_POST['no_telepon'] ?? ''),
            clean($_POST['alamat'] ?? ''),
            (int)($_POST['id_persekutuan'] ?? 0) ?: null,
            (int)($_POST['aktif'] ?? 1),
            $id,
        ]);

        jsonResponse(['success' => true, 'message' => 'Data anggota diperbarui']);
        break;

    case 'hapus':
        $id = (int)($_POST['id'] ?? 0);
        if (!$id) jsonResponse(['success' => false, 'message' => 'ID tidak valid']);

        $stmt = $db->prepare("DELETE FROM anggota WHERE id = ?");
        $stmt->execute([$id]);

        jsonResponse(['success' => true, 'message' => 'Anggota dihapus']);
        break;

    case 'hapus_semua':
        $konfirmasi = clean($_POST['konfirmasi'] ?? '');
        if ($konfirmasi !== 'HAPUS SEMUA') {
            jsonResponse(['success' => false, 'message' => 'Konfirmasi tidak valid']);
        }
        $stmt = $db->prepare("DELETE FROM anggota");
        $stmt->execute();
        $jumlah = $stmt->rowCount();
        jsonResponse(['success' => true, 'message' => "Semua anggota berhasil dihapus ($jumlah data)"]);
        break;

    default:
        jsonResponse(['success' => false, 'message' => 'Action tidak valid']);
}
?>