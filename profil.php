<?php

require_once 'config.php';
requireLogin();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Profil Admin - GKKD Timika</title>
  <link rel="stylesheet" href="css/style.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="icon" href="logo.png">
</head>
<body>

<div class="topbar-mini">
  <div class="topbar-mini-left">
    <img src="logo.png" alt="Logo">
    <span>⛪ GKKD Timika &mdash; Pengaturan Akun</span>
  </div>
  <div class="topbar-mini-right">
    <a href="dashboard.php"><i class="fas fa-arrow-left"></i> Kembali ke Dashboard</a>
  </div>
</div>

<div class="profil-wrapper">

  <div class="profil-page-title">
    <i class="fas fa-user-cog"></i> Pengaturan Akun Admin
  </div>

  <div class="profil-card">
    <div class="profil-card-title"><i class="fas fa-camera"></i> Foto Profil &amp; Info Akun</div>

    <div id="alertFoto" class="alert"></div>

    <div class="profil-avatar-row">

      <div class="profil-avatar-wrap">
        <img id="fotoImg" class="profil-avatar-img" src="" alt="Foto Profil"
             style="display:none;" onerror="this.style.display='none';document.getElementById('avatarInitial').style.display='flex';">
        <div class="profil-avatar-initials" id="avatarInitial">A</div>
        <button class="avatar-edit-btn" onclick="document.getElementById('inputFoto').click()" title="Ganti foto">
          <i class="fas fa-camera"></i>
        </button>
        <input type="file" id="inputFoto" accept="image/*" style="display:none;" onchange="previewFoto(this)">
      </div>

      <div style="flex:1; min-width:0;">
        <div class="profil-avatar-info">
          <h3 id="displayNama">Memuat…</h3>
          <p id="displayUsername">@username</p>
          <span class="profil-badge"><i class="fas fa-shield-alt"></i> Administrator</span>
        </div>

        <div id="fotoPreviewWrap" class="foto-preview-wrap">
          <p style="font-size:12px;font-weight:700;color:var(--gray-500);margin-bottom:6px;">
            <i class="fas fa-eye"></i> Preview foto baru:
          </p>
          <img id="fotoPreviewImg" class="foto-preview-img" src="" alt="Preview">
          <div class="foto-actions">
            <button class="btn-save green" onclick="uploadFoto()">
              <i class="fas fa-upload"></i> Simpan Foto
            </button>
            <button class="btn-back" onclick="batalPreview()">
              <i class="fas fa-times"></i> Batal
            </button>
          </div>
        </div>

        <div id="uploadDropArea" class="upload-drop-area" onclick="document.getElementById('inputFoto').click()"
             style="display:none;">
          <i class="fas fa-cloud-upload-alt"></i>
          <p>Klik atau seret foto ke sini</p>
          <span>JPG, PNG, WEBP · Maks. 3 MB</span>
        </div>

        <button id="hapusFotoBtn" class="hapus-foto-btn" onclick="konfirmasiHapusFoto()">
          <i class="fas fa-trash-alt"></i> Hapus Foto
        </button>
      </div>
    </div>
  </div>

  <div class="profil-card">
    <div class="profil-card-title"><i class="fas fa-id-card"></i> Ubah Nama &amp; Username</div>
    <div id="alertProfil" class="alert"></div>
    <div class="form-grid">
      <div class="form-group">
        <label><i class="fas fa-user" style="margin-right:5px;color:var(--primary)"></i>Nama Lengkap</label>
        <div class="input-icon-wrap">
          <i class="fas fa-user icon"></i>
          <input type="text" id="inputNama" class="form-control" placeholder="Nama lengkap admin">
        </div>
      </div>
      <div class="form-group">
        <label><i class="fas fa-at" style="margin-right:5px;color:var(--primary)"></i>Username Login</label>
        <div class="input-icon-wrap">
          <i class="fas fa-at icon"></i>
          <input type="text" id="inputUsername" class="form-control" placeholder="Username untuk login">
        </div>
      </div>
    </div>
    <div class="form-actions">
      <button class="btn-save" onclick="simpanProfil()"><i class="fas fa-save"></i> Simpan Perubahan</button>
    </div>
  </div>

  <div class="profil-card">
    <div class="profil-card-title"><i class="fas fa-key"></i> Ganti Password</div>
    <div id="alertPassword" class="alert"></div>
    <div class="form-grid">
      <div class="form-group" style="grid-column:1/-1">
        <label><i class="fas fa-lock" style="margin-right:5px;color:var(--primary)"></i>Password Saat Ini</label>
        <div class="input-icon-wrap">
          <i class="fas fa-lock icon"></i>
          <input type="password" id="inputPwLama" class="form-control" placeholder="Masukkan password saat ini">
          <button type="button" class="toggle-pw" onclick="togglePw('inputPwLama',this)"><i class="fas fa-eye"></i></button>
        </div>
      </div>
      <div class="form-group">
        <label><i class="fas fa-lock-open" style="margin-right:5px;color:var(--primary)"></i>Password Baru</label>
        <div class="input-icon-wrap">
          <i class="fas fa-lock-open icon"></i>
          <input type="password" id="inputPwBaru" class="form-control" placeholder="Min. 6 karakter" oninput="cekKekuatan(this.value)">
          <button type="button" class="toggle-pw" onclick="togglePw('inputPwBaru',this)"><i class="fas fa-eye"></i></button>
        </div>
        <div class="pw-strength"><div class="pw-strength-bar" id="pwBar"></div></div>
        <span class="pw-hint" id="pwHint" style="color:var(--gray-500)"></span>
      </div>
      <div class="form-group">
        <label><i class="fas fa-check-circle" style="margin-right:5px;color:var(--primary)"></i>Konfirmasi Password</label>
        <div class="input-icon-wrap">
          <i class="fas fa-check-circle icon"></i>
          <input type="password" id="inputPwKonfirmasi" class="form-control" placeholder="Ketik ulang password baru">
          <button type="button" class="toggle-pw" onclick="togglePw('inputPwKonfirmasi',this)"><i class="fas fa-eye"></i></button>
        </div>
      </div>
    </div>
    <div class="form-actions">
      <button class="btn-save" onclick="gantiPassword()"><i class="fas fa-key"></i> Perbarui Password</button>
      <a href="dashboard.php" class="btn-back"><i class="fas fa-times"></i> Batal</a>
    </div>
  </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', loadProfil);

