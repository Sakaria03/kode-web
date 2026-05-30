<?php

require_once '../config.php';
requireLogin();

$tipe          = clean($_GET['tipe'] ?? 'bulanan');
$tanggal       = clean($_GET['tanggal'] ?? date('Y-m-d'));
$bulan         = clean($_GET['bulan'] ?? date('Y-m'));
$idKategori    = (int)($_GET['id_kategori'] ?? 0);
$idPersekutuan = (int)($_GET['id_persekutuan'] ?? 0);

$db = getDB();


$where  = "WHERE 1=1";
$params = [];

$bulanLabel = date('F Y', strtotime($bulan . '-01'));

if ($tipe === 'harian') {
    $where      .= " AND DATE(s.tanggal) = ?";
    $params[]    = $tanggal;
    $periodLabel = 'Hari: ' . date('d F Y', strtotime($tanggal));
} elseif ($tipe === 'persekutuan') {
    $where      .= " AND DATE_FORMAT(s.tanggal, '%Y-%m') = ?";
    $params[]    = $bulan;
    $periodLabel = 'Bulan: ' . date('F Y', strtotime($bulan . '-01'));
} else {
    $where      .= " AND DATE_FORMAT(s.tanggal, '%Y-%m') = ?";
    $params[]    = $bulan;
    $periodLabel = 'Bulan: ' . date('F Y', strtotime($bulan . '-01'));
}

if ($idKategori) {
    $where    .= " AND s.id_kategori = ?";
    $params[]  = $idKategori;
}

$kategoriNama = '';
if ($idKategori) {
    $stmtK = $db->prepare("SELECT nama FROM kategori_ibadah WHERE id = ?");
    $stmtK->execute([$idKategori]);
    $kategoriNama = $stmtK->fetchColumn() ?: '';
}


$persekutuanNama = '';
if ($idPersekutuan) {
    $where    .= " AND a.id_persekutuan = ?";
    $params[]  = $idPersekutuan;

    $stmtP = $db->prepare("SELECT nama FROM persekutuan WHERE id = ?");
    $stmtP->execute([$idPersekutuan]);
    $persekutuanNama = $stmtP->fetchColumn() ?: '';
}


$stmtSesi = $db->prepare("
    SELECT DISTINCT s.id, DATE_FORMAT(s.tanggal, '%d %b') AS tgl_label,
           DATE_FORMAT(s.tanggal, '%Y-%m-%d') AS tgl_raw,
           s.tanggal
    FROM sesi_ibadah s
    LEFT JOIN absensi a ON a.id_sesi = s.id
    $where
    ORDER BY s.tanggal ASC
");
$stmtSesi->execute($params);
$sesiList = $stmtSesi->fetchAll();


$stmtAll = $db->prepare("
    SELECT
        COALESCE(ang.nama, a.nama_manual)      AS nama,
        COALESCE(p.nama, '-')                  AS persekutuan,

        k.nama                                 AS kategori_ibadah,
        DATE_FORMAT(s.tanggal, '%Y-%m-%d')     AS tgl_sesi,
        DATE_FORMAT(s.tanggal, '%d %b')        AS tgl_label,
        a.metode
    FROM absensi a
    LEFT JOIN anggota         ang ON a.id_anggota    = ang.id
    LEFT JOIN persekutuan     p   ON a.id_persekutuan = p.id
    LEFT JOIN sesi_ibadah     s   ON a.id_sesi        = s.id
    LEFT JOIN kategori_ibadah k   ON s.id_kategori    = k.id
    $where
    ORDER BY COALESCE(ang.nama, a.nama_manual) ASC, s.tanggal ASC
");
$stmtAll->execute($params);
$allData = $stmtAll->fetchAll();

$memberData  = []; 
$tglCols     = []; 

foreach ($sesiList as $sesi) {
    $tglCols[$sesi['tgl_raw']] = $sesi['tgl_label'];
}

foreach ($allData as $row) {
    $key = $row['nama'] . '|' . $row['persekutuan'];
    if (!isset($memberData[$key])) {
        $memberData[$key] = [
            'nama'        => $row['nama'],
            'persekutuan' => $row['persekutuan'],
            'hadir'       => [],
            'total'       => 0,
        ];
    }
    $memberData[$key]['hadir'][$row['tgl_sesi']] = true;
    $memberData[$key]['total']++;
}

$summary = [];
$total   = count($allData);
foreach ($allData as $row) {
    $p = $row['persekutuan'];
    $summary[$p] = ($summary[$p] ?? 0) + 1;
}


$perTglSummary = []; // [tgl => [persekutuan => count]]
foreach ($allData as $row) {
    $t = $row['tgl_sesi'];
    $p = $row['persekutuan'];
    if (!isset($perTglSummary[$t])) $perTglSummary[$t] = [];
    $perTglSummary[$t][$p] = ($perTglSummary[$t][$p] ?? 0) + 1;
}


$totalAnggotaMap = [];
if ($idPersekutuan) {
    $stmtA = $db->prepare("SELECT COUNT(*) FROM anggota WHERE id_persekutuan = ? AND aktif = 1");
    $stmtA->execute([$idPersekutuan]);
    $totalAnggotaMap[$persekutuanNama] = (int)$stmtA->fetchColumn();
} else {
    $stmtA = $db->prepare("
        SELECT p.nama, COUNT(a.id) AS total
        FROM persekutuan p
        LEFT JOIN anggota a ON a.id_persekutuan = p.id AND a.aktif = 1
        GROUP BY p.id, p.nama
    ");
    $stmtA->execute();
    foreach ($stmtA->fetchAll() as $rowA) {
        $totalAnggotaMap[$rowA['nama']] = (int)$rowA['total'];
    }
}
$totalAnggotaKeseluruhan = array_sum($totalAnggotaMap);

$colors = [
    'Sekolah Minggu' => '#C62828',
    'AOG'            => '#00695C',
    'Forward'        => '#1565C0',
    'Keluarga'       => '#2E7D32',
    'Pelajar'        => '#6A1B9A',
    'Anak'           => '#E65100',
];


if ($persekutuanNama && $kategoriNama) {
    $judulLaporan = 'ABSENSI IBADAH RAYA ' . strtoupper($bulanLabel) . ' (' . strtoupper($persekutuanNama) . ')';
    $subJudul     = 'Persekutuan ' . $persekutuanNama . ' | ' . $kategoriNama;
} elseif ($persekutuanNama) {
    $judulLaporan = 'ABSENSI IBADAH RAYA ' . strtoupper($bulanLabel) . ' (' . strtoupper($persekutuanNama) . ')';
    $subJudul     = 'Persekutuan ' . $persekutuanNama;
} elseif ($kategoriNama) {
    $judulLaporan = 'ABSENSI IBADAH RAYA ' . strtoupper($bulanLabel);
    $subJudul     = $kategoriNama;
} else {
    $judulLaporan = 'ABSENSI IBADAH RAYA ' . strtoupper($bulanLabel);
    $subJudul     = 'Semua Persekutuan';
}

$persekutuanColor = $idPersekutuan && $persekutuanNama ? ($colors[$persekutuanNama] ?? '#1565C0') : '#1565C0';

$jumlahSesi = count($tglCols);
$rataRata   = $jumlahSesi > 0 ? round($total / $jumlahSesi) : 0;


$logoBase64 = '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';

?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($judulLaporan) ?> - GKKD Timika</title>
  <link rel="stylesheet" href="../css/export_pdf.css">
  <style>
   
    table.tbl-absensi th            { background: <?= $persekutuanColor ?>; }
    table.tbl-absensi td.hadir-check { color: <?= $persekutuanColor ?>; }
    table.tbl-absensi td.total-cell  { color: <?= $persekutuanColor ?>; }
  </style>
</head>
<body>


<div class="no-print" style="text-align:center;padding:12px;background:#1565C0;color:white;margin-bottom:4px;">
  <button onclick="window.print()"
    style="background:white;color:#1565C0;border:none;padding:8px 22px;
           border-radius:6px;font-weight:bold;cursor:pointer;font-size:13px;">
    🖨️ Cetak / Simpan PDF
  </button>
  <button onclick="window.close()"
    style="background:rgba(255,255,255,0.15);color:white;border:1px solid white;
           padding:8px 22px;border-radius:6px;font-weight:bold;cursor:pointer;
           font-size:13px;margin-left:8px;">
    ✕ Tutup
  </button>
</div>

<div style="padding:20px 28px;">

  <div class="kop-surat">
    <img class="kop-logo"
         src="data:image/jpeg;base64,<?= $logoBase64 ?>"
         alt="Logo GKKD Timika">
    <div class="kop-teks">
      <div class="gereja-nama">GKKD TIMIKA</div>
      <div class="gereja-fullname">Gereja Kristen Kemah Daud – Timika, Papua Tengah</div>
      <div class="laporan-judul"><?= htmlspecialchars($judulLaporan) ?></div>
      <?php if ($subJudul): ?>
        <div class="laporan-sub"><?= htmlspecialchars($subJudul) ?></div>
      <?php endif; ?>
    </div>
  </div>
  <hr class="kop-divider-top">
  <hr class="kop-divider-bottom">

  <div class="info-cetak">
    <span>📅 Periode: <strong><?= htmlspecialchars($periodLabel) ?></strong></span>
    <span>Dicetak oleh: <strong><?= htmlspecialchars($_SESSION['admin_nama']) ?></strong> &nbsp;|&nbsp; <?= date('d F Y, H:i') ?> WIT</span>
  </div>

  <?php if (empty($memberData)): ?>
  <div style="text-align:center;padding:40px;color:#999;">
    <p>Tidak ada data absensi untuk periode ini.</p>
  </div>
  <?php else: ?>

  <div class="section-title">📋 Data Absensi Jemaat</div>
  <table class="tbl-absensi">
    <thead>
      <tr>
        <th style="width:25px;">#</th>
        <th class="nama-col" style="min-width:140px;">NAMA</th>
        <?php if (!$idPersekutuan): ?>
        <th style="width:70px;">PERSEKUTUAN</th>
        <?php endif; ?>
        <?php foreach ($tglCols as $tglRaw => $tglLabel): ?>
        <th style="width:35px;"><?= htmlspecialchars($tglLabel) ?></th>
        <?php endforeach; ?>
        <th style="width:35px;">JMLH</th>
      </tr>
    </thead>
    <tbody>
      <?php $no = 1; foreach ($memberData as $key => $member): ?>
      <tr>
        <td><?= $no++ ?></td>
        <td class="nama-td"><?= htmlspecialchars($member['nama']) ?></td>
        <?php if (!$idPersekutuan):
              $bc = $colors[$member['persekutuan']] ?? '#546E7A'; ?>
        <td>
          <span class="badge-persekutuan" style="background:<?= $bc ?>;">
            <?= htmlspecialchars($member['persekutuan']) ?>
          </span>
        </td>
        <?php endif; ?>
        <?php foreach ($tglCols as $tglRaw => $tglLabel): ?>
        <td class="<?= isset($member['hadir'][$tglRaw]) ? 'hadir-check' : '' ?>">
          <?= isset($member['hadir'][$tglRaw]) ? '✓' : '' ?>
        </td>
        <?php endforeach; ?>
        <td class="total-cell"><?= $member['total'] ?></td>
      </tr>
      <?php endforeach; ?>

      <tr class="row-total">
        <td colspan="<?= $idPersekutuan ? 2 : 3 ?>" style="text-align:center;"><strong>TOTAL HADIR</strong></td>
        <?php
         
          $totalPerTgl = [];
          foreach ($memberData as $member) {
              foreach ($tglCols as $tglRaw => $tglLabel) {
                  $totalPerTgl[$tglRaw] = ($totalPerTgl[$tglRaw] ?? 0) + (isset($member['hadir'][$tglRaw]) ? 1 : 0);
              }
          }
        ?>
        <?php foreach ($tglCols as $tglRaw => $tglLabel): ?>
        <td><strong><?= $totalPerTgl[$tglRaw] ?? 0 ?></strong></td>
        <?php endforeach; ?>
        <td><strong><?= $total ?></strong></td>
      </tr>
    </tbody>
  </table>

  <?php if (!empty($summary) && count($tglCols) > 1): ?>
  <div class="section-title">📊 Ringkasan Kehadiran per Tanggal Ibadah</div>
  <table class="tbl-summary">
    <thead>
      <tr>
        <th class="left" style="width:120px;">PERSEKUTUAN</th>
        <?php foreach ($tglCols as $tglRaw => $tglLabel): ?>
        <th><?= htmlspecialchars($tglLabel) ?></th>
        <?php endforeach; ?>
        <th>TOTAL</th>
        <th>ANGGOTA</th>
        <th>% RATA</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($summary as $pName => $jumlahTotal):
            $c     = $colors[$pName] ?? '#546E7A';
            $tAngg = $totalAnggotaMap[$pName] ?? 0; ?>
      <tr>
        <td class="left">
          <span class="badge" style="background:<?= $c ?>;">
            <?= htmlspecialchars($pName) ?>
          </span>
        </td>
        <?php foreach ($tglCols as $tglRaw => $tglLabel):
              $cnt = $perTglSummary[$tglRaw][$pName] ?? 0; ?>
        <td><?= $cnt > 0 ? "<strong>$cnt</strong>" : '-' ?></td>
        <?php endforeach; ?>
        <td><strong><?= $jumlahTotal ?></strong></td>
        <td><?= $tAngg ?></td>
        <td>
          <?php $avg = ($jumlahSesi > 0 && $tAngg > 0) ? round(($jumlahTotal / $jumlahSesi) / $tAngg * 100) : 0; ?>
          <strong style="color:<?= $c ?>;"><?= $avg ?>%</strong>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php
        $totalAnggotaCard = $idPersekutuan ? ($totalAnggotaMap[$persekutuanNama] ?? 0) : $totalAnggotaKeseluruhan;
        $persenTotal = ($jumlahSesi > 0 && $totalAnggotaCard > 0) ? round(($total / $jumlahSesi) / $totalAnggotaCard * 100) : 0;
      ?>
      <tr class="total-row">
        <td class="left"><strong>TOTAL</strong></td>
        <?php foreach ($tglCols as $tglRaw => $tglLabel):
              $tglTotal = array_sum($perTglSummary[$tglRaw] ?? []); ?>
        <td><strong><?= $tglTotal ?></strong></td>
        <?php endforeach; ?>
        <td><strong><?= $total ?></strong></td>
        <td><strong><?= $totalAnggotaCard ?></strong></td>
        <td><strong><?= $persenTotal ?>%</strong></td>
      </tr>
    </tbody>
  </table>
  <?php endif; ?>

  <div class="section-title">📈 Nilai Rata-rata Ibadah <?= htmlspecialchars($bulanLabel) ?></div>
  <table class="tbl-rekap">
    <thead>
      <tr>
        <th class="left" style="width:100px;">TANGGAL</th>
        <?php foreach ($summary as $pName => $c): ?>
        <th><?= htmlspecialchars($pName) ?></th>
        <?php endforeach; ?>
        <th>TOTAL KEHADIRAN</th>
        <th>KETERANGAN</th>
      </tr>
    </thead>
    <tbody>
      <?php
        $grandTotals = array_fill_keys(array_keys($summary), 0);
        foreach ($tglCols as $tglRaw => $tglLabel):
          $rowTotal = 0;
          foreach ($summary as $pName => $c) {
              $cnt = $perTglSummary[$tglRaw][$pName] ?? 0;
              $grandTotals[$pName] += $cnt;
              $rowTotal += $cnt;
          }
      ?>
      <tr>
        <td class="left"><strong><?= htmlspecialchars(date('d F Y', strtotime($tglRaw))) ?></strong></td>
        <?php foreach ($summary as $pName => $c):
              $cnt = $perTglSummary[$tglRaw][$pName] ?? 0; ?>
        <td><?= $cnt > 0 ? $cnt : '-' ?></td>
        <?php endforeach; ?>
        <td><strong><?= $rowTotal ?></strong></td>
        <td style="font-size:9px;color:#777;">—</td>
      </tr>
      <?php endforeach; ?>

      <tr class="total-row">
        <td class="left"><strong>JUMLAH</strong></td>
        <?php $grandSum = 0; foreach ($grandTotals as $pName => $tot): $grandSum += $tot; ?>
        <td><strong><?= $tot ?></strong></td>
        <?php endforeach; ?>
        <td><strong><?= $grandSum ?></strong></td>
        <td></td>
      </tr>

           <tr class="rata-row">
        <td class="left"><strong>RATA-RATA</strong></td>
        <?php $rataSum = 0; foreach ($grandTotals as $pName => $tot):
              $rata = $jumlahSesi > 0 ? round($tot / $jumlahSesi, 1) : 0;
              $rataSum += $rata; ?>
        <td><strong><?= $rata ?></strong></td>
        <?php endforeach; ?>
        <td><strong><?= round($grandSum / max($jumlahSesi, 1), 1) ?></strong></td>
        <td style="font-size:9px;color:#555;">Rata-rata per sesi</td>
      </tr>
    </tbody>
  </table>

   <div style="font-size:9px;color:#666;margin-top:-10px;margin-bottom:16px;padding:6px 8px;background:#FFFDE7;border-left:3px solid #F9A825;border-radius:0 4px 4px 0;">
    <strong>Cat:</strong> Nilai rata-rata didapat berdasarkan jumlah kehadiran dibagi jumlah sesi ibadah (<?= $jumlahSesi ?> sesi).
  </div>

  <?php endif; ?>

  <div class="footer">
    <p>
      <strong>GKKD TIMIKA</strong> – Sistem Absensi RFID &nbsp;|&nbsp;
      Dicetak oleh: <strong><?= htmlspecialchars($_SESSION['admin_nama']) ?></strong>
    </p>
    <p>Dokumen ini digenerate secara otomatis pada <?= date('d F Y H:i:s') ?> WIT</p>
  </div>

</div>
</body>
</html>