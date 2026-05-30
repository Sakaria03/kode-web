<?php
header("ngrok-skip-browser-warning: 1");
session_start();
require_once 'config.php';

if (isset($_SESSION['admin_id'])) {
    header('Location: dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = clean($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username && $password) {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM admin WHERE username = ? LIMIT 1");
        $stmt->execute([$username]);
        $admin = $stmt->fetch();

        if ($admin && password_verify($password, $admin['password'])) {
            $_SESSION['admin_id'] = $admin['id'];
            $_SESSION['admin_nama'] = $admin['nama'];
            $_SESSION['admin_username'] = $admin['username'];
            header('Location: dashboard.php');
            exit;
        } else {
            $error = 'Username atau password salah!';
        }
    } else {
        $error = 'Username dan password harus diisi!';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login - GKKD Timika Absensi</title>
  <link rel="stylesheet" href="css/style.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="icon" href="logo.png">
</head>
<body>
  <div class="login-page">
    <div class="login-box">
      <div class="login-logo">
        <img src="logo.png" alt="Logo GKKD Timika">
        <h1>GKKD TIMIKA</h1>
        <p>Sistem Absensi RFID</p>
      </div>

      <div class="login-divider"></div>

      <?php if ($error): ?>
        <div class="login-error">
          <i class="fas fa-exclamation-triangle"></i>
          <?= htmlspecialchars($error) ?>
        </div>
      <?php endif; ?>

      <form method="POST" action="">
        <div class="form-group">
          <label><i class="fas fa-user" style="margin-right:6px;"></i>Username</label>
          <div class="input-icon-wrap">
            <i class="fas fa-user icon"></i>
            <input type="text" name="username" class="form-control"
                   placeholder="Masukkan username"
                   autocomplete="off" required>
          </div>
        </div>

        <div class="form-group">
          <label><i class="fas fa-lock" style="margin-right:6px;"></i>Password</label>
          <div class="input-icon-wrap">
            <i class="fas fa-lock icon"></i>
            <input type="password" name="password" id="passwordInput" class="form-control"
                   placeholder="Masukkan password"
                   autocomplete="new-password" required>
          </div>
        </div>

        <button type="submit" class="btn-login">
          <i class="fas fa-sign-in-alt" style="margin-right:8px;"></i>
          MASUK
        </button>
      </form>

      <div style="text-align:center;margin-top:20px;color:#718096;font-size:12px;font-weight:600;">
        <i class="fas fa-shield-alt" style="color:#1565C0;margin-right:4px;"></i>
        Sistem dilindungi dengan enkripsi keamanan
      </div>

     
    </div>
  </div>
</body>
</html>
