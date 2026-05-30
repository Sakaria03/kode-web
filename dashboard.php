<?php
require_once 'config.php';
requireLogin();
$_db = getDB();
$_stmt = $_db->prepare("SELECT foto FROM admin WHERE id = ?");
$_stmt->execute([$_SESSION['admin_id']]);
$_adminFoto = $_stmt->fetchColumn();
$_fotoUrl = ($_adminFoto && file_exists(__DIR__ . '/uploads/foto_admin/' . $_adminFoto))
    ? 'uploads/foto_admin/' . $_adminFoto : null;
?>
<!DOCTYPE html>
<html lang="id">
<head>
  
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard - GKKD Timika Absensi</title>
  <link rel="stylesheet" href="css/style.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="icon" href="logo.png">
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
 
<script src="js/mqttws31.min.js"></script>

</head>
<body>


<script>
  window.mqttBroker = "192.168.43.212";
  window.mqttPort   = 9001;
  window.mqttSSL    = false;
</script>


<div class="app-wrapper">
<div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleSidebar()"></div>

  <aside class="sidebar">
    <div class="sidebar-header">
      <img src="logo.png" alt="GKKD Timika">
      <h2>GKKD TIMIKA</h2>
      <span>Sistem Absensi RFID</span>
    </div>

    <nav class="sidebar-nav">
      <div class="nav-section-title">Menu Utama</div>

      <a class="nav-item active" data-page="dashboard" onclick="showPage('dashboard')">
        <i class="fas fa-tachometer-alt"></i>
        <span>Dashboard</span>
      </a>

      <a class="nav-item" data-page="absensi" onclick="showPage('absensi')">
        <i class="fas fa-qrcode"></i>
        <span>Absensi Ibadah</span>
      </a>

      <div class="nav-section-title">Data Master</div>

      <a class="nav-item" data-page="sesi" onclick="showPage('sesi')">
        <i class="fas fa-calendar-check"></i>
        <span>Sesi Ibadah</span>
      </a>

      <a class="nav-item" data-page="anggota" onclick="showPage('anggota')">
        <i class="fas fa-users"></i>
        <span>Data Anggota</span>
      </a>

      <a class="nav-item" data-page="kategori" onclick="showPage('kategori')">
        <i class="fas fa-tags"></i>
        <span>Kategori Ibadah</span>
      </a>

      <a class="nav-item" data-page="persekutuan" onclick="showPage('persekutuan')">
        <i class="fas fa-church"></i>
        <span>Persekutuan</span>
      </a>

      <div class="nav-section-title">Laporan</div>

      <a class="nav-item" data-page="laporan" onclick="showPage('laporan')">
        <i class="fas fa-file-pdf"></i>
        <span>Laporan Absensi</span>
      </a>
    </nav>

    <div class="sidebar-footer">
      <div class="mqtt-status">
        <div class="mqtt-dot" id="mqttDot"></div>
        <span class="mqtt-text">MQTT: Terputus</span>
      </div>
      <div style="margin-top:10px;">
        <form method="POST" action="logout.php" style="margin:0;">
          <button type="submit" class="btn-logout" style="width:100%;">
            <i class="fas fa-sign-out-alt"></i> Keluar
          </button>
        </form>
      </div>
    </div>
  </aside>

  <div class="main-content">

    <header class="topbar">
      <div style="display:flex;align-items:center;gap:12px;">
        <button class="hamburger-btn" id="hamburgerBtn" onclick="toggleSidebar()" aria-label="Menu">
          <span></span><span></span><span></span>
        </button>
        <div class="topbar-title">Dashboard Absensi</div>
      </div>
      <div class="topbar-right">
        <div class="topbar-date"></div>
        <div class="user-badge" onclick="window.location='profil.php'" title="Kelola Profil" style="cursor:pointer;">
          <div class="user-avatar" id="topbarAvatar">
            <?php if ($_fotoUrl): ?>
              <img src="<?= htmlspecialchars($_fotoUrl) ?>" alt="Foto"
                   style="width:36px;height:36px;border-radius:50%;object-fit:cover;display:block;">
            <?php else: ?>
              <?= strtoupper(substr($_SESSION['admin_nama'], 0, 1)) ?>
            <?php endif; ?>
          </div>
          <div class="user-name"><?= htmlspecialchars($_SESSION['admin_nama']) ?></div>
        </div>
      </div>
    </header>

    <div class="page-content">

      <section id="page-dashboard" class="page-section active">

        <div class="stats-grid">
          <div class="stat-card blue">
            <div class="stat-icon blue"><i class="fas fa-user-check"></i></div>
            <div class="stat-value" id="statTotal">0</div>
            <div class="stat-label">Hadir Hari Ini</div>
          </div>
          <div class="stat-card purple">
            <div class="stat-icon purple"><i class="fas fa-church"></i></div>
            <div class="stat-value" id="statSesiAktif">0</div>
            <div class="stat-label">Sesi Aktif</div>
          </div>
          <div class="stat-card gold">
            <div class="stat-icon gold"><i class="fas fa-users"></i></div>
            <div class="stat-value" id="statAnggota">0</div>
            <div class="stat-label">Total Anggota</div>
          </div>
          <div class="stat-card green">
            <div class="stat-icon green"><i class="fas fa-calendar-alt"></i></div>
            <div class="stat-value" id="statBulanIni">0</div>
            <div class="stat-label">Hadir Bulan Ini</div>
          </div>
        </div>

        <div class="chart-card" style="margin-bottom:0;border-bottom-left-radius:0;border-bottom-right-radius:0;border-bottom:2px solid var(--light-blue);padding:16px 24px;">
          <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;">
            <div style="display:flex;align-items:center;gap:8px;">
              <span style="background:var(--primary);color:white;border-radius:50%;width:28px;height:28px;display:flex;align-items:center;justify-content:center;font-size:13px;">
                <i class="fas fa-filter"></i>
              </span>
              <span style="font-weight:800;font-size:14px;color:var(--primary-dark);">Pilih Sesi:</span>
            </div>
            <select id="chartSesiFilter"
                    style="flex:1;min-width:240px;max-width:480px;padding:8px 14px;border:2px solid var(--medium-blue);
                           border-radius:var(--radius-sm);font-family:'Nunito',sans-serif;font-weight:700;
                           font-size:13px;color:var(--gray-700);background:white;cursor:pointer;"
                    onchange="onSesiFilterChange()">
              <option value="">⏳ Memuat daftar sesi...</option>
            </select>
            <div id="chartSesiInfo"
                 style="font-size:12px;font-weight:600;color:var(--gray-500);display:none;">
            </div>
            <div id="chartNoSesiMsg"
                 style="display:none;padding:6px 14px;background:#FFF3CD;border:1px solid #FFC107;
                        border-radius:var(--radius-sm);font-size:13px;font-weight:700;color:#856404;">
              <i class="fas fa-exclamation-triangle" style="margin-right:6px;"></i>
              Belum ada sesi ibadah tersedia
            </div>
          </div>
        </div>

        <div class="chart-grid" style="border-top-left-radius:0;border-top-right-radius:0;">
          <div class="chart-card" style="border-top-left-radius:0;border-top-right-radius:0;">
            <div class="card-header">
              <div>
                <div class="card-title">Kehadiran per Persekutuan</div>
                <div class="card-subtitle" id="chartPersekutuanSubtitle">Pilih sesi ibadah di atas</div>
              </div>
              <div id="chartTotalBadge"
                   style="display:none;padding:4px 14px;background:var(--light-blue);
                          border-radius:20px;font-weight:800;font-size:13px;color:var(--primary-dark);">
                Total: <span id="chartTotalHadir">0</span> orang
              </div>
            </div>
            <div style="height:300px;position:relative;">
              <div id="chartPersekutuanEmpty"
                   style="position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;
                          justify-content:center;color:var(--gray-500);">
                <i class="fas fa-church" style="font-size:40px;color:var(--medium-blue);margin-bottom:12px;"></i>
                <span style="font-weight:700;font-size:14px;">Pilih sesi ibadah aktif untuk melihat grafik</span>
              </div>
              <canvas id="chartPersekutuan" style="display:none;"></canvas>
            </div>
            <div id="chartLegend" style="display:flex;gap:16px;margin-top:16px;flex-wrap:wrap;">
            </div>
          </div>
          <div class="chart-card">
            <div class="card-header">
              <div>
                <div class="card-title">Distribusi Persekutuan</div>
                <div class="card-subtitle" id="chartMingguanSubtitle">Proporsi kehadiran per sesi</div>
              </div>
            </div>
            <div style="height:280px;position:relative;">
              <div id="chartMingguanEmpty"
                   style="position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;
                          justify-content:center;color:var(--gray-500);">
                <i class="fas fa-chart-pie" style="font-size:40px;color:var(--medium-blue);margin-bottom:12px;"></i>
                <span style="font-weight:700;font-size:14px;">Belum ada data</span>
              </div>
              <canvas id="chartMingguan" style="display:none;"></canvas>
            </div>
          </div>
        </div>

        <div class="table-card">
          <div class="table-toolbar">
            <div>
              <div class="card-title">Absensi Terkini</div>
              <div class="card-subtitle">10 absensi terakhir hari ini</div>
            </div>
            <button class="btn btn-primary" onclick="loadAbsensiTerkini()">
              <i class="fas fa-sync-alt"></i> Refresh
            </button>
          </div>
          <div class="table-wrap">
            <table class="data-table">
              <thead><tr>
                <th>Nama</th><th>Persekutuan</th><th>Waktu</th><th>Metode</th>
              </tr></thead>
              <tbody id="absensiTerkini">
                <tr><td colspan="4" style="text-align:center;padding:30px;">Memuat...</td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <section id="page-absensi" class="page-section">

        <div class="rfid-section">
          <div class="rfid-flex">
            <div class="rfid-icon-wrap">📡</div>
            <div style="flex:1;">
              <div class="rfid-title">Scanner Kartu RFID</div>
              <div class="rfid-subtitle">Tempelkan kartu RFID ke alat pembaca, atau input UID secara manual</div>
              <div class="rfid-scanner">
                <div>
                  <label style="color:rgba(255,255,255,0.7);font-size:12px;font-weight:700;display:block;margin-bottom:6px;">SESI IBADAH AKTIF</label>
                  <select id="sesiSelect" class="rfid-input" style="min-width:300px;"
                          onchange="App.currentSesi=this.value">
                    <option value="">-- Pilih Sesi Ibadah --</option>
                  </select>
                </div>
                <div>
                  <label style="color:rgba(255,255,255,0.7);font-size:12px;font-weight:700;display:block;margin-bottom:6px;">RFID UID / SCAN OTOMATIS</label>
                  <input type="text" id="rfidInput" class="rfid-input"
                         placeholder="Scan atau ketik UID kartu...">
                </div>
              </div>
              <div id="scanResult" class="scan-result"></div>
            </div>
            <div>
              <button class="btn" style="background:rgba(255,255,255,0.2);color:white;border:2px solid rgba(255,255,255,0.3);"
                      onclick="submitManualAbsen()">
                <i class="fas fa-keyboard"></i>
                Absen Manual
              </button>
            </div>
          </div>
        </div>

        <div class="table-card">
          <div class="table-toolbar">
            <div>
              <div class="card-title">Daftar Absensi</div>
            </div>
            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
              <input type="text" class="search-input" placeholder="Cari nama..."
                     oninput="loadAbsensiTable(App.currentSesi, this.value)">
              <button class="btn btn-primary" onclick="loadAbsensiTable(App.currentSesi)">
                <i class="fas fa-sync-alt"></i> Refresh
              </button>
            </div>
          </div>
          <div class="table-wrap">
            <table class="data-table">
              <thead><tr>
                <th>#</th><th>Nama</th><th>Persekutuan</th><th>Kategori Ibadah</th><th>Waktu</th><th>Aksi</th>
              </tr></thead>
              <tbody id="absensiTableBody">
                <tr><td colspan="6" style="text-align:center;padding:30px;">Pilih sesi ibadah untuk melihat absensi</td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <section id="page-anggota" class="page-section">
        <div class="table-card">
          <div class="table-toolbar">
            <div>
              <div class="card-title">Data Anggota Jemaat</div>
              <div class="card-subtitle">Kelola data anggota dan kartu RFID</div>
            </div>
            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
              <input type="text" class="search-input" placeholder="Cari nama atau RFID..."
                     oninput="loadAnggota(this.value)">
              <button class="btn btn-primary" onclick="showModalAnggota()">
                <i class="fas fa-plus"></i> Tambah Anggota
              </button>
            </div>
          </div>

          <div id="anggotaSeleksiBar" style="display:none;background:#FFF3CD;border:1px solid #FBBF24;border-radius:8px;padding:10px 16px;margin-bottom:12px;display:none;align-items:center;gap:12px;flex-wrap:wrap;">
            <span id="anggotaSeleksiInfo" style="font-weight:700;font-size:13px;color:#92400E;">
              <i class="fas fa-check-square" style="margin-right:6px;color:#F59E0B;"></i>
              0 anggota dipilih
            </span>
            <button class="btn btn-danger btn-sm" onclick="hapusAnggotaTerpilih()" style="font-size:12px;">
              <i class="fas fa-trash-alt"></i> Hapus yang Dipilih
            </button>
            <button class="btn btn-outline btn-sm" onclick="batalPilihAnggota()" style="font-size:12px;">
              <i class="fas fa-times"></i> Batal Pilih
            </button>
          </div>

          <div class="table-wrap">
            <table class="data-table">
              <thead><tr>
                <th style="width:36px;"><input type="checkbox" id="checkAllAnggota" onchange="toggleSemuaAnggota(this)" title="Pilih semua" style="width:16px;height:16px;cursor:pointer;accent-color:#E53E3E;"></th>
                <th>#</th><th>Nama & Kontak</th><th class="hide-mobile">RFID UID</th><th>Persekutuan</th><th class="hide-mobile">Status</th><th>Aksi</th>
              </tr></thead>
              <tbody id="anggotaTableBody">
                <tr><td colspan="7" style="text-align:center;padding:30px;">Memuat...</td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <section id="page-sesi" class="page-section">
        <div class="table-card">
          <div class="table-toolbar">
            <div>
              <div class="card-title">Sesi Ibadah</div>
              <div class="card-subtitle">Kelola jadwal dan sesi ibadah</div>
            </div>
            <button class="btn btn-primary" onclick="showModalSesi()">
              <i class="fas fa-plus"></i> Tambah Sesi
            </button>
          </div>
          <div id="sesiSeleksiBar" style="display:none;background:#FFF3CD;border:1px solid #FBBF24;border-radius:8px;padding:10px 16px;margin-bottom:12px;align-items:center;gap:12px;flex-wrap:wrap;">
            <span id="sesiSeleksiInfo" style="font-weight:700;font-size:13px;color:#92400E;">
              <i class="fas fa-check-square" style="margin-right:6px;color:#F59E0B;"></i>
              0 sesi dipilih
            </span>
            <button class="btn btn-danger btn-sm" onclick="hapusSesiTerpilih()" style="font-size:12px;">
              <i class="fas fa-trash-alt"></i> Hapus yang Dipilih
            </button>
            <button class="btn btn-outline btn-sm" onclick="batalPilihSesi()" style="font-size:12px;">
              <i class="fas fa-times"></i> Batal Pilih
            </button>
          </div>

          <div class="table-wrap">
            <table class="data-table">
              <thead><tr>
                <th style="width:36px;"><input type="checkbox" id="checkAllSesi" onchange="toggleSemuaSesi(this)" title="Pilih semua" style="width:16px;height:16px;cursor:pointer;accent-color:#E53E3E;"></th>
                <th>#</th><th>Kategori Ibadah</th><th class="hide-mobile">Tanggal</th><th class="hide-mobile">Waktu</th><th>Status</th><th>Aksi</th>
              </tr></thead>
              <tbody id="sesiTableBody">
                <tr><td colspan="7" style="text-align:center;padding:30px;">Memuat...</td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <section id="page-kategori" class="page-section">
        <div class="table-card">
          <div class="table-toolbar">
            <div>
              <div class="card-title">Kategori Ibadah</div>
              <div class="card-subtitle">Jenis ibadah seperti Ibadah Raya, Natal, Paskah, dll</div>
            </div>
            <button class="btn btn-primary" onclick="showModalKategori()">
              <i class="fas fa-plus"></i> Tambah Kategori
            </button>
          </div>
          <div class="table-wrap">
            <table class="data-table">
              <thead><tr>
                <th style="width:44px;">#</th><th>Nama & Deskripsi</th><th style="width:100px;">Aksi</th>
              </tr></thead>
              <tbody id="kategoriTableBody">
                <tr><td colspan="3" style="text-align:center;padding:30px;">Memuat...</td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </section>
      <section id="page-laporan" class="page-section">

        <div class="chart-card" style="margin-bottom:20px;">
          <div class="card-header">
            <div>
              <div class="card-title">Filter Laporan Absensi</div>
            </div>
          </div>
          <div style="display:flex;gap:16px;flex-wrap:wrap;align-items:flex-end;">
            <div class="form-group" style="margin:0;">
              <label style="font-size:12px;font-weight:700;color:var(--primary-dark);display:block;margin-bottom:6px;">TIPE LAPORAN</label>
              <select class="select-control" id="laporanTipe" onchange="toggleLaporanFields()">
                <option value="harian">Laporan Harian</option>
                <option value="bulanan">Laporan Bulanan</option>
              </select>
            </div>
            <div class="form-group" style="margin:0;" id="tanggalGroup">
              <label style="font-size:12px;font-weight:700;color:var(--primary-dark);display:block;margin-bottom:6px;">TANGGAL</label>
              <input type="date" class="select-control" id="laporanTanggal">
            </div>
            <div class="form-group" style="margin:0;display:none;" id="bulanGroup">
              <label style="font-size:12px;font-weight:700;color:var(--primary-dark);display:block;margin-bottom:6px;">BULAN - TAHUN</label>
              <input type="month" class="select-control" id="laporanBulan">
            </div>
            <div class="form-group" style="margin:0;">
              <label style="font-size:12px;font-weight:700;color:var(--primary-dark);display:block;margin-bottom:6px;">KATEGORI IBADAH</label>
              <select class="select-control" id="laporanKategori">
                <option value="">Semua Kategori</option>
              </select>
            </div>
            <div class="form-group" style="margin:0;">
              <label style="font-size:12px;font-weight:700;color:var(--primary-dark);display:block;margin-bottom:6px;">PERSEKUTUAN</label>
              <select class="select-control" id="laporanPersekutuan">
                <option value="">Semua Persekutuan</option>
                <option value="1">Sekolah Minggu</option>
                <option value="2">AOG</option>
                <option value="3">Forward</option>
                <option value="4">Keluarga</option>
              </select>
            </div>
            <div style="display:flex;gap:10px;flex-wrap:wrap;">
              <button class="btn btn-primary" onclick="generateLaporan()">
                <i class="fas fa-search"></i> Tampilkan
              </button>
              <button class="btn btn-danger" onclick="exportPDF()">
                <i class="fas fa-file-pdf"></i> Export PDF
              </button>
            </div>
          </div>
          <div id="laporanStats" style="margin-top:14px;padding:12px 16px;background:var(--light-blue);border-radius:var(--radius-sm);font-size:14px;font-weight:600;color:var(--primary-dark);">
            Klik "Tampilkan" untuk melihat laporan
          </div>
        </div>

        <div class="chart-card" style="margin-bottom:20px;">
          <div class="card-header" style="margin-bottom:14px;">
            <div>
              <div class="card-title">Export Cepat per Persekutuan</div>
              <div class="card-subtitle">Langsung download PDF kehadiran masing-masing persekutuan</div>
            </div>
            <div style="display:flex;align-items:center;gap:8px;">
              <label style="font-size:12px;font-weight:700;color:var(--gray-700);">Bulan:</label>
              <input type="month" id="exportCepatBulan"
                     style="padding:7px 12px;border:2px solid var(--medium-blue);border-radius:var(--radius-sm);
                            font-family:'Nunito',sans-serif;font-weight:700;color:var(--gray-700);background:white;">
            </div>
          </div>
          <div style="display:flex;gap:12px;flex-wrap:wrap;">
            <button class="btn" onclick="exportPDFPerPersekutuan(0)"
                    style="background:#1565C0;color:white;gap:6px;">
              <i class="fas fa-file-pdf"></i> Semua Persekutuan
            </button>
            <button class="btn" onclick="exportPDFPerPersekutuan(1)"
                    style="background:#C62828;color:white;gap:6px;">
              <i class="fas fa-file-pdf"></i> Sekolah Minggu
            </button>
            <button class="btn" onclick="exportPDFPerPersekutuan(2)"
                    style="background:#00695C;color:white;gap:6px;">
              <i class="fas fa-file-pdf"></i> AOG
            </button>
            <button class="btn" onclick="exportPDFPerPersekutuan(3)"
                    style="background:#1565C0;color:white;gap:6px;opacity:0.85;">
              <i class="fas fa-file-pdf"></i> Forward
            </button>
            <button class="btn" onclick="exportPDFPerPersekutuan(4)"
                    style="background:#2E7D32;color:white;gap:6px;">
              <i class="fas fa-file-pdf"></i> Keluarga
            </button>
          </div>
        </div>

        <div class="table-card">
          <div class="table-wrap">
            <table class="data-table">
              <thead><tr>
                <th>#</th><th>Nama</th><th>Persekutuan</th><th class="hide-mobile">Kategori Ibadah</th><th class="hide-mobile">Tanggal</th><th>Waktu Hadir</th>
              </tr></thead>
              <tbody id="laporanTableBody">
                <tr><td colspan="6" style="text-align:center;padding:40px;color:#718096;">
                  <i class="fas fa-file-alt" style="font-size:40px;color:var(--medium-blue);display:block;margin-bottom:12px;"></i>
                  Pilih filter dan klik Tampilkan
                </td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </section>
      <section id="page-persekutuan" class="page-section">

        <!-- Header -->
        <div class="table-toolbar" style="margin-bottom:24px;">
          <div>
            <div class="card-title" style="font-size:20px;">
              <i class="fas fa-church" style="color:var(--primary);margin-right:8px;"></i>
              Data Persekutuan
            </div>
            <div class="card-subtitle">Pilih persekutuan untuk melihat detail anggota</div>
          </div>
          <div style="display:flex;align-items:center;gap:10px;">
            <label style="font-weight:700;font-size:13px;color:var(--gray-700);">
              <i class="fas fa-calendar-alt" style="margin-right:4px;color:var(--primary);"></i>Bulan:
            </label>
            <input type="month" id="persekutuanBulanFilter"
                   style="padding:8px 14px;border:2px solid var(--medium-blue);border-radius:var(--radius-sm);
                          font-family:'Nunito',sans-serif;font-weight:700;color:var(--gray-700);background:white;cursor:pointer;"
                   onchange="loadPersekutuanPage()">
          </div>
        </div>

        <div class="persekutuan-grid" id="persekutuanGrid">
          <div style="grid-column:1/-1;text-align:center;padding:40px;color:var(--gray-500);">
            <i class="fas fa-circle-notch fa-spin" style="font-size:32px;color:var(--primary);"></i>
            <p style="margin-top:12px;font-weight:600;">Memuat data persekutuan...</p>
          </div>
        </div>

      </section>

      <section id="page-persekutuan-detail" class="page-section">

        <div class="table-toolbar" style="margin-bottom:24px;">
          <div style="display:flex;align-items:center;gap:16px;">
            <button class="btn btn-outline" onclick="showPage('persekutuan')" style="gap:6px;">
              <i class="fas fa-arrow-left"></i> Kembali
            </button>
            <div>
              <div class="card-title" style="font-size:20px;display:flex;align-items:center;gap:10px;">
                <span id="detailPersekutuanIcon" style="font-size:28px;">🙏</span>
                <span id="detailPersekutuanNama">Persekutuan</span>
              </div>
              <div class="card-subtitle" id="detailPersekutuanDesc">Detail anggota dan kehadiran</div>
            </div>
          </div>
          <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
            <input type="month" id="detailBulanFilter"
                   style="padding:8px 14px;border:2px solid var(--medium-blue);border-radius:var(--radius-sm);
                          font-family:'Nunito',sans-serif;font-weight:700;color:var(--gray-700);background:white;"
                   onchange="reloadDetailPersekutuan()">
            <button id="btnExportDetailPersekutuan" class="btn btn-danger" onclick="exportPDFDetailPersekutuan()">
              <i class="fas fa-file-pdf"></i> Export PDF Persekutuan Ini
            </button>
          </div>
        </div>

        <div class="stats-grid" id="detailPersekutuanStats" style="margin-bottom:24px;">
        </div>

        <div class="table-card">
          <div class="table-toolbar">
            <div>
              <div class="card-title">Daftar Anggota</div>
              <div class="card-subtitle">Anggota terdaftar dalam persekutuan ini</div>
            </div>
            <input type="text" class="search-input" id="detailAnggotaSearch"
                   placeholder="🔍 Cari nama, RFID..."
                   oninput="searchDetailAnggota()">
          </div>
          <div class="table-wrap">
            <table class="data-table">
              <thead>
                <tr>
                  <th>#</th>
                  <th>Nama Anggota</th>
                  <th class="hide-mobile">No. Telepon</th>
                  <th class="hide-mobile">RFID UID</th>
                  <th>Status</th>
                  <th style="text-align:center;">Hadir Bulan Ini</th>
                </tr>
              </thead>
              <tbody id="detailAnggotaBody">
                <tr><td colspan="6" style="text-align:center;padding:30px;">Memuat...</td></tr>
              </tbody>
            </table>
          </div>
        </div>

      </section>

    </div>
  </div>
</div>
<div class="toast-container" id="toastContainer"></div>


<div class="modal-overlay" id="modalAbsenManual" style="display:none;">
  <div class="modal" style="max-width:520px;">
    <div class="modal-header">
      <h3><i class="fas fa-keyboard" style="margin-right:8px;"></i>Absensi Manual</h3>
      <button class="modal-close" onclick="closeModal('modalAbsenManual')">✕</button>
    </div>
    <div class="modal-body" style="padding-top:0;">

      <div style="display:flex;border-bottom:2px solid var(--light-blue);margin-bottom:20px;">
        <button id="tabTerdaftar" onclick="switchAbsenTab('terdaftar')"
                style="flex:1;padding:12px;border:none;background:none;font-family:'Nunito',sans-serif;
                       font-weight:800;font-size:13px;color:var(--primary);border-bottom:3px solid var(--primary);
                       margin-bottom:-2px;cursor:pointer;">
          <i class="fas fa-search" style="margin-right:6px;"></i>Cari Anggota Terdaftar
        </button>
        <button id="tabBaru" onclick="switchAbsenTab('baru')"
                style="flex:1;padding:12px;border:none;background:none;font-family:'Nunito',sans-serif;
                       font-weight:800;font-size:13px;color:var(--gray-500);border-bottom:3px solid transparent;
                       margin-bottom:-2px;cursor:pointer;">
          <i class="fas fa-user-plus" style="margin-right:6px;"></i>Tamu / Non-Anggota
        </button>
      </div>

      <div id="panelTerdaftar">
        <div style="position:relative;margin-bottom:12px;">
          <i class="fas fa-search" style="position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--gray-400);"></i>
          <input type="text" id="manualCariAnggota" class="form-control"
                 placeholder="Ketik nama atau UID kartu..."
                 style="padding-left:36px;"
                 oninput="cariAnggotaManual(this.value)">
        </div>
        <div id="hasilCariAnggota"
             style="max-height:260px;overflow-y:auto;border:2px solid var(--light-blue);
                    border-radius:var(--radius-sm);display:none;">
        </div>
        <div id="anggotaTerpilih" style="display:none;margin-top:12px;padding:12px 16px;
             background:var(--light-blue);border-radius:var(--radius-sm);border:2px solid var(--medium-blue);">
          <div style="display:flex;align-items:center;justify-content:space-between;">
            <div>
              <div style="font-weight:800;font-size:15px;color:var(--primary-dark);" id="terpilihNama">-</div>
              <div style="font-size:12px;color:var(--gray-500);margin-top:2px;" id="terpilihInfo">-</div>
            </div>
            <button onclick="batalPilihAnggota()"
                    style="background:none;border:none;color:var(--gray-400);cursor:pointer;font-size:18px;padding:4px;">✕</button>
          </div>
        </div>
        <p style="color:#a0aec0;font-size:12px;margin-top:10px;text-align:center;">
          <i class="fas fa-info-circle"></i> Absensi tercatat atas nama anggota terdaftar
        </p>
      </div>

      <div id="panelBaru" style="display:none;">
        <p style="color:#718096;margin-bottom:16px;font-size:13px;">
          Untuk tamu atau jemaat yang belum terdaftar di sistem.
        </p>
        <div class="form-group">
          <label>Nama Lengkap *</label>
          <input type="text" id="manualNama" class="form-control" placeholder="Masukkan nama jemaat">
        </div>
        <div class="form-group">
          <label>Persekutuan</label>
          <select id="manualPersekutuan" class="form-control">
            <option value="">-- Pilih Persekutuan --</option>
            <option value="1">Sekolah Minggu</option>
            <option value="2">AOG</option>
            <option value="3">Forward</option>
            <option value="4">Keluarga</option>
          </select>
        </div>
      </div>

    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modalAbsenManual')">Batal</button>
      <button class="btn btn-primary" onclick="saveAbsenManual()">
        <i class="fas fa-check"></i> Simpan Absensi
      </button>
    </div>
  </div>