function loadProfil() {
  fetch('api/profil_admin.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: 'action=get'
  })
  .then(r => r.json())
  .then(res => {
    if (!res.success) return;
    const d = res.data;

    document.getElementById('inputNama').value     = d.nama;
    document.getElementById('inputUsername').value = d.username;
    document.getElementById('displayNama').textContent     = d.nama;
    document.getElementById('displayUsername').textContent = '@' + d.username;

    const initials = d.nama.trim().split(' ').slice(0,2).map(w => w[0]).join('').toUpperCase();
    document.getElementById('avatarInitial').textContent = initials || 'A';

    if (d.foto_url) {
      tampilkanFoto(d.foto_url);
    }
  });
}

function previewFoto(input) {
  if (!input.files || !input.files[0]) return;
  const file = input.files[0];

  if (file.size > 3 * 1024 * 1024) {
    showAlert('alertFoto', '❌ Ukuran foto maksimal 3 MB!', 'danger'); return;
  }
  if (!file.type.startsWith('image/')) {
    showAlert('alertFoto', '❌ File harus berupa gambar!', 'danger'); return;
  }

  const reader = new FileReader();
  reader.onload = function(e) {
    document.getElementById('fotoPreviewImg').src = e.target.result;
    document.getElementById('fotoPreviewWrap').classList.add('show');
    document.getElementById('uploadDropArea').style.display = 'none';
  };
  reader.readAsDataURL(file);
}

function batalPreview() {
  document.getElementById('fotoPreviewWrap').classList.remove('show');
  document.getElementById('inputFoto').value = '';
}

function uploadFoto() {
  const input = document.getElementById('inputFoto');
  if (!input.files || !input.files[0]) {
    showAlert('alertFoto', '⚠️ Pilih foto terlebih dahulu!', 'danger'); return;
  }

  const formData = new FormData();
  formData.append('action', 'upload_foto');
  formData.append('foto', input.files[0]);

  const btn = event.target.closest('button');
  const origHTML = btn.innerHTML;
  btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Mengupload...';
  btn.disabled = true;

  fetch('api/profil_admin.php', { method: 'POST', body: formData })
  .then(r => r.json())
  .then(res => {
    btn.innerHTML = origHTML; btn.disabled = false;
    if (res.success) {
      showAlert('alertFoto', '✅ ' + res.message, 'success');
      tampilkanFoto(res.foto_url);
      batalPreview();
    } else {
      showAlert('alertFoto', '❌ ' + res.message, 'danger');
    }
  })
  .catch(() => { btn.innerHTML = origHTML; btn.disabled = false;
    showAlert('alertFoto', '❌ Terjadi kesalahan koneksi.', 'danger'); });
}

function tampilkanFoto(url) {
  const img      = document.getElementById('fotoImg');
  const inisial  = document.getElementById('avatarInitial');
  const hapusBtn = document.getElementById('hapusFotoBtn');
  img.src = url + '?t=' + Date.now();
  img.style.display    = 'block';
  inisial.style.display = 'none';
  hapusBtn.classList.add('show');
}

function sembunyikanFoto() {
  document.getElementById('fotoImg').style.display      = 'none';
  document.getElementById('avatarInitial').style.display = 'flex';
  document.getElementById('hapusFotoBtn').classList.remove('show');
}

function konfirmasiHapusFoto() {
  if (!confirm('Hapus foto profil? Foto akan diganti dengan inisial nama.')) return;
  hapusFoto();
}

function hapusFoto() {
  fetch('api/profil_admin.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: 'action=hapus_foto'
  })
  .then(r => r.json())
  .then(res => {
    if (res.success) {
      showAlert('alertFoto', '✅ ' + res.message, 'success');
      sembunyikanFoto();
    } else {
      showAlert('alertFoto', '❌ ' + res.message, 'danger');
    }
  });
}

const avatarWrap = document.querySelector('.profil-avatar-wrap');
avatarWrap.addEventListener('dragover', e => { e.preventDefault(); avatarWrap.style.opacity = '0.7'; });
avatarWrap.addEventListener('dragleave', () => { avatarWrap.style.opacity = '1'; });
avatarWrap.addEventListener('drop', e => {
  e.preventDefault(); avatarWrap.style.opacity = '1';
  const file = e.dataTransfer.files[0];
  if (!file) return;
  const dt = new DataTransfer(); dt.items.add(file);
  const input = document.getElementById('inputFoto');
  input.files = dt.files;
  previewFoto(input);
});

function simpanProfil() {
  const nama     = document.getElementById('inputNama').value.trim();
  const username = document.getElementById('inputUsername').value.trim();
  if (!nama || !username) {
    showAlert('alertProfil', '⚠️ Nama dan username tidak boleh kosong!', 'danger'); return;
  }
  fetch('api/profil_admin.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ action: 'update_profil', nama, username })
  })
  .then(r => r.json())
  .then(res => {
    if (res.success) {
      showAlert('alertProfil', '✅ ' + res.message, 'success');
      document.getElementById('displayNama').textContent     = nama;
      document.getElementById('displayUsername').textContent = '@' + username;
      const initials = nama.split(' ').slice(0,2).map(w => w[0]).join('').toUpperCase();
      document.getElementById('avatarInitial').textContent   = initials;
    } else {
      showAlert('alertProfil', '❌ ' + res.message, 'danger');
    }
  });
}

function gantiPassword() {
  const lama = document.getElementById('inputPwLama').value;
  const baru = document.getElementById('inputPwBaru').value;
  const kfm  = document.getElementById('inputPwKonfirmasi').value;
  if (!lama || !baru || !kfm) { showAlert('alertPassword','⚠️ Semua kolom harus diisi!','danger'); return; }
  if (baru.length < 6)        { showAlert('alertPassword','⚠️ Password baru minimal 6 karakter!','danger'); return; }
  if (baru !== kfm)           { showAlert('alertPassword','⚠️ Konfirmasi password tidak cocok!','danger'); return; }

  fetch('api/profil_admin.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ action:'ganti_password', password_lama:lama, password_baru:baru, konfirmasi_password:kfm })
  })
  .then(r => r.json())
  .then(res => {
    if (res.success) {
      showAlert('alertPassword', '✅ ' + res.message, 'success');
      document.getElementById('inputPwLama').value = '';
      document.getElementById('inputPwBaru').value = '';
      document.getElementById('inputPwKonfirmasi').value = '';
      document.getElementById('pwBar').style.width = '0%';
      document.getElementById('pwHint').textContent = '';
    } else {
      showAlert('alertPassword', '❌ ' + res.message, 'danger');
    }
  });
}

function togglePw(id, btn) {
  const input = document.getElementById(id);
  const icon  = btn.querySelector('i');
  if (input.type === 'password') { input.type = 'text';     icon.className = 'fas fa-eye-slash'; }
  else                           { input.type = 'password'; icon.className = 'fas fa-eye'; }
}

function cekKekuatan(pw) {
  let score = 0;
  if (pw.length >= 6)  score++;
  if (pw.length >= 10) score++;
  if (/[A-Z]/.test(pw)) score++;
  if (/[0-9]/.test(pw)) score++;
  if (/[^a-zA-Z0-9]/.test(pw)) score++;
  const lvl = [
    { w:'0%',   c:'',        l:'' },
    { w:'25%',  c:'#E53E3E', l:'🔴 Lemah' },
    { w:'50%',  c:'#DD6B20', l:'🟠 Sedang' },
    { w:'75%',  c:'#D69E2E', l:'🟡 Baik' },
    { w:'100%', c:'#38A169', l:'🟢 Kuat' },
  ][Math.min(score, 4)];
  const bar  = document.getElementById('pwBar');
  const hint = document.getElementById('pwHint');
  bar.style.width = lvl.w; bar.style.background = lvl.c;
  hint.textContent = lvl.l; hint.style.color = lvl.c;
}

function showAlert(id, msg, type) {
  const el = document.getElementById(id);
  el.className = 'alert alert-' + type + ' show';
  el.textContent = msg;
  clearTimeout(el._t);
  el._t = setTimeout(() => el.classList.remove('show'), 5000);
}
</script>
</body>
</html>