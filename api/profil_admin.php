<?php

require_once '../config.php';
requireLogin();

$action  = clean($_POST['action'] ?? $_GET['action'] ?? '');
$db      = getDB();
$adminId = $_SESSION['admin_id'];

define('FOTO_DIR', __DIR__ . '/../uploads/foto_admin/');
define('FOTO_URL', 'uploads/foto_admin/');

if (!is_dir(FOTO_DIR)) mkdir(FOTO_DIR, 0755, true);

switch ($action) {

    case 'get':
        $stmt = $db->prepare("SELECT id, username, nama, foto FROM admin WHERE id = ?");
        $stmt->execute([$adminId]);
        $admin = $stmt->fetch();
        $admin['foto_url'] = ($admin['foto'] && file_exists(FOTO_DIR . $admin['foto']))
            ? FOTO_URL . $admin['foto'] : null;
        jsonResponse(['success' => true, 'data' => $admin]);
        break;

    case 'upload_foto':
        if (!isset($_FILES['foto']) || $_FILES['foto']['error'] !== UPLOAD_ERR_OK)
            jsonResponse(['success' => false, 'message' => 'File tidak valid!']);

        $file    = $_FILES['foto'];
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

        if ($file['size'] > 3 * 1024 * 1024)
            jsonResponse(['success' => false, 'message' => 'Ukuran foto maksimal 3 MB!']);

        $finfo    = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if (!array_key_exists($mimeType, $allowed))
            jsonResponse(['success' => false, 'message' => 'Format harus JPG, PNG, WEBP, atau GIF!']);

        $stmt = $db->prepare("SELECT foto FROM admin WHERE id = ?");
        $stmt->execute([$adminId]);
        $old = $stmt->fetchColumn();
        if ($old && file_exists(FOTO_DIR . $old)) unlink(FOTO_DIR . $old);

        $filename = 'admin_' . $adminId . '_' . time() . '.' . $allowed[$mimeType];
        if (!move_uploaded_file($file['tmp_name'], FOTO_DIR . $filename))
            jsonResponse(['success' => false, 'message' => 'Gagal menyimpan foto!']);

        $stmt = $db->prepare("UPDATE admin SET foto = ? WHERE id = ?");
        $stmt->execute([$filename, $adminId]);

        jsonResponse(['success' => true, 'message' => 'Foto berhasil diperbarui!', 'foto_url' => FOTO_URL . $filename]);
        break;

    case 'hapus_foto':
        $stmt = $db->prepare("SELECT foto FROM admin WHERE id = ?");
        $stmt->execute([$adminId]);
        $foto = $stmt->fetchColumn();
        if ($foto && file_exists(FOTO_DIR . $foto)) unlink(FOTO_DIR . $foto);
        $db->prepare("UPDATE admin SET foto = NULL WHERE id = ?")->execute([$adminId]);
        jsonResponse(['success' => true, 'message' => 'Foto profil dihapus!']);
        break;

    case 'update_profil':
        $nama     = clean($_POST['nama']     ?? '');
        $username = clean($_POST['username'] ?? '');
        if (!$nama || !$username)
            jsonResponse(['success' => false, 'message' => 'Nama dan username harus diisi!']);
        $stmt = $db->prepare("SELECT id FROM admin WHERE username = ? AND id != ?");
        $stmt->execute([$username, $adminId]);
        if ($stmt->fetch()) jsonResponse(['success' => false, 'message' => 'Username sudah digunakan!']);
        $db->prepare("UPDATE admin SET nama = ?, username = ? WHERE id = ?")->execute([$nama, $username, $adminId]);
        $_SESSION['admin_nama'] = $nama; $_SESSION['admin_username'] = $username;
        jsonResponse(['success' => true, 'message' => 'Profil berhasil diperbarui!']);
        break;

    case 'ganti_password':
        $lama = $_POST['password_lama'] ?? '';
        $baru = $_POST['password_baru'] ?? '';
        $kfm  = $_POST['konfirmasi_password'] ?? '';
        if (!$lama || !$baru || !$kfm) jsonResponse(['success' => false, 'message' => 'Semua kolom harus diisi!']);
        if (strlen($baru) < 6) jsonResponse(['success' => false, 'message' => 'Password minimal 6 karakter!']);
        if ($baru !== $kfm) jsonResponse(['success' => false, 'message' => 'Konfirmasi password tidak cocok!']);
        $stmt = $db->prepare("SELECT password FROM admin WHERE id = ?"); $stmt->execute([$adminId]);
        $admin = $stmt->fetch();
        if (!$admin || !password_verify($lama, $admin['password']))
            jsonResponse(['success' => false, 'message' => 'Password lama salah!']);
        $db->prepare("UPDATE admin SET password = ? WHERE id = ?")->execute([password_hash($baru, PASSWORD_DEFAULT), $adminId]);
        jsonResponse(['success' => true, 'message' => 'Password berhasil diubah!']);
        break;

    default:
        jsonResponse(['success' => false, 'message' => 'Action tidak valid']);
}
?>
