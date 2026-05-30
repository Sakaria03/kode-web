<?php

require_once '../config.php';
requireLogin();

$action = clean($_POST['action'] ?? '');
$db = getDB();

switch ($action) {
    case 'list':
        $stmt = $db->prepare("SELECT * FROM kategori_ibadah ORDER BY nama ASC");
        $stmt->execute();
        jsonResponse(['success' => true, 'data' => $stmt->fetchAll()]);
        break;

    case 'create':
        $stmt = $db->prepare("INSERT INTO kategori_ibadah (nama, deskripsi) VALUES (?, ?)");
        $stmt->execute([clean($_POST['nama'] ?? ''), clean($_POST['deskripsi'] ?? '')]);
        jsonResponse(['success' => true, 'message' => 'Kategori ditambahkan']);
        break;

    case 'update':
        $id = (int)($_POST['id'] ?? 0);
        if (!$id) jsonResponse(['success' => false, 'message' => 'ID tidak valid']);
        $stmt = $db->prepare("UPDATE kategori_ibadah SET nama=?, deskripsi=? WHERE id=?");
        $stmt->execute([clean($_POST['nama'] ?? ''), clean($_POST['deskripsi'] ?? ''), $id]);
        jsonResponse(['success' => true, 'message' => 'Kategori diperbarui']);
        break;

    case 'hapus':
        $id = (int)($_POST['id'] ?? 0);
        if (!$id) jsonResponse(['success' => false, 'message' => 'ID tidak valid']);
        $stmt = $db->prepare("DELETE FROM kategori_ibadah WHERE id=?");
        $stmt->execute([$id]);
        jsonResponse(['success' => true, 'message' => 'Kategori dihapus']);
        break;

    default:
        jsonResponse(['success' => false, 'message' => 'Action tidak valid']);
}
?>