</div>

<div class="modal-overlay" id="modalAnggota" style="display:none;">
  <div class="modal" style="max-width:640px;">
    <div class="modal-header">
      <h3 id="modalAnggotaTitle"><i class="fas fa-user-plus" style="margin-right:8px;"></i>Tambah Anggota</h3>
      <button class="modal-close" onclick="closeModal('modalAnggota')">✕</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="anggotaId">
      <div class="form-grid">
        <div class="form-group">
          <label>Nama Lengkap *</label>
          <input type="text" id="anggotaNama" class="form-control" placeholder="Nama jemaat">
        </div>
        <div class="form-group">
          <label>RFID UID</label>
          <input type="text" id="anggotaRFID" class="form-control" placeholder="Contoh: A1B2C3D4">
        </div>
        <div class="form-group">
          <label>No. Telepon</label>
          <input type="text" id="anggotaTelp" class="form-control" placeholder="08xxxxxxxxxx">
        </div>
        <div class="form-group">
          <label>Persekutuan</label>
          <select id="anggotaPersekutuan" class="form-control">
            <option value="">-- Pilih --</option>
            <option value="1">Sekolah Minggu</option>
            <option value="2">AOG</option>
            <option value="3">Forward</option>
            <option value="4">Keluarga</option>
          </select>
        </div>
        <div class="form-group" style="grid-column:1/-1;">
          <label>Alamat</label>
          <textarea id="anggotaAlamat" class="form-control" placeholder="Alamat lengkap"></textarea>
        </div>
        <div class="form-group">
          <label>Status</label>
          <select id="anggotaAktif" class="form-control">
            <option value="1">Aktif</option>
            <option value="0">Non-Aktif</option>
          </select>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modalAnggota')">Batal</button>
      <button class="btn btn-primary" onclick="saveAnggota()">
        <i class="fas fa-save"></i> Simpan
      </button>
    </div>
  </div>
</div>

<div class="modal-overlay" id="modalSesi" style="display:none;">
  <div class="modal">
    <div class="modal-header">
      <h3 id="modalSesiTitle"><i class="fas fa-calendar-plus" style="margin-right:8px;"></i>Tambah Sesi Ibadah</h3>
      <button class="modal-close" onclick="closeModal('modalSesi')">✕</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="sesiId">
      <div class="form-group">
        <label>Kategori Ibadah *</label>
        <select id="sesiKategori" class="form-control"></select>
      </div>
      <div class="form-grid">
        <div class="form-group">
          <label>Tanggal *</label>
          <input type="date" id="sesiTanggal" class="form-control">
        </div>
        <div class="form-group">
          <label>Status</label>
          <select id="sesiStatus" class="form-control">
            <option value="aktif">Aktif</option>
            <option value="selesai">Selesai</option>
          </select>
        </div>
        <div class="form-group">
          <label>Waktu Mulai</label>
          <input type="time" id="sesiWaktuMulai" class="form-control">
        </div>
        <div class="form-group">
          <label>Waktu Selesai</label>
          <input type="time" id="sesiWaktuSelesai" class="form-control">
        </div>
        <div class="form-group" style="grid-column:1/-1;">
          <label>Lokasi</label>
          <input type="text" id="sesiLokasi" class="form-control" placeholder="Contoh: Gedung Gereja Utama">
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modalSesi')">Batal</button>
      <button class="btn btn-primary" onclick="saveSesi()">
        <i class="fas fa-save"></i> Simpan
      </button>
    </div>
  </div>
</div>

<div class="modal-overlay" id="modalKategori" style="display:none;">
  <div class="modal">
    <div class="modal-header">
      <h3 id="modalKategoriTitle"><i class="fas fa-tag" style="margin-right:8px;"></i>Tambah Kategori</h3>
      <button class="modal-close" onclick="closeModal('modalKategori')">✕</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="kategoriId">
      <div class="form-group">
        <label>Nama Kategori *</label>
        <input type="text" id="kategoriNama" class="form-control" placeholder="Contoh: Ibadah Raya Hari Minggu">
      </div>
      <div class="form-group">
        <label>Deskripsi</label>
        <textarea id="kategoriDeskripsi" class="form-control" placeholder="Keterangan kategori ibadah"></textarea>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modalKategori')">Batal</button>
      <button class="btn btn-primary" onclick="saveKategori()">
        <i class="fas fa-save"></i> Simpan
      </button>
    </div>
  </div>
</div>

<script src="js/app.js?v=<?= time() ?>"></script>

<div class="modal-overlay" id="modalHapusSesiTerpilih" style="display:none;">
  <div class="modal" style="max-width:460px;">
    <div class="modal-header" style="background:linear-gradient(135deg,#B71C1C,#C62828);">
      <h3 style="color:white;"><i class="fas fa-exclamation-triangle" style="margin-right:8px;"></i>Konfirmasi Hapus Sesi</h3>
      <button class="modal-close" onclick="closeModal('modalHapusSesiTerpilih')" style="color:white;">&#10005;</button>
    </div>
    <div class="modal-body" style="text-align:center;">
      <div style="font-size:48px;margin-bottom:12px;">&#9888;&#65039;</div>
      <p id="modalHapusSesiInfo" style="font-weight:800;font-size:15px;color:#B71C1C;margin-bottom:8px;">Hapus sesi terpilih?</p>
      <p style="color:#718096;font-size:13px;line-height:1.6;">Data absensi yang terkait dengan sesi ini juga akan <strong>ikut terhapus</strong>.<br>Tindakan ini tidak dapat dibatalkan.</p>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modalHapusSesiTerpilih')">Batal</button>
      <button class="btn btn-danger" id="btnEksekusiHapusSesi" onclick="eksekusiHapusSesi()">
        <i class="fas fa-trash-alt"></i> Ya, Hapus
      </button>
    </div>
  </div>
</div>

<div class="modal-overlay" id="modalHapusTerpilih" style="display:none;">
  <div class="modal" style="max-width:460px;">
    <div class="modal-header" style="background:linear-gradient(135deg,#B71C1C,#C62828);">
      <h3 style="color:white;"><i class="fas fa-exclamation-triangle" style="margin-right:8px;"></i>Konfirmasi Hapus</h3>
      <button class="modal-close" onclick="closeModal('modalHapusTerpilih')" style="color:white;">&#10005;</button>
    </div>
    <div class="modal-body" style="text-align:center;">
      <div style="font-size:48px;margin-bottom:12px;">&#9888;&#65039;</div>
      <p id="modalHapusTerpilihInfo" style="font-weight:800;font-size:15px;color:#B71C1C;margin-bottom:8px;">Hapus anggota terpilih?</p>
      <p style="color:#718096;font-size:13px;line-height:1.6;">Data absensi yang sudah tercatat <strong>tidak ikut terhapus</strong>.<br>Tindakan ini tidak dapat dibatalkan.</p>
    </div>
    <div class="modal-footer">
      <button class="btn btn-outline" onclick="closeModal('modalHapusTerpilih')">Batal</button>
      <button class="btn btn-danger" id="btnEksekusiHapusTerpilih" onclick="eksekusiHapusTerpilih()">
        <i class="fas fa-trash-alt"></i> Ya, Hapus
      </button>
    </div>
  </div>
</div>
</body>
</html>