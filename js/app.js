const App = {
  currentPage: 'dashboard',
  mqttClient: null,
  mqttConnected: false,
  currentSesi: null,
  currentPersekutuan: null,
  charts: {},
  rfidBuffer: '',
  rfidTimeout: null,
  rfidListenerReady: false,
  rfidProcessing: false,
  rfidFromScanner: false,
  absenTab: 'terdaftar',         
  absenAnggotaTerpilih: null,   
};

function toggleSidebar() {
  const sidebar = document.querySelector('.sidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  const btn = document.getElementById('hamburgerBtn');

  const isOpen = sidebar.classList.toggle('open');
  btn.classList.toggle('active', isOpen);

  if (backdrop) {
    backdrop.classList.toggle('show', isOpen);
  }

  document.body.style.overflow = isOpen ? 'hidden' : '';
}

function closeSidebar() {
  const sidebar = document.querySelector('.sidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  const btn = document.getElementById('hamburgerBtn');
  sidebar.classList.remove('open');
  btn && btn.classList.remove('active');
  if (backdrop) backdrop.classList.remove('show');
  document.body.style.overflow = '';
}

function showPage(pageName) {
  document.querySelectorAll('.page-section').forEach(el => el.classList.remove('active'));
  document.querySelectorAll('.nav-item').forEach(el => el.classList.remove('active'));

  const page = document.getElementById('page-' + pageName);
  if (page) {
    page.classList.add('active');
    App.currentPage = pageName;
  }

  const navItem = document.querySelector(`[data-page="${pageName}"]`);
  if (navItem) navItem.classList.add('active');

  if (window.innerWidth <= 768) closeSidebar();

  const titles = {
    dashboard: 'Dashboard Absensi',
    absensi: 'Absensi Ibadah',
    anggota: 'Data Anggota',
    sesi: 'Sesi Ibadah',
    laporan: 'Laporan Absensi',
    kategori: 'Kategori Ibadah',
    persekutuan: 'Data Persekutuan',
    'persekutuan-detail': 'Detail Persekutuan',
    pengaturan: 'Pengaturan'
  };
  const titleEl = document.querySelector('.topbar-title');
  if (titleEl) titleEl.textContent = titles[pageName] || 'Dashboard';

  if (pageName === 'dashboard') loadDashboardData();
  if (pageName === 'absensi') loadAbsensiPage();
  if (pageName === 'anggota') loadAnggota();
  if (pageName === 'sesi') loadSesi();
  if (pageName === 'laporan') loadLaporan();
  if (pageName === 'kategori') loadKategori();
  if (pageName === 'persekutuan') loadPersekutuanPage();
}

const MQTT_QOS = 1;
const MQTT_RECONNECT_MS = 5000;
const MQTT_KEEPALIVE     = 60;

function updateMQTTStatus(connected, message = '') {
  App.mqttConnected = connected;
  const dot  = document.getElementById('mqttDot');
  const text = document.querySelector('.mqtt-text');
  if (connected) {
    if (dot)  dot.style.background  = '#22c55e';
    if (text) text.textContent = 'MQTT: Terhubung';
  } else {
    if (dot)  dot.style.background  = '#ef4444';
    if (text) text.textContent = 'MQTT: ' + (message || 'Terputus');
  }
  console.log('MQTT STATUS:', connected ? 'Terhubung' : message);
}

function initMQTT() {
  if (window.mqttInitRetries > 10) { return; }
  window.mqttInitRetries = (window.mqttInitRetries || 0) + 1;

  if (typeof Paho === "undefined") {
    console.error("❌ Paho.js belum load!");
    setTimeout(initMQTT, 1000);
    return;
  }

  window.mqttInitRetries = 0;

  const broker = window.mqttBroker || location.hostname;
  const port   = window.mqttPort   || 9001;
  const client = new Paho.Client(broker, port, '/mqtt', 'gkkd_web_' + Date.now());

  client.onConnectionLost = function(resp) {
    App.mqttConnected = false;
    updateMQTTStatus(false, 'Terputus');
    if (resp.errorCode !== 0) {
      setTimeout(() => connectMQTT(client), MQTT_RECONNECT_MS);
    }
  };

  client.onMessageArrived = function(msg) {
    const topic   = msg.destinationName;
    const payload = msg.payloadString;
    console.log('[MQTT] <<', topic, payload);
    try {
      const data = JSON.parse(payload);
      if (topic === 'gkkd/rfid/scan') {
        const modalAnggota = document.getElementById('modalAnggota');
        const modalTerbuka = modalAnggota && modalAnggota.style.display === 'flex';
        if (modalTerbuka && data.uid) {
          const rfidField = document.getElementById('anggotaRFID');
          if (rfidField) {
            rfidField.value = data.uid.toUpperCase();
            showToast('✅ UID kartu berhasil dibaca: ' + data.uid.toUpperCase(), 'success');
          }
        }
        return;
      }

      if (topic !== 'gkkd/rfid/status') return;

      const sekarang = Math.floor(Date.now() / 1000);
      if (data.ts && (sekarang - data.ts) > 5) {
        console.log('[MQTT] Pesan lama diabaikan, selisih:', (sekarang - data.ts) + ' detik');
        return;
      }

      // Tampilkan notifikasi berdasarkan status
      if (data.status === 'success') {
        showToast('✅ ' + data.nama + ' — ' + (data.persekutuan || '') + ' pukul ' + (data.waktu || ''), 'success');
        if (App.currentPage === 'dashboard') { loadAbsensiTerkini(); loadDashboardData(); }
        if (App.currentPage === 'absensi')   { loadAbsensiTerkini(); loadAbsensiTable(App.currentSesi); }
      } else if (data.status === 'duplicate') {
        showToast('⚠️ ' + data.nama + ' sudah absen di sesi ini', 'warning');
      } else if (data.status === 'unknown') {
        
        const modalAnggota = document.getElementById('modalAnggota');
        const modalTerbuka = modalAnggota && modalAnggota.style.display === 'flex';
        if (!modalTerbuka) {
          showToast('❌ Kartu tidak terdaftar: ' + (data.uid || ''), 'error');
        }
      }

    } catch(e) {}
  };

  App.mqttClient = client;
  connectMQTT(client);
}
function initSSE() {
  if (!window.EventSource) {
    console.warn('[SSE] Browser tidak mendukung EventSource, skip.');
    return;
  }
 
  let lastTs    = Math.floor(Date.now() / 1000) - 5;
  let retryMs   = 3000;
  let esHandle  = null;
 
  function connect() {
    esHandle = new EventSource('api/events.php?last_ts=' + lastTs);
 
    esHandle.addEventListener('absensi', function(e) {
      try {
        const d = JSON.parse(e.data);
        if (d._ts && d._ts > lastTs) lastTs = d._ts;
        if (App.currentPage === 'dashboard') { loadAbsensiTerkini(); loadDashboardData(); }
        if (App.currentPage === 'absensi')   { loadAbsensiTerkini(); }
      } catch(err) {}
    });
 
    esHandle.addEventListener('close', function() {
      esHandle.close();
      setTimeout(connect, retryMs);
    });
 
    esHandle.onerror = function() {
      esHandle.close();
      retryMs = Math.min(retryMs * 1.5, 30000);
      setTimeout(connect, retryMs);
    };
  }
 
  connect();
  console.log('[SSE] Inisialisasi realtime push');
}

function connectMQTT(client) {
  updateMQTTStatus(false, 'Menghubungkan...');

  client.connect({
    keepAliveInterval: MQTT_KEEPALIVE,
    cleanSession: true,
    useSSL: window.mqttSSL === true,  

    onSuccess: function() {
      App.mqttConnected = true;
      updateMQTTStatus(true, 'Terhubung');
      console.log('[MQTT] Terhubung! Subscribe QoS', MQTT_QOS);

      client.subscribe('gkkd/rfid/status', { qos: MQTT_QOS });
      client.subscribe('gkkd/rfid/scan',   { qos: MQTT_QOS });
    },

    onFailure: function(err) {
      App.mqttConnected = false;
      updateMQTTStatus(false, 'Gagal');
      console.warn('[MQTT] Gagal terhubung:', err.errorMessage);
      setTimeout(() => connectMQTT(client), MQTT_RECONNECT_MS);
    },
  });
}

function mqttPublish(topic, payload, retain) {
  if (!App.mqttClient || !App.mqttConnected) {
    console.warn('[MQTT] Tidak terhubung, pesan tidak dikirim');
    return false;
  }
  const msg = new Paho.MQTT.Message(
    typeof payload === 'object' ? JSON.stringify(payload) : String(payload)
  );
  msg.destinationName = topic;
  msg.qos             = MQTT_QOS;
  msg.retained        = retain === true;
  App.mqttClient.send(msg);
  console.log('[MQTT] Publish QoS', MQTT_QOS, '->', topic, payload);
  return true;
}

function handleRFIDScan(uid) {
  uid = (uid || '').trim().toUpperCase();
  if (!uid || uid.length < 4) return;

  const rfidInput = document.getElementById('rfidInput');
  if (rfidInput) rfidInput.value = uid;
 
  if (App.currentPage === 'absensi') {
   
    processRFID(uid);
  } else {
    showToast('Kartu RFID terdeteksi: ' + uid, 'info');
  }
}

function setupRFIDListener() {
 
  if (App.rfidListenerReady) return;
  App.rfidListenerReady = true;
  
document.addEventListener('keypress', function(e) {

    const modalAnggota = document.getElementById('modalAnggota');
    const modalAnggotaTerbuka = modalAnggota && modalAnggota.style.display === 'flex';

    if (modalAnggotaTerbuka) {
      if (e.key === 'Enter' && App.rfidBuffer.length >= 4) {
        const uid = App.rfidBuffer.toUpperCase();
        App.rfidBuffer = '';
        clearTimeout(App.rfidTimeout);
        const rfidField = document.getElementById('anggotaRFID');
        if (rfidField) rfidField.value = uid;
      } else if (e.key !== 'Enter') {
        App.rfidBuffer += e.key;
        clearTimeout(App.rfidTimeout);
        App.rfidTimeout = setTimeout(() => { App.rfidBuffer = ''; }, 100);
      }
      return; 
    }

    if (App.currentPage !== 'absensi') return;

    const tag = document.activeElement?.tagName;
    if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;

    if (e.key === 'Enter' && App.rfidBuffer.length >= 4) {
      const uid = App.rfidBuffer.toUpperCase();
      App.rfidBuffer = '';
      clearTimeout(App.rfidTimeout);

      const rfidInput = document.getElementById('rfidInput');
      if (rfidInput) rfidInput.value = uid;

      App.rfidFromScanner = true;
      processRFID(uid);
      setTimeout(() => { App.rfidFromScanner = false; }, 500);

    } else {
      App.rfidBuffer += e.key;
      clearTimeout(App.rfidTimeout);
      App.rfidTimeout = setTimeout(() => { App.rfidBuffer = ''; }, 100);
    }
  });

  const rfidInput = document.getElementById('rfidInput');
  if (rfidInput) {
    rfidInput.addEventListener('change', function() {

      if (App.rfidFromScanner) return;
      const uid = this.value.trim().toUpperCase();
      if (uid) processRFID(uid);
    });
  }
}

function processRFID(uid) {
  if (!uid || uid.length < 4) return;

  apiCall('api/absensi.php', { action: 'scan_rfid', uid, id_sesi: App.currentSesi }, function(res) {
    const resultEl = document.getElementById('scanResult');
    if (!resultEl) return;

    resultEl.classList.add('show');

    if (res.success) {
      resultEl.style.background = 'linear-gradient(135deg, #1B5E20, #2E7D32)';
      resultEl.innerHTML = `
        <div style="display:flex;align-items:center;gap:12px;">
          <div style="font-size:40px;">✅</div>
          <div>
            <div style="font-size:18px;font-weight:800;">${res.data.nama}</div>
            <div style="opacity:0.8;font-size:13px;">${res.data.persekutuan} • ${res.data.waktu}</div>
            <div style="margin-top:4px;font-size:12px;background:rgba(255,255,255,0.2);padding:3px 8px;border-radius:4px;display:inline-block;">
              ${res.data.metode === 'rfid' ? '📡 RFID' : '✏️ Manual'}
            </div>
          </div>
        </div>`;
      showToast('Absensi berhasil: ' + res.data.nama, 'success');
      loadAbsensiTerkini();
    } else if (res.type === 'duplicate') {
      resultEl.style.background = 'linear-gradient(135deg, #7B1FA2, #4A148C)';
      resultEl.innerHTML = `
        <div style="display:flex;align-items:center;gap:14px;">
          <div style="font-size:44px;filter:drop-shadow(0 0 6px rgba(255,255,255,0.4));">🚫</div>
          <div>
            <div style="font-size:13px;font-weight:600;letter-spacing:2px;opacity:0.85;text-transform:uppercase;margin-bottom:2px;">⛔ AKSES DITOLAK</div>
            <div style="font-size:17px;font-weight:800;">${escHtml(res.nama)}</div>
            <div style="opacity:0.75;font-size:12px;margin-top:3px;">UID <code style="background:rgba(255,255,255,0.15);padding:1px 6px;border-radius:4px;">${escHtml(uid)}</code> — sudah absen di sesi ini</div>
          </div>
        </div>`;
      showToast('⛔ Akses Ditolak — ' + res.nama + ' sudah absen di sesi ini', 'warning');
    } else {
      resultEl.style.background = 'linear-gradient(135deg, #B71C1C, #C62828)';
      resultEl.innerHTML = `
        <div style="display:flex;align-items:center;gap:12px;">
          <div style="font-size:40px;">❌</div>
          <div>
            <div style="font-size:16px;font-weight:700;">${res.message}</div>
            <div style="opacity:0.7;font-size:13px;">UID: ${escHtml(uid)}</div>
          </div>
        </div>`;
      showToast(res.message, 'error');
    }

    setTimeout(() => {
      resultEl.classList.remove('show');
      const rfidInput = document.getElementById('rfidInput');
      if (rfidInput) rfidInput.value = '';
    }, 4000);
  });
}

function loadDashboardData() {
  const bulan = getCurrentMonth();

  apiCall('api/dashboard.php', { action: 'stats', bulan }, function(res) {
    if (!res.success) return;
    const d = res.data;
    updateEl('statTotal', d.total_hari_ini || 0);
    updateEl('statSesiAktif', d.sesi_aktif || 0);
    updateEl('statAnggota', d.total_anggota || 0);
    updateEl('statBulanIni', d.total_bulan_ini || 0);
  });

  loadSesiListUntukGrafik();
  loadAbsensiTerkini();
}

function formatBulanLabel(bulan) {
  if (!bulan) return '';
  const [y, m] = bulan.split('-');
  const namaBulan = ['','Januari','Februari','Maret','April','Mei','Juni',
                     'Juli','Agustus','September','Oktober','November','Desember'];
  return namaBulan[parseInt(m)] + ' ' + y;
}



function loadChartPersekutuan(bulan) {

}

function loadChartMingguan(bulan) {

}

const CHART_COLORS = ['#FF6B6B', '#4ECDC4', '#45B7D1', '#96CEB4', '#FFA07A', '#9B59B6', '#F39C12', '#2ECC71'];

function fmtTanggalGrafik(tgl) {
  if (!tgl) return '';
  const d = new Date(tgl + 'T00:00:00');
  return d.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
}

function fmtWaktuGrafik(w) {
  if (!w) return '';
  return w.substring(0, 5).replace(':', '.') + ' WIT';
}

function loadSesiListUntukGrafik() {
  const sel   = document.getElementById('chartSesiFilter');
  const noMsg = document.getElementById('chartNoSesiMsg');
  if (!sel) return;

  sel.innerHTML = '<option value="">⏳ Memuat...</option>';

  apiCall('api/dashboard.php', { action: 'sesi_aktif_list' }, function(res) {
    if (!res.success || !res.data || res.data.length === 0) {
      sel.style.display   = 'none';
      if (noMsg) noMsg.style.display = 'block';
      renderGrafikEmpty();
      return;
    }

    if (noMsg) noMsg.style.display = 'none';
    sel.style.display = '';
    sel.innerHTML = '';

    const ph = document.createElement('option');
    ph.value = '';
    ph.textContent = '— Pilih Sesi Ibadah —';
    sel.appendChild(ph);

    const groups = {};
    res.data.forEach(function(s) {
      const key = s.bulan_key || s.tanggal.substring(0, 7);
      if (!groups[key]) groups[key] = { label: s.bulan_label || key, items: [] };
      groups[key].items.push(s);
    });

    Object.keys(groups).forEach(function(key) {
      const grp = document.createElement('optgroup');
      grp.label = '📅 ' + groups[key].label;
      groups[key].items.forEach(function(s) {
        const opt = document.createElement('option');
        opt.value = s.id;
        const waktu  = s.waktu_mulai ? ' · ' + fmtWaktuGrafik(s.waktu_mulai) : '';
        const lokasi = s.lokasi ? ' · ' + s.lokasi : '';
        const hadir  = s.total_hadir !== undefined ? ' (' + s.total_hadir + ' hadir)' : '';
        const status = s.status === 'aktif' ? ' 🟢' : ' ⚫';
        opt.textContent = s.nama_kategori + ' — ' + fmtTanggalGrafik(s.tanggal) + waktu + lokasi + hadir + status;
        grp.appendChild(opt);
      });
      sel.appendChild(grp);
    });

    // Cari sesi aktif pertama untuk auto-select
    const sesiAktif = res.data.find(function(s) { return s.status === 'aktif'; });
    const sesiTarget = sesiAktif || res.data[0]; // fallback ke sesi pertama jika tidak ada yang aktif

    sel.value = sesiTarget.id;
    loadGrafikBySesi(sesiTarget.id);
  });
}

function onSesiFilterChange() {
  const id = document.getElementById('chartSesiFilter')?.value;
  if (!id) { renderGrafikEmpty(); return; }
  loadGrafikBySesi(id);
}

function loadGrafikBySesi(id_sesi) {
  const sub1   = document.getElementById('chartPersekutuanSubtitle');
  const sub2   = document.getElementById('chartMingguanSubtitle');
  const badge  = document.getElementById('chartTotalBadge');
  const total  = document.getElementById('chartTotalHadir');
  const legend = document.getElementById('chartLegend');

  if (sub1) sub1.textContent = '⏳ Memuat data...';
  if (sub2) sub2.textContent = '⏳ Memuat data...';

  apiCall('api/dashboard.php', { action: 'chart_by_sesi', id_sesi: id_sesi }, function(res) {
    if (!res.success) {
      if (sub1) sub1.textContent = 'Gagal memuat data';
      return;
    }

    const info   = res.sesi_info;
    const labels = res.data.labels;
    const values = res.data.values;

    const waktuStr  = info.waktu_mulai ? ' · ' + fmtWaktuGrafik(info.waktu_mulai) : '';
    const lokasiStr = info.lokasi ? ' · ' + info.lokasi : '';
    if (sub1) sub1.textContent = fmtTanggalGrafik(info.tanggal) + waktuStr + lokasiStr;
    if (sub2) sub2.textContent = info.nama_kategori + ' — ' + fmtTanggalGrafik(info.tanggal);


    if (total) total.textContent = info.total_hadir;
    if (badge) badge.style.display = '';

    const ctxBar  = document.getElementById('chartPersekutuan');
    const emptyBar = document.getElementById('chartPersekutuanEmpty');
    const hasData  = values.some(function(v) { return v > 0; });

    if (App.charts.persekutuan) { App.charts.persekutuan.destroy(); App.charts.persekutuan = null; }

    if (!hasData) {
      if (ctxBar)  ctxBar.style.display  = 'none';
      if (emptyBar) { emptyBar.style.display = 'flex'; emptyBar.querySelector('span').textContent = 'Belum ada kehadiran pada sesi ini'; }
    } else {
      if (emptyBar) emptyBar.style.display = 'none';
      if (ctxBar)  ctxBar.style.display   = 'block';
      App.charts.persekutuan = new Chart(ctxBar, {
        type: 'bar',
        data: {
          labels: labels,
          datasets: [{
            label: 'Jumlah Hadir',
            data: values,
            backgroundColor: CHART_COLORS.slice(0, labels.length),
            borderRadius: 8,
            borderSkipped: false,
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: { display: false },
            tooltip: { callbacks: { label: function(c) { return ' ' + c.parsed.y + ' orang'; } } }
          },
          scales: {
            y: { beginAtZero: true, ticks: { stepSize: 1, font: { family: 'Nunito', weight: '700' } }, grid: { color: 'rgba(21,101,192,0.08)' } },
            x: { grid: { display: false }, ticks: { font: { family: 'Nunito', weight: '700' } } }
          }
        }
      });
    }

    const ctxDona   = document.getElementById('chartMingguan');
    const emptyDona = document.getElementById('chartMingguanEmpty');

    if (App.charts.mingguan) { App.charts.mingguan.destroy(); App.charts.mingguan = null; }

    if (!hasData) {
      if (ctxDona)   ctxDona.style.display   = 'none';
      if (emptyDona) { emptyDona.style.display = 'flex'; emptyDona.querySelector('span').textContent = 'Belum ada kehadiran pada sesi ini'; }
    } else {
      if (emptyDona) emptyDona.style.display = 'none';
      if (ctxDona)   ctxDona.style.display   = 'block';
      App.charts.mingguan = new Chart(ctxDona, {
        type: 'doughnut',
        data: {
          labels: labels,
          datasets: [{
            data: values,
            backgroundColor: CHART_COLORS.slice(0, labels.length),
            hoverOffset: 8, borderWidth: 3, borderColor: '#fff'
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: { position: 'bottom', labels: { font: { family: 'Nunito', weight: '700' }, padding: 12, usePointStyle: true } },
            tooltip: { callbacks: { label: function(c) { return ' ' + c.label + ': ' + c.parsed + ' orang'; } } }
          },
          cutout: '65%'
        }
      });
    }

  
    if (legend) {
      legend.innerHTML = labels.map(function(l, i) {
        return '<div class="legend-item"><div class="legend-dot" style="background:' + (CHART_COLORS[i]||'#ccc') + ';"></div>' + escHtml(l) + ' <span style="font-weight:800;margin-left:4px;">(' + values[i] + ')</span></div>';
      }).join('');
    }
  });
}

function renderGrafikEmpty() {
  ['chartPersekutuan', 'chartMingguan'].forEach(function(id) {
    const c = document.getElementById(id);
    if (c) c.style.display = 'none';
  });
  const e1 = document.getElementById('chartPersekutuanEmpty');
  const e2 = document.getElementById('chartMingguanEmpty');
  if (e1) { e1.style.display = 'flex'; const s = e1.querySelector('span'); if (s) s.textContent = 'Pilih sesi ibadah di atas untuk melihat grafik'; }
  if (e2) { e2.style.display = 'flex'; const s = e2.querySelector('span'); if (s) s.textContent = 'Belum ada data'; }
  const b = document.getElementById('chartTotalBadge');
  if (b) b.style.display = 'none';
  const lg = document.getElementById('chartLegend');
  if (lg) lg.innerHTML = '';
  if (App.charts.persekutuan) { App.charts.persekutuan.destroy(); App.charts.persekutuan = null; }
  if (App.charts.mingguan)    { App.charts.mingguan.destroy();    App.charts.mingguan    = null; }
}

function loadAbsensiTerkini() {
  apiCall('api/absensi.php', { action: 'terkini', limit: 8 }, function(res) {
    const el = document.getElementById('absensiTerkini');
    if (!el) return;

    if (!res.success || !res.data.length) {
      el.innerHTML = '<tr><td colspan="4" style="text-align:center;padding:30px;color:#718096;">Belum ada absensi hari ini</td></tr>';
      return;
    }

    el.innerHTML = res.data.map(row => `
      <tr>
        <td><strong>${escHtml(row.nama)}</strong></td>
        <td><span class="badge badge-${row.persekutuan.toLowerCase().replace(' ','-')}">${escHtml(row.persekutuan)}</span></td>
        <td>${row.waktu_absen}</td>
        <td><span class="badge badge-${row.metode}">${row.metode === 'rfid' ? '📡 RFID' : '✏️ Manual'}</span></td>
      </tr>
    `).join('');
  });
}

function loadAbsensiPage() {
  loadSesiOptions();
  loadAbsensiTable();
  setupRFIDListener();

  // Pasang event onchange langsung di sini, bukan di dalam async callback
  const sel = document.getElementById('sesiSelect');
  if (sel) {
    sel.onchange = function() {
      App.currentSesi = this.value ? parseInt(this.value) : null;
      loadAbsensiTable(App.currentSesi);
    };
  }
}

function loadSesiOptions() {
  apiCall('api/sesi.php', { action: 'aktif' }, function(res) {
    const sel = document.getElementById('sesiSelect');
    if (!sel) return;

    if (res.success && res.data.length) {
      sel.innerHTML = '<option value="">-- Pilih Sesi Ibadah --</option>' +
        res.data.map(s => `<option value="${s.id}">${escHtml(s.nama_kategori)} - ${s.tanggal}</option>`).join('');
    } else {
      sel.innerHTML = '<option value="">Tidak ada sesi aktif</option>';
    }
  });
}

function loadAbsensiTable(sesiId, search) {
  const params = { action: 'list', search: search || '' };
  if (sesiId) params.id_sesi = sesiId;

  apiCall('api/absensi.php', params, function(res) {
    const tbody = document.getElementById('absensiTableBody');
    if (!tbody) return;

    if (!res.success || !res.data.length) {
      tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:30px;color:#718096;">Belum ada data absensi</td></tr>';
      return;
    }

    tbody.innerHTML = res.data.map((row, i) => `
      <tr>
        <td>${i+1}</td>
        <td><strong>${escHtml(row.nama)}</strong></td>
        <td><span class="badge badge-${kebab(row.persekutuan)}">${escHtml(row.persekutuan)}</span></td>
        <td>${escHtml(row.kategori_ibadah || '-')}</td>
        <td>${row.waktu_absen}</td>
        <td>
          <span class="badge badge-${row.metode}">${row.metode === 'rfid' ? '📡 RFID' : '✏️ Manual'}</span>
          <button class="btn btn-danger btn-sm btn-icon" onclick="hapusAbsensi(${row.id})" title="Hapus">
            <i class="fas fa-trash"></i>
          </button>
        </td>
      </tr>
    `).join('');
  });
}

function submitManualAbsen() {
  const sesiId = document.getElementById('sesiSelect')?.value;
  if (!sesiId) { showToast('Pilih sesi ibadah terlebih dahulu', 'warning'); return; }

  App.currentSesi = sesiId;

  switchAbsenTab('terdaftar');
  resetModalAbsenManual();

  const modal = document.getElementById('modalAbsenManual');
  if (modal) modal.style.display = 'flex';
}

function switchAbsenTab(tab) {
  const panelTerdaftar = document.getElementById('panelTerdaftar');
  const panelBaru      = document.getElementById('panelBaru');
  const tabTerdaftar   = document.getElementById('tabTerdaftar');
  const tabBaru        = document.getElementById('tabBaru');
  if (!panelTerdaftar) return;

  const isT = (tab === 'terdaftar');
  panelTerdaftar.style.display = isT ? 'block' : 'none';
  panelBaru.style.display      = isT ? 'none'  : 'block';

  if (tabTerdaftar) {
    tabTerdaftar.style.color       = isT ? 'var(--primary)' : 'var(--gray-500)';
    tabTerdaftar.style.borderBottom= isT ? '3px solid var(--primary)' : '3px solid transparent';
  }
  if (tabBaru) {
    tabBaru.style.color       = isT ? 'var(--gray-500)' : 'var(--primary)';
    tabBaru.style.borderBottom= isT ? '3px solid transparent' : '3px solid var(--primary)';
  }

  App.absenTab = tab;
}

function resetModalAbsenManual() {
  App.absenAnggotaTerpilih = null;
  const cari = document.getElementById('manualCariAnggota');
  if (cari) cari.value = '';
  const hasil = document.getElementById('hasilCariAnggota');
  if (hasil) { hasil.innerHTML = ''; hasil.style.display = 'none'; }
  const terpilih = document.getElementById('anggotaTerpilih');
  if (terpilih) terpilih.style.display = 'none';
  const manualNama = document.getElementById('manualNama');
  if (manualNama) manualNama.value = '';
  const manualPers = document.getElementById('manualPersekutuan');
  if (manualPers) manualPers.value = '';
}

let _cariTimeout = null;
function cariAnggotaManual(keyword) {
  clearTimeout(_cariTimeout);
  const hasilEl = document.getElementById('hasilCariAnggota');
  const terpilihEl = document.getElementById('anggotaTerpilih');

  // Reset pilihan jika user ketik ulang
  if (App.absenAnggotaTerpilih) {
    App.absenAnggotaTerpilih = null;
    if (terpilihEl) terpilihEl.style.display = 'none';
  }

  if (!keyword || keyword.trim().length < 2) {
    if (hasilEl) { hasilEl.innerHTML = ''; hasilEl.style.display = 'none'; }
    return;
  }

  if (hasilEl) hasilEl.innerHTML = '<div style="padding:12px;text-align:center;color:var(--gray-400);font-size:13px;"><i class="fas fa-circle-notch fa-spin"></i> Mencari...</div>';
  if (hasilEl) hasilEl.style.display = 'block';

  _cariTimeout = setTimeout(function() {
    apiCall('api/absensi.php', { action: 'cari_anggota', keyword: keyword.trim(), id_sesi: App.currentSesi || 0 }, function(res) {
      if (!hasilEl) return;
      if (!res.success || !res.data || res.data.length === 0) {
        hasilEl.innerHTML = '<div style="padding:14px;text-align:center;color:var(--gray-400);font-size:13px;"><i class="fas fa-user-slash" style="margin-right:6px;"></i>Anggota tidak ditemukan</div>';
        return;
      }
      hasilEl.innerHTML = res.data.map(function(a) {
        var rfid = a.rfid_uid
          ? '<code style="background:#EDF2F7;padding:1px 6px;border-radius:4px;font-size:11px;margin-left:6px;">' + escHtml(a.rfid_uid) + '</code>'
          : '';
        var pers = a.persekutuan
          ? '<span style="font-size:11px;color:var(--gray-500);">&middot; ' + escHtml(a.persekutuan) + '</span>'
          : '';
        var disabledStyle = a.sudah_absen ? 'opacity:0.5;pointer-events:none;' : '';
        var labelSudah = a.sudah_absen
          ? '<span style="font-size:10px;background:#FFF3CD;color:#856404;padding:1px 6px;border-radius:4px;margin-left:6px;">&#10003; Sudah absen</span>'
          : '';
        var dataAttr = 'data-id="' + a.id + '"'
          + ' data-nama="' + escHtml(a.nama) + '"'
          + ' data-persekutuan="' + escHtml(a.persekutuan || '') + '"'
          + ' data-rfid="' + escHtml(a.rfid_uid || '') + '"'
          + ' data-telp="' + escHtml(a.no_telepon || '') + '"'
          + ' data-idpers="' + (a.id_persekutuan || '') + '"';
        return '<div class="hasil-anggota-item" ' + dataAttr
          + ' style="padding:10px 14px;cursor:pointer;border-bottom:1px solid var(--light-blue);'
          + 'display:flex;align-items:center;justify-content:space-between;transition:background 0.15s;'
          + disabledStyle + '"'
          + ' onclick="pilihAnggotaDariItem(this)">'
          + '<div><strong style="font-size:14px;">' + escHtml(a.nama) + '</strong>' + rfid + labelSudah
          + '<div style="margin-top:2px;">' + pers + '</div></div>'
          + '<i class="fas fa-chevron-right" style="color:var(--gray-400);font-size:12px;"></i></div>';
      }).join('');

      hasilEl.onclick = function(e) {
        var item = e.target.closest ? e.target.closest('.hasil-anggota-item') : null;
        if (!item || item.style.opacity === '0.5') return;
        var anggota = {
          id:             item.getAttribute('data-id'),
          nama:           item.getAttribute('data-nama'),
          persekutuan:    item.getAttribute('data-persekutuan'),
          rfid_uid:       item.getAttribute('data-rfid'),
          no_telepon:     item.getAttribute('data-telp'),
          id_persekutuan: item.getAttribute('data-idpers'),
        };
        if (anggota.id) pilihAnggota(anggota);
      };
    });
  }, 300);
}

function pilihAnggotaDariItem(el) {
  var item = el.closest ? el.closest('.hasil-anggota-item') : el;
  if (!item) return;
  
  if (item.style.opacity === '0.5') return;
  var anggota = {
    id:             item.getAttribute('data-id'),
    nama:           item.getAttribute('data-nama'),
    persekutuan:    item.getAttribute('data-persekutuan'),
    rfid_uid:       item.getAttribute('data-rfid'),
    no_telepon:     item.getAttribute('data-telp'),
    id_persekutuan: item.getAttribute('data-idpers'),
  };
  if (!anggota.id) return;
  pilihAnggota(anggota);
}

function pilihAnggota(anggota) {
  App.absenAnggotaTerpilih = anggota;

  const hasilEl = document.getElementById('hasilCariAnggota');
  if (hasilEl) hasilEl.style.display = 'none';

  const terpilihEl = document.getElementById('anggotaTerpilih');
  const namaEl     = document.getElementById('terpilihNama');
  const infoEl     = document.getElementById('terpilihInfo');
  if (terpilihEl) terpilihEl.style.display = 'block';
  if (namaEl) namaEl.textContent = anggota.nama;

  const parts = [];
  if (anggota.persekutuan) parts.push(anggota.persekutuan);
  if (anggota.rfid_uid)    parts.push('UID: ' + anggota.rfid_uid);
  if (anggota.no_telepon)  parts.push('📱 ' + anggota.no_telepon);
  if (infoEl) infoEl.textContent = parts.join(' · ') || 'Tidak ada info tambahan';

  const cariEl = document.getElementById('manualCariAnggota');
  if (cariEl) cariEl.value = anggota.nama;
}

function batalPilihAnggota() {
  App.absenAnggotaTerpilih = null;
  const terpilihEl = document.getElementById('anggotaTerpilih');
  if (terpilihEl) terpilihEl.style.display = 'none';
  const cariEl = document.getElementById('manualCariAnggota');
  if (cariEl) { cariEl.value = ''; cariEl.focus(); }
}

function saveAbsenManual() {
  const tab = App.absenTab || 'terdaftar';

  if (tab === 'terdaftar') {
    // Mode: anggota terdaftar
    if (!App.absenAnggotaTerpilih) {
      showToast('Pilih anggota terlebih dahulu dari hasil pencarian', 'warning');
      return;
    }
    const anggota = App.absenAnggotaTerpilih;
    apiCall('api/absensi.php', {
      action: 'manual_terdaftar',
      id_anggota: anggota.id,
      id_sesi: App.currentSesi
    }, function(res) {
      if (res.success) {
        closeModal('modalAbsenManual');
        showToast('✅ Absensi ' + anggota.nama + ' berhasil dicatat', 'success');
        loadAbsensiTable(App.currentSesi);
        loadAbsensiTerkini();
      } else {
        showToast(res.message, 'error');
      }
    });

  } else {
    
    const nama = document.getElementById('manualNama')?.value.trim();
    const idPersekutuan = document.getElementById('manualPersekutuan')?.value;
    if (!nama) { showToast('Nama harus diisi', 'warning'); return; }

    apiCall('api/absensi.php', {
      action: 'manual',
      nama, id_persekutuan: idPersekutuan, id_sesi: App.currentSesi
    }, function(res) {
      if (res.success) {
        closeModal('modalAbsenManual');
        showToast('Absensi manual berhasil disimpan', 'success');
        loadAbsensiTable(App.currentSesi);
        loadAbsensiTerkini();
        document.getElementById('manualNama').value = '';
      } else {
        showToast(res.message, 'error');
      }
    });
  }
}

function hapusAbsensi(id) {
  if (!confirm('Hapus data absensi ini?')) return;
  apiCall('api/absensi.php', { action: 'hapus', id }, function(res) {
    if (res.success) {
      showToast('Data absensi dihapus', 'success');
      loadAbsensiTable(App.currentSesi);
    } else {
      showToast(res.message, 'error');
    }
  });
}

function loadAnggota(search) {
  // Reset seleksi saat reload
  anggotaTerpilih = new Set();
  updateSeleksiBar();

  apiCall('api/anggota.php', { action: 'list', search: search || '' }, function(res) {
    const tbody = document.getElementById('anggotaTableBody');
    if (!tbody) return;

    if (!res.success || !res.data.length) {
      tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:30px;">Belum ada data anggota</td></tr>';
      const ca = document.getElementById('checkAllAnggota');
      if (ca) ca.checked = false;
      return;
    }

    tbody.innerHTML = res.data.map((row, i) => `
      <tr id="anggota-row-${row.id}">
        <td style="text-align:center;">
          <input type="checkbox" class="anggota-check" value="${row.id}"
            onchange="togglePilihAnggota(this)"
            style="width:16px;height:16px;cursor:pointer;accent-color:#E53E3E;">
        </td>
        <td>${i+1}</td>
        <td>
          <strong>${escHtml(row.nama)}</strong><br>
          <small style="color:#718096;">📱 ${escHtml(row.no_telepon || '-')}</small>
        </td>
        <td class="hide-mobile"><code style="background:#EDF2F7;padding:2px 6px;border-radius:4px;font-size:12px;">${escHtml(row.rfid_uid || 'Belum diset')}</code></td>
        <td><span class="badge badge-${kebab(row.persekutuan)}">${escHtml(row.persekutuan || '-')}</span></td>
        <td class="hide-mobile"><span class="badge badge-${row.aktif=='1'?'aktif':'nonaktif'}">${row.aktif=='1'?'Aktif':'Non-Aktif'}</span></td>
        <td>
          <button class="btn btn-warning btn-sm btn-icon" onclick='editAnggota(${JSON.stringify(row)})' title="Edit"><i class="fas fa-edit"></i></button>
          <button class="btn btn-danger btn-sm btn-icon" onclick="hapusAnggota(${row.id})" title="Hapus"><i class="fas fa-trash"></i></button>
        </td>
      </tr>
    `).join('');

    const ca = document.getElementById('checkAllAnggota');
    if (ca) ca.checked = false;
  });
}

function showModalAnggota(data) {
  document.getElementById('anggotaId').value = data?.id || '';
  document.getElementById('anggotaNama').value = data?.nama || '';
  document.getElementById('anggotaRFID').value = data?.rfid_uid || '';
  document.getElementById('anggotaTelp').value = data?.no_telepon || '';
  document.getElementById('anggotaAlamat').value = data?.alamat || '';
  document.getElementById('anggotaPersekutuan').value = data?.id_persekutuan || '';
  document.getElementById('anggotaAktif').value = data?.aktif !== undefined ? data.aktif : '1';
  document.getElementById('modalAnggotaTitle').textContent = data?.id ? 'Edit Anggota' : 'Tambah Anggota';

  const rfidField = document.getElementById('anggotaRFID');
  if (rfidField && !rfidField._enterBlocked) {
    rfidField._enterBlocked = true;
    rfidField.addEventListener('keydown', function(e) {
      if (e.key === 'Enter') e.preventDefault();
    });
  }

  if (rfidField) {
    rfidField.placeholder = 'Tap kartu ke reader untuk isi otomatis...';
  }

  document.getElementById('modalAnggota').style.display = 'flex';
  showToast('📡 Tap kartu RFID ke reader untuk mengisi UID otomatis', 'info');
}

function editAnggota(data) { showModalAnggota(data); }

function saveAnggota() {
  const id = document.getElementById('anggotaId').value;
  const params = {
    action: id ? 'update' : 'create',
    id,
    nama: document.getElementById('anggotaNama').value.trim(),
    rfid_uid: document.getElementById('anggotaRFID').value.trim(),
    no_telepon: document.getElementById('anggotaTelp').value.trim(),
    alamat: document.getElementById('anggotaAlamat').value.trim(),
    id_persekutuan: document.getElementById('anggotaPersekutuan').value,
    aktif: document.getElementById('anggotaAktif').value,
  };

  if (!params.nama) { showToast('Nama harus diisi', 'warning'); return; }

  apiCall('api/anggota.php', params, function(res) {
    if (res.success) {
      closeModal('modalAnggota');
      showToast(id ? 'Data anggota diperbarui' : 'Anggota baru ditambahkan', 'success');
      loadAnggota();
    } else {
      showToast(res.message, 'error');
    }
  });
}

let anggotaTerpilih = new Set();

function togglePilihAnggota(cb) {
  const id = parseInt(cb.value);
  if (cb.checked) {
    anggotaTerpilih.add(id);
    document.getElementById('anggota-row-' + id)?.classList.add('row-selected');
  } else {
    anggotaTerpilih.delete(id);
    document.getElementById('anggota-row-' + id)?.classList.remove('row-selected');
  }
  updateSeleksiBar();
 
  const semua = document.querySelectorAll('.anggota-check');
  const ca = document.getElementById('checkAllAnggota');
  if (ca) ca.checked = semua.length > 0 && [...semua].every(c => c.checked);
}

function toggleSemuaAnggota(masterCb) {
  const cbs = document.querySelectorAll('.anggota-check');
  cbs.forEach(cb => {
    cb.checked = masterCb.checked;
    const id = parseInt(cb.value);
    if (masterCb.checked) {
      anggotaTerpilih.add(id);
      document.getElementById('anggota-row-' + id)?.classList.add('row-selected');
    } else {
      anggotaTerpilih.delete(id);
      document.getElementById('anggota-row-' + id)?.classList.remove('row-selected');
    }
  });
  updateSeleksiBar();
}

function batalPilihAnggota() {
  anggotaTerpilih.clear();
  document.querySelectorAll('.anggota-check').forEach(cb => cb.checked = false);
  const ca = document.getElementById('checkAllAnggota');
  if (ca) ca.checked = false;
  document.querySelectorAll('[id^="anggota-row-"]').forEach(tr => tr.classList.remove('row-selected'));
  updateSeleksiBar();
}

function updateSeleksiBar() {
  const bar = document.getElementById('anggotaSeleksiBar');
  const info = document.getElementById('anggotaSeleksiInfo');
  if (!bar) return;
  const jml = anggotaTerpilih.size;
  if (jml > 0) {
    bar.style.display = 'flex';
    if (info) info.innerHTML = '<i class="fas fa-check-square" style="margin-right:6px;color:#F59E0B;"></i>' + jml + ' anggota dipilih';
  } else {
    bar.style.display = 'none';
  }
}

function hapusAnggotaTerpilih() {
  if (anggotaTerpilih.size === 0) return;
  const info = document.getElementById('modalHapusTerpilihInfo');
  if (info) info.textContent = 'Hapus ' + anggotaTerpilih.size + ' anggota yang dipilih?';
  document.getElementById('modalHapusTerpilih').style.display = 'flex';
}

function eksekusiHapusTerpilih() {
  const ids = [...anggotaTerpilih];
  const btn = document.getElementById('btnEksekusiHapusTerpilih');
  if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i> Menghapus...'; }

  let selesai = 0;
  let gagal = 0;

  function hapusSatu(index) {
    if (index >= ids.length) {
      closeModal('modalHapusTerpilih');
      if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fas fa-trash-alt"></i> Ya, Hapus'; }
      showToast('✅ ' + selesai + ' anggota berhasil dihapus' + (gagal ? ', ' + gagal + ' gagal' : ''), gagal ? 'warning' : 'success');
      anggotaTerpilih.clear();
      loadAnggota();
      return;
    }
    apiCall('api/anggota.php', { action: 'hapus', id: ids[index] }, function(res) {
      if (res.success) selesai++; else gagal++;
      hapusSatu(index + 1);
    });
  }
  hapusSatu(0);
}

function hapusAnggota(id) {
  if (!confirm('Hapus anggota ini? Data absensi tetap tersimpan.')) return;
  apiCall('api/anggota.php', { action: 'hapus', id }, function(res) {
    if (res.success) { showToast('Anggota dihapus', 'success'); loadAnggota(); }
    else showToast(res.message, 'error');
  });
}

function loadSesi(search) {
  // Reset seleksi saat reload
  sesiTerpilih = new Set();
  updateSeleksiBaSesi();

  apiCall('api/sesi.php', { action: 'list', search: search || '' }, function(res) {
    const tbody = document.getElementById('sesiTableBody');
    if (!tbody) return;

    if (!res.success || !res.data.length) {
      tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;padding:30px;">Belum ada sesi ibadah</td></tr>';
      const ca = document.getElementById('checkAllSesi');
      if (ca) ca.checked = false;
      return;
    }

    tbody.innerHTML = res.data.map((row, i) => `
      <tr id="sesi-row-${row.id}">
        <td style="text-align:center;">
          <input type="checkbox" class="sesi-check" value="${row.id}"
            onchange="togglePilihSesi(this)"
            style="width:16px;height:16px;cursor:pointer;accent-color:#E53E3E;">
        </td>
        <td>${i+1}</td>
        <td><strong>${escHtml(row.nama_kategori)}</strong></td>
        <td class="hide-mobile">${row.tanggal}</td>
        <td class="hide-mobile">${row.waktu_mulai} - ${row.waktu_selesai || '...'}</td>
        <td>
          <span class="badge badge-${row.status === 'aktif' ? 'aktif' : 'nonaktif'}">
            ${row.status === 'aktif' ? '🟢 Aktif' : '✅ Selesai'}
          </span>
        </td>
        <td style="text-align:left;white-space:nowrap;">
          <button class="btn btn-warning btn-sm btn-icon" onclick='editSesi(${JSON.stringify(row)})' title="Edit"><i class="fas fa-edit"></i></button>
          <button class="btn btn-danger btn-sm btn-icon" onclick="hapusSesi(${row.id})" title="Hapus"><i class="fas fa-trash"></i></button>
        </td>
      </tr>
    `).join('');

    const ca = document.getElementById('checkAllSesi');
    if (ca) ca.checked = false;
  });
}

function showModalSesi(data) {
  loadKategoriOptions('sesiKategori', data?.id_kategori);
  document.getElementById('sesiId').value = data?.id || '';
  // Selalu set tanggal: gunakan data.tanggal jika edit, hari ini jika tambah baru
  document.getElementById('sesiTanggal').value = data?.tanggal || getTodayDate();
  document.getElementById('sesiWaktuMulai').value = data?.waktu_mulai || '';
  document.getElementById('sesiWaktuSelesai').value = data?.waktu_selesai || '';
  document.getElementById('sesiLokasi').value = data?.lokasi || '';
  document.getElementById('sesiStatus').value = data?.status || 'aktif';
  document.getElementById('modalSesiTitle').textContent = data?.id ? 'Edit Sesi' : 'Tambah Sesi Ibadah';
  document.getElementById('modalSesi').style.display = 'flex';
}

function editSesi(data) { showModalSesi(data); }

function saveSesi() {
  const id = document.getElementById('sesiId').value;
  const params = {
    action: id ? 'update' : 'create',
    id,
    id_kategori: document.getElementById('sesiKategori').value,
    tanggal: document.getElementById('sesiTanggal').value,
    waktu_mulai: document.getElementById('sesiWaktuMulai').value,
    waktu_selesai: document.getElementById('sesiWaktuSelesai').value,
    lokasi: document.getElementById('sesiLokasi').value,
    status: document.getElementById('sesiStatus').value,
  };

  if (!params.id_kategori) { showToast('Pilih kategori ibadah', 'warning'); return; }
  if (!params.tanggal) { showToast('Tanggal harus diisi', 'warning'); return; }

  apiCall('api/sesi.php', params, function(res) {
    if (res.success) {
      closeModal('modalSesi');
      showToast(id ? 'Sesi diperbarui' : 'Sesi ibadah baru ditambahkan', 'success');
      loadSesi();
    } else {
      showToast(res.message, 'error');
    }
  });
}

let sesiTerpilih = new Set();

function togglePilihSesi(cb) {
  const id = parseInt(cb.value);
  if (cb.checked) {
    sesiTerpilih.add(id);
    document.getElementById('sesi-row-' + id)?.classList.add('row-selected');
  } else {
    sesiTerpilih.delete(id);
    document.getElementById('sesi-row-' + id)?.classList.remove('row-selected');
  }
  updateSeleksiBaSesi();
  const semua = document.querySelectorAll('.sesi-check');
  const ca = document.getElementById('checkAllSesi');
  if (ca) ca.checked = semua.length > 0 && [...semua].every(c => c.checked);
}

function toggleSemuaSesi(masterCb) {
  const cbs = document.querySelectorAll('.sesi-check');
  cbs.forEach(cb => {
    cb.checked = masterCb.checked;
    const id = parseInt(cb.value);
    if (masterCb.checked) {
      sesiTerpilih.add(id);
      document.getElementById('sesi-row-' + id)?.classList.add('row-selected');
    } else {
      sesiTerpilih.delete(id);
      document.getElementById('sesi-row-' + id)?.classList.remove('row-selected');
    }
  });
  updateSeleksiBaSesi();
}

function batalPilihSesi() {
  sesiTerpilih.clear();
  document.querySelectorAll('.sesi-check').forEach(cb => cb.checked = false);
  const ca = document.getElementById('checkAllSesi');
  if (ca) ca.checked = false;
  document.querySelectorAll('[id^="sesi-row-"]').forEach(tr => tr.classList.remove('row-selected'));
  updateSeleksiBaSesi();
}

function updateSeleksiBaSesi() {
  const bar = document.getElementById('sesiSeleksiBar');
  const info = document.getElementById('sesiSeleksiInfo');
  if (!bar) return;
  const jml = sesiTerpilih.size;
  if (jml > 0) {
    bar.style.display = 'flex';
    if (info) info.innerHTML = '<i class="fas fa-check-square" style="margin-right:6px;color:#F59E0B;"></i>' + jml + ' sesi dipilih';
  } else {
    bar.style.display = 'none';
  }
}

function hapusSesiTerpilih() {
  if (sesiTerpilih.size === 0) return;
  const info = document.getElementById('modalHapusSesiInfo');
  if (info) info.textContent = 'Hapus ' + sesiTerpilih.size + ' sesi yang dipilih?';
  document.getElementById('modalHapusSesiTerpilih').style.display = 'flex';
}

function eksekusiHapusSesi() {
  const ids = [...sesiTerpilih];
  const btn = document.getElementById('btnEksekusiHapusSesi');
  if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i> Menghapus...'; }

  let selesai = 0, gagal = 0;

  function hapusSatu(index) {
    if (index >= ids.length) {
      closeModal('modalHapusSesiTerpilih');
      if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fas fa-trash-alt"></i> Ya, Hapus'; }
      showToast('✅ ' + selesai + ' sesi berhasil dihapus' + (gagal ? ', ' + gagal + ' gagal' : ''), gagal ? 'warning' : 'success');
      sesiTerpilih.clear();
      loadSesi();
      return;
    }
    apiCall('api/sesi.php', { action: 'hapus', id: ids[index] }, function(res) {
      if (res.success) selesai++; else gagal++;
      hapusSatu(index + 1);
    });
  }
  hapusSatu(0);
}

function hapusSesi(id) {
  if (!confirm('Hapus sesi ibadah ini? Data absensi terkait juga akan terhapus.')) return;
  apiCall('api/sesi.php', { action: 'hapus', id }, function(res) {
    if (res.success) { showToast('Sesi dihapus', 'success'); loadSesi(); }
    else showToast(res.message, 'error');
  });
}

function loadKategori() {
  apiCall('api/kategori.php', { action: 'list' }, function(res) {
    const tbody = document.getElementById('kategoriTableBody');
    if (!tbody) return;
    if (!res.success || !res.data.length) {
      tbody.innerHTML = '<tr><td colspan="3" style="text-align:center;padding:30px;">Belum ada kategori</td></tr>';
      return;
    }
    tbody.innerHTML = res.data.map((row, i) => `
      <tr>
        <td>${i+1}</td>
        <td><strong>${escHtml(row.nama)}</strong><br><small style="color:#718096;">${escHtml(row.deskripsi||'')}</small></td>
        <td style="text-align:left;white-space:nowrap;">
          <button class="btn btn-warning btn-sm btn-icon" onclick='editKategori(${JSON.stringify(row)})' title="Edit"><i class="fas fa-edit"></i></button>
          <button class="btn btn-danger btn-sm btn-icon" onclick="hapusKategori(${row.id})" title="Hapus"><i class="fas fa-trash"></i></button>
        </td>
      </tr>
    `).join('');
  });
}

function loadKategoriOptions(selectId, selectedVal) {
  apiCall('api/kategori.php', { action: 'list' }, function(res) {
    const sel = document.getElementById(selectId);
    if (!sel || !res.success) return;
    sel.innerHTML = '<option value="">-- Pilih Kategori --</option>' +
      res.data.map(k => `<option value="${k.id}" ${k.id==selectedVal?'selected':''}>${escHtml(k.nama)}</option>`).join('');
  });
}

function showModalKategori(data) {
  document.getElementById('kategoriId').value = data?.id || '';
  document.getElementById('kategoriNama').value = data?.nama || '';
  document.getElementById('kategoriDeskripsi').value = data?.deskripsi || '';
  document.getElementById('modalKategoriTitle').textContent = data?.id ? 'Edit Kategori' : 'Tambah Kategori';
  document.getElementById('modalKategori').style.display = 'flex';
}

function editKategori(data) { showModalKategori(data); }

function saveKategori() {
  const id = document.getElementById('kategoriId').value;
  const params = {
    action: id ? 'update' : 'create',
    id,
    nama: document.getElementById('kategoriNama').value.trim(),
    deskripsi: document.getElementById('kategoriDeskripsi').value.trim(),
  };

  if (!params.nama) { showToast('Nama kategori harus diisi', 'warning'); return; }

  apiCall('api/kategori.php', params, function(res) {
    if (res.success) {
      closeModal('modalKategori');
      showToast(id ? 'Kategori diperbarui' : 'Kategori ditambahkan', 'success');
      loadKategori();
    } else {
      showToast(res.message, 'error');
    }
  });
}

function hapusKategori(id) {
  if (!confirm('Hapus kategori ini?')) return;
  apiCall('api/kategori.php', { action: 'hapus', id }, function(res) {
    if (res.success) { showToast('Kategori dihapus', 'success'); loadKategori(); }
    else showToast(res.message, 'error');
  });
}

function loadLaporan() {
  loadKategoriOptions('laporanKategori');
}

function generateLaporan() {
  const tipe        = document.getElementById('laporanTipe')?.value || 'harian';
  const tanggal     = document.getElementById('laporanTanggal')?.value || getTodayDate();
  const bulan       = document.getElementById('laporanBulan')?.value || '';
  const kategori    = document.getElementById('laporanKategori')?.value || '';
  const persekutuan = document.getElementById('laporanPersekutuan')?.value || '';

  apiCall('api/laporan.php', { action: 'list', tipe, tanggal, bulan, id_kategori: kategori, id_persekutuan: persekutuan }, function(res) {
    const tbody = document.getElementById('laporanTableBody');
    const statsEl = document.getElementById('laporanStats');

    if (!res.success || !res.data.length) {
      if (tbody) tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:30px;">Tidak ada data</td></tr>';
      return;
    }

    if (statsEl) {
      statsEl.innerHTML = `
        <span>Total: <strong>${res.total}</strong> orang hadir</span> |
        ${res.per_persekutuan.map(p => `${p.nama}: <strong>${p.jumlah}</strong>`).join(' | ')}
      `;
    }

    if (tbody) {
      tbody.innerHTML = res.data.map((row, i) => `
        <tr>
          <td>${i+1}</td>
          <td><strong>${escHtml(row.nama)}</strong></td>
          <td><span class="badge badge-${kebab(row.persekutuan)}">${escHtml(row.persekutuan)}</span></td>
          <td class="hide-mobile">${escHtml(row.kategori_ibadah || '-')}</td>
          <td class="hide-mobile">${row.tanggal}</td>
          <td>${row.waktu_absen}</td>
        </tr>
      `).join('');
    }
  });
}

function exportPDF() {
  const tipe      = document.getElementById('laporanTipe')?.value || 'harian';
  const tanggal   = document.getElementById('laporanTanggal')?.value || getTodayDate();
  const bulan     = document.getElementById('laporanBulan')?.value || '';
  const kategori  = document.getElementById('laporanKategori')?.value || '';
  const persekutuan = document.getElementById('laporanPersekutuan')?.value || '';
  window.open(`api/export_pdf.php?tipe=${tipe}&tanggal=${tanggal}&bulan=${bulan}&id_kategori=${kategori}&id_persekutuan=${persekutuan}`, '_blank');
}

function exportPDFPerPersekutuan(idPersekutuan) {
  const bulan = document.getElementById('exportCepatBulan')?.value || getCurrentMonth();
  window.open(`api/export_pdf.php?tipe=persekutuan&bulan=${bulan}&id_persekutuan=${idPersekutuan}`, '_blank');
}

function exportPDFDetailPersekutuan() {
  const idPersekutuan = App.currentPersekutuan || 0;
  const bulan = document.getElementById('detailBulanFilter')?.value || getCurrentMonth();
  window.open(`api/export_pdf.php?tipe=persekutuan&bulan=${bulan}&id_persekutuan=${idPersekutuan}`, '_blank');
}

function getCurrentMonth() {
  const now = new Date();
  return now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0');
}

const PERSEKUTUAN_CONFIG = [
  { id: 1, nama: 'Sekolah Minggu', warna: '#FF6B6B', icon: '👦', desc: 'Anak-anak' },
  { id: 2, nama: 'AOG',            warna: '#4ECDC4', icon: '✝️',  desc: 'Arrow of God' },
  { id: 3, nama: 'Forward',        warna: '#45B7D1', icon: '🙌',  desc: 'Persekutuan Pemuda' },
  { id: 4, nama: 'Keluarga',       warna: '#96CEB4', icon: '👨‍👩‍👧', desc: 'Persekutuan Keluarga' },
];

function loadPersekutuanPage() {
  const grid = document.getElementById('persekutuanGrid');
  if (!grid) return;
  const bulanEl = document.getElementById('persekutuanBulanFilter');
  if (bulanEl && !bulanEl.value) bulanEl.value = getCurrentMonth();

  const bulan = bulanEl?.value || getCurrentMonth();
  const bulanLabel = formatBulanLabel(bulan);

  grid.innerHTML = PERSEKUTUAN_CONFIG.map(p => `
    <div class="persekutuan-card" onclick="showPersekutuanDetail(${p.id})"
         style="border-top:5px solid ${p.warna};cursor:pointer;">
      <div class="persekutuan-card-icon" style="background:${p.warna}22;color:${p.warna};">
        <span style="font-size:36px;">${p.icon}</span>
      </div>
      <div class="persekutuan-card-body">
        <h3 style="color:${p.warna};margin:0 0 4px;">${p.nama}</h3>
        <p style="color:#718096;font-size:13px;margin:0 0 10px;">${p.desc}</p>
        <div id="persekutuanStat_${p.id}" style="display:flex;gap:8px;flex-wrap:wrap;">
          <span style="font-size:12px;color:#a0aec0;">Memuat...</span>
        </div>
      </div>
      <div style="color:${p.warna};font-size:18px;opacity:0.6;transition:all 0.2s;flex-shrink:0;">
        <i class="fas fa-chevron-right"></i>
      </div>
    </div>
  `).join('');

  PERSEKUTUAN_CONFIG.forEach(p => {
    apiCall('api/persekutuan.php', { action: 'stats', id_persekutuan: p.id, bulan: bulan }, function(res) {
      const el = document.getElementById('persekutuanStat_' + p.id);
      if (!el || !res.success) return;
      const d = res.data;
      el.innerHTML = `
        <span style="background:${p.warna}22;color:${p.warna};padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700;">
          👥 ${d.total_anggota} Anggota
        </span>
        <span style="background:#E3F2FD;color:#1565C0;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700;">
          📅 ${d.hadir_bulan_ini} Hadir ${bulanLabel}
        </span>
        <span style="background:#E8F5E9;color:#2E7D32;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700;">
          ✅ Hari Ini: ${d.hadir_hari_ini}
        </span>
      `;
    });
  });
}

function showPersekutuanDetail(idPersekutuan) {
  const pConfig = PERSEKUTUAN_CONFIG.find(p => p.id === idPersekutuan);
  if (!pConfig) return;

  App.currentPersekutuan = idPersekutuan;

  document.getElementById('detailPersekutuanIcon').textContent = pConfig.icon;
  document.getElementById('detailPersekutuanNama').textContent = pConfig.nama;
  document.getElementById('detailPersekutuanDesc').textContent = pConfig.desc;

  const bulanEl = document.getElementById('detailBulanFilter');
  if (bulanEl && !bulanEl.value) bulanEl.value = getCurrentMonth();
  const bulan = bulanEl?.value || getCurrentMonth();
  const bulanLabel = formatBulanLabel(bulan);

  const btnExport = document.getElementById('btnExportDetailPersekutuan');
  if (btnExport) btnExport.style.background = pConfig.warna;

  const searchEl = document.getElementById('detailAnggotaSearch');
  if (searchEl) searchEl.value = '';

  apiCall('api/persekutuan.php', { action: 'stats', id_persekutuan: idPersekutuan, bulan: bulan }, function(res) {
    const el = document.getElementById('detailPersekutuanStats');
    if (!el || !res.success) return;
    const d = res.data;
    el.innerHTML = `
      <div class="stat-card blue">
        <div class="stat-icon blue"><i class="fas fa-users"></i></div>
        <div class="stat-value">${d.total_anggota}</div>
        <div class="stat-label">Total Anggota</div>
      </div>
      <div class="stat-card green">
        <div class="stat-icon green"><i class="fas fa-user-check"></i></div>
        <div class="stat-value">${d.hadir_hari_ini}</div>
        <div class="stat-label">Hadir Hari Ini</div>
      </div>
      <div class="stat-card purple">
        <div class="stat-icon purple"><i class="fas fa-calendar-alt"></i></div>
        <div class="stat-value">${d.hadir_bulan_ini}</div>
        <div class="stat-label">Hadir ${bulanLabel}</div>
      </div>
      <div class="stat-card gold">
        <div class="stat-icon gold"><i class="fas fa-history"></i></div>
        <div class="stat-value">${d.total_hadir}</div>
        <div class="stat-label">Total Kehadiran</div>
      </div>
    `;
  });

 
  loadDetailAnggota(idPersekutuan, '', bulan);
  showPage('persekutuan-detail');
}

function reloadDetailPersekutuan() {
  if (!App.currentPersekutuan) return;
  const bulan = document.getElementById('detailBulanFilter')?.value || getCurrentMonth();
  const search = document.getElementById('detailAnggotaSearch')?.value || '';

  const bulanLabel = formatBulanLabel(bulan);
  apiCall('api/persekutuan.php', { action: 'stats', id_persekutuan: App.currentPersekutuan, bulan: bulan }, function(res) {
    const el = document.getElementById('detailPersekutuanStats');
    if (!el || !res.success) return;
    const d = res.data;
    el.innerHTML = `
      <div class="stat-card blue">
        <div class="stat-icon blue"><i class="fas fa-users"></i></div>
        <div class="stat-value">${d.total_anggota}</div>
        <div class="stat-label">Total Anggota</div>
      </div>
      <div class="stat-card green">
        <div class="stat-icon green"><i class="fas fa-user-check"></i></div>
        <div class="stat-value">${d.hadir_hari_ini}</div>
        <div class="stat-label">Hadir Hari Ini</div>
      </div>
      <div class="stat-card purple">
        <div class="stat-icon purple"><i class="fas fa-calendar-alt"></i></div>
        <div class="stat-value">${d.hadir_bulan_ini}</div>
        <div class="stat-label">Hadir ${bulanLabel}</div>
      </div>
      <div class="stat-card gold">
        <div class="stat-icon gold"><i class="fas fa-history"></i></div>
        <div class="stat-value">${d.total_hadir}</div>
        <div class="stat-label">Total Kehadiran</div>
      </div>
    `;
  });

 
  loadDetailAnggota(App.currentPersekutuan, search, bulan);
}

function loadDetailAnggota(idPersekutuan, search, bulan) {
  const tbody = document.getElementById('detailAnggotaBody');
  if (!tbody) return;
  bulan = bulan || document.getElementById('detailBulanFilter')?.value || getCurrentMonth();
  const bulanLabel = formatBulanLabel(bulan);

  const thHadir = document.getElementById('thHadirBulan');
  if (thHadir) thHadir.textContent = 'Hadir ' + bulanLabel;

  tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:20px;"><i class="fas fa-circle-notch fa-spin"></i> Memuat...</td></tr>';

  apiCall('api/persekutuan.php', { action: 'anggota', id_persekutuan: idPersekutuan, search: search || '', bulan: bulan }, function(res) {
    if (!res.success || !res.data.length) {
      tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:30px;color:#718096;">Belum ada anggota terdaftar</td></tr>';
      return;
    }
    tbody.innerHTML = res.data.map((row, i) => `
      <tr>
        <td>${i + 1}</td>
        <td><strong>${escHtml(row.nama)}</strong></td>
        <td class="hide-mobile">${escHtml(row.no_telepon || '-')}</td>
        <td class="hide-mobile">
          <code style="background:#EDF2F7;padding:2px 6px;border-radius:4px;font-size:12px;">
            ${escHtml(row.rfid_uid || 'Belum diset')}
          </code>
        </td>
        <td>
          <span class="badge badge-${row.aktif == '1' ? 'aktif' : 'nonaktif'}">
            ${row.aktif == '1' ? 'Aktif' : 'Non-Aktif'}
          </span>
        </td>
        <td style="text-align:center;">
          <strong style="font-size:18px;color:#1565C0;">${row.hadir_bulan_ini}</strong>
          <div style="font-size:10px;color:#a0aec0;">kali</div>
        </td>
      </tr>
    `).join('');
  });
}

function searchDetailAnggota() {
  const search = document.getElementById('detailAnggotaSearch')?.value || '';
  const bulan = document.getElementById('detailBulanFilter')?.value || getCurrentMonth();
  if (App.currentPersekutuan) loadDetailAnggota(App.currentPersekutuan, search, bulan);
}

function startAutoSesiSelesai() {

  checkAutoSesiSelesai();
  setInterval(checkAutoSesiSelesai, 60 * 1000);

  setInterval(function() {
    if (App.currentPage !== 'dashboard') return;
    const sel = document.getElementById('chartSesiFilter');
    if (!sel || !sel.value) return;

    const selectedOpt = sel.options[sel.selectedIndex];
    if (selectedOpt && selectedOpt.textContent.includes('🟢')) {
      loadGrafikBySesi(sel.value);
    }
  }, 30 * 1000);
}

function checkAutoSesiSelesai() {
  apiCall('api/sesi.php', { action: 'auto_selesai' }, function(res) {
    if (!res.success) return;

    if (res.jumlah_diupdate > 0 && res.sesi_selesai && res.sesi_selesai.length > 0) {
      res.sesi_selesai.forEach(function(sesi) {
        showToast(
          '🔔 Sesi "' + sesi.nama_kategori + '" otomatis ditandai Selesai (pukul ' + sesi.waktu_selesai.slice(0,5) + ')',
          'warning'
        );
      });

      if (App.currentPage === 'sesi') loadSesi();
      
      if (App.currentPage === 'absensi') loadAbsensiPage();
     
      if (App.currentPage === 'dashboard') loadSesiListUntukGrafik();
    }
  });
}


function apiCall(url, data, callback) {
  const params = new URLSearchParams(data);
  fetch(url, {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: params.toString()
  })
  .then(r => r.json())
  .then(callback)
  .catch(err => {
    console.error('API Error:', err);
    showToast('Terjadi kesalahan koneksi', 'error');
  });
}

function showToast(msg, type = 'info') {
  const container = document.getElementById('toastContainer');
  if (!container) return;

  const toast = document.createElement('div');
  toast.className = `toast ${type}`;

  const icons = { success: 'fa-check-circle', error: 'fa-times-circle', warning: 'fa-exclamation-triangle', info: 'fa-info-circle' };

  toast.innerHTML = `<i class="fas ${icons[type] || icons.info}"></i><span>${msg}</span>`;
  container.appendChild(toast);

  setTimeout(() => {
    toast.style.opacity = '0';
    toast.style.transform = 'translateX(50px)';
    toast.style.transition = 'all 0.4s ease';
    setTimeout(() => toast.remove(), 400);
  }, 3500);
}

function closeModal(id) {
  const modal = document.getElementById(id);
  if (modal) modal.style.display = 'none';
}

function updateEl(id, val) {
  const el = document.getElementById(id);
  if (el) el.textContent = val;
}

function escHtml(str) {
  if (!str) return '';
  return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

function kebab(str) {
  return (str || '').toLowerCase().replace(/\s+/g, '-');
}

function getTodayDate() {
  return new Date().toISOString().slice(0,10);
}

function updateClock() {
  const el = document.querySelector('.topbar-date');
  if (!el) return;
  const now = new Date();
  el.textContent = now.toLocaleDateString('id-ID', {
    weekday:'long', year:'numeric', month:'long', day:'numeric'
  }) + ' • ' + now.toLocaleTimeString('id-ID');
}

function toggleLaporanFields() {
  const tipe = document.getElementById('laporanTipe')?.value;
  const tanggalGroup = document.getElementById('tanggalGroup');
  const bulanGroup = document.getElementById('bulanGroup');
  if (tanggalGroup) tanggalGroup.style.display = tipe === 'harian' ? 'block' : 'none';
  if (bulanGroup) bulanGroup.style.display = tipe === 'bulanan' ? 'block' : 'none';
}

(function patchModalAnggotaRFID() {
  const _origShow = window.showModalAnggota;
  window.showModalAnggota = function(data) {
    if (_origShow) _origShow(data);

    setTimeout(function() {
      const rfidInput = document.getElementById('anggotaRFID');
      if (!rfidInput) return;
      if (rfidInput.closest('.rfid-scan-wrap')) return;

      const wrap = document.createElement('div');
      wrap.className = 'rfid-scan-wrap';

      const btn = document.createElement('button');
      btn.type = 'button';
      btn.id = 'btnScanRFIDAnggota';
      btn.innerHTML = '<i class="fas fa-wifi"></i> Scan Kartu';
      btn.title = 'Klik lalu tempelkan kartu RFID';
      btn.onclick = toggleScanModeAnggota;

      const status = document.createElement('div');
      status.id = 'rfidScanStatus';

      rfidInput.parentNode.insertBefore(wrap, rfidInput);
      wrap.appendChild(rfidInput);
      wrap.appendChild(btn);
      wrap.insertAdjacentElement('afterend', status);
    }, 50);
  };

  var _scanActive = false;
  var _scanBuffer = '';
  var _scanTimeout = null;
  var _keyHandler = null;

  window.toggleScanModeAnggota = function() {
    if (_scanActive) {
      stopScanModeAnggota();
    } else {
      startScanModeAnggota();
    }
  };

  function startScanModeAnggota() {
    _scanActive = true;
    _scanBuffer = '';

    const btn = document.getElementById('btnScanRFIDAnggota');
    if (btn) {
      btn.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i> Menunggu Scan...';
      btn.classList.add('scanning');
    }
    setScanStatus('Dekatkan kartu RFID ke scanner...', 'wait');

    _keyHandler = function(e) {
      const modal = document.getElementById('modalAnggota');
      if (!modal || modal.style.display === 'none') {
        stopScanModeAnggota(); return;
      }
      if (!_scanActive) return;

      if (e.key === 'Enter') {
        if (_scanBuffer.length >= 4) {
          var uid = _scanBuffer.toUpperCase().trim();
          var rfidInput = document.getElementById('anggotaRFID');
          if (rfidInput) rfidInput.value = uid;
          setScanStatus('✅ UID berhasil dibaca: ' + uid, 'ok');
          stopScanModeAnggota();
        }
        _scanBuffer = '';
        clearTimeout(_scanTimeout);
      } else {
        e.preventDefault();
        _scanBuffer += e.key;
        clearTimeout(_scanTimeout);
        _scanTimeout = setTimeout(function() { _scanBuffer = ''; }, 150);
      }
    };

    document.addEventListener('keypress', _keyHandler, true);

    _scanActive._timer = setTimeout(function() {
      if (_scanActive) {
        stopScanModeAnggota();
        setScanStatus('⏱ Waktu scan habis, coba lagi', 'err');
      }
    }, 15000);
  }

  function stopScanModeAnggota() {
    _scanActive = false;
    clearTimeout(_scanTimeout);
    if (_scanActive && _scanActive._timer) clearTimeout(_scanActive._timer);

    if (_keyHandler) {
      document.removeEventListener('keypress', _keyHandler, true);
      _keyHandler = null;
    }

    const btn = document.getElementById('btnScanRFIDAnggota');
    if (btn) {
      btn.innerHTML = '<i class="fas fa-wifi"></i> Scan Kartu';
      btn.classList.remove('scanning');
    }
  }

  function setScanStatus(msg, type) {
    const el = document.getElementById('rfidScanStatus');
    if (!el) return;
    el.textContent = msg;
    el.className = 'rfid-scan-wrap';
    el.id = 'rfidScanStatus';
    el.className = type || '';
  }

  const _origClose = window.closeModal;
  window.closeModal = function(id) {
    if (id === 'modalAnggota') stopScanModeAnggota();
    if (_origClose) _origClose(id);
  };
})();


(function patchDashboardGrafikBulan() {
  var _currentMode = 'sesi';

  document.addEventListener('DOMContentLoaded', function() {
    var sesiFilter = document.getElementById('chartSesiFilter');
    if (!sesiFilter) return;

    var filterParent = sesiFilter.parentElement;
    if (!filterParent) return;

    var bulanInput = document.createElement('input');
    bulanInput.type = 'month';
    bulanInput.id = 'chartBulanFilter';
    bulanInput.value = getCurrentMonthSafe();
    bulanInput.onchange = function() { loadGrafikByBulan(this.value); };

    var toggleWrap = document.createElement('div');
    toggleWrap.className = 'grafik-mode-toggle';

    var btnSesi = document.createElement('button');
    btnSesi.className = 'grafik-mode-btn active';
    btnSesi.textContent = '📅 Per Sesi';
    btnSesi.onclick = function() { switchGrafikMode('sesi'); };

    var btnBulan = document.createElement('button');
    btnBulan.className = 'grafik-mode-btn';
    btnBulan.textContent = '📊 Per Bulan';
    btnBulan.onclick = function() { switchGrafikMode('bulan'); };

    toggleWrap.appendChild(btnSesi);
    toggleWrap.appendChild(btnBulan);

    filterParent.insertBefore(bulanInput, sesiFilter.nextSibling);
    filterParent.appendChild(toggleWrap);

    toggleWrap._btnSesi  = btnSesi;
    toggleWrap._btnBulan = btnBulan;
    window._grafikToggleWrap = toggleWrap;
  });

  window.switchGrafikMode = function(mode) {
    _currentMode = mode;

    var sesiFilter  = document.getElementById('chartSesiFilter');
    var bulanFilter = document.getElementById('chartBulanFilter');
    var wrap        = window._grafikToggleWrap;

    if (!sesiFilter || !bulanFilter) return;

    if (mode === 'sesi') {
      sesiFilter.style.display  = '';
      bulanFilter.classList.remove('show');
      if (wrap) {
        wrap._btnSesi.classList.add('active');
        wrap._btnBulan.classList.remove('active');
      }
      var id = sesiFilter.value;
      if (id) loadGrafikBySesi(id);
      else renderGrafikEmpty();
    } else {
      sesiFilter.style.display = 'none';
      bulanFilter.classList.add('show');
      if (wrap) {
        wrap._btnBulan.classList.add('active');
        wrap._btnSesi.classList.remove('active');
      }
      loadGrafikByBulan(bulanFilter.value || getCurrentMonthSafe());
    }
  };

  window.loadGrafikByBulan = function(bulan) {
    if (!bulan) return;

    var sub1   = document.getElementById('chartPersekutuanSubtitle');
    var sub2   = document.getElementById('chartMingguanSubtitle');
    var badge  = document.getElementById('chartTotalBadge');
    var total  = document.getElementById('chartTotalHadir');
    var legend = document.getElementById('chartLegend');

    if (sub1) sub1.textContent = '⏳ Memuat data bulan ' + formatBulanLabelSafe(bulan) + '...';
    if (sub2) sub2.textContent = '⏳ Memuat data...';

    apiCall('api/dashboard.php', { action: 'chart_persekutuan', bulan: bulan }, function(res) {
      if (!res.success) {
        if (sub1) sub1.textContent = 'Gagal memuat data';
        return;
      }

      var labels = res.data.labels;
      var values = res.data.values;
      var totalHadir = values.reduce(function(a, b) { return a + b; }, 0);
      var labelBulan = formatBulanLabelSafe(bulan);

      if (sub1) sub1.textContent = 'Total kehadiran seluruh persekutuan — ' + labelBulan;
      if (sub2) sub2.textContent = 'Distribusi kehadiran per persekutuan — ' + labelBulan;
      if (total) total.textContent = totalHadir;
      if (badge) badge.style.display = '';

      var CHART_COLORS = ['#FF6B6B','#4ECDC4','#45B7D1','#96CEB4','#FFA07A','#9B59B6','#F39C12','#2ECC71'];

      var ctxBar   = document.getElementById('chartPersekutuan');
      var emptyBar = document.getElementById('chartPersekutuanEmpty');
      var hasData  = values.some(function(v) { return v > 0; });

      if (App.charts && App.charts.persekutuan) { App.charts.persekutuan.destroy(); App.charts.persekutuan = null; }

      if (!hasData) {
        if (ctxBar)   ctxBar.style.display  = 'none';
        if (emptyBar) { emptyBar.style.display = 'flex'; var s = emptyBar.querySelector('span'); if(s) s.textContent = 'Belum ada kehadiran pada bulan ini'; }
      } else {
        if (emptyBar) emptyBar.style.display = 'none';
        if (ctxBar)   ctxBar.style.display   = 'block';
        App.charts.persekutuan = new Chart(ctxBar, {
          type: 'bar',
          data: {
            labels: labels,
            datasets: [{
              label: 'Jumlah Hadir',
              data: values,
              backgroundColor: CHART_COLORS.slice(0, labels.length),
              borderRadius: 8,
              borderSkipped: false,
            }]
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
              legend: { display: false },
              tooltip: { callbacks: { label: function(c) { return ' ' + c.parsed.y + ' orang'; } } }
            },
            scales: {
              y: { beginAtZero: true, ticks: { stepSize: 1, font: { family: 'Nunito', weight: '700' } }, grid: { color: 'rgba(21,101,192,0.08)' } },
              x: { grid: { display: false }, ticks: { font: { family: 'Nunito', weight: '700' } } }
            }
          }
        });
      }

      var ctxDona   = document.getElementById('chartMingguan');
      var emptyDona = document.getElementById('chartMingguanEmpty');
      if (App.charts && App.charts.mingguan) { App.charts.mingguan.destroy(); App.charts.mingguan = null; }

      if (!hasData) {
        if (ctxDona)   ctxDona.style.display   = 'none';
        if (emptyDona) { emptyDona.style.display = 'flex'; var s2 = emptyDona.querySelector('span'); if(s2) s2.textContent = 'Belum ada kehadiran pada bulan ini'; }
      } else {
        if (emptyDona) emptyDona.style.display = 'none';
        if (ctxDona)   ctxDona.style.display   = 'block';
        App.charts.mingguan = new Chart(ctxDona, {
          type: 'doughnut',
          data: {
            labels: labels,
            datasets: [{
              data: values,
              backgroundColor: CHART_COLORS.slice(0, labels.length),
              hoverOffset: 8, borderWidth: 3, borderColor: '#fff'
            }]
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
              legend: { position: 'bottom', labels: { font: { family: 'Nunito', weight: '700' }, padding: 12, usePointStyle: true } },
              tooltip: { callbacks: { label: function(c) { return ' ' + c.label + ': ' + c.parsed + ' orang'; } } }
            },
            cutout: '65%'
          }
        });
      }

      if (legend) {
        legend.innerHTML = labels.map(function(l, i) {
          return '<div class="legend-item"><div class="legend-dot" style="background:' + (CHART_COLORS[i]||'#ccc') + ';"></div>' +
            escHtml(l) + ' <span style="font-weight:800;margin-left:4px;">(' + values[i] + ')</span></div>';
        }).join('');
      }
    });
  };

  function getCurrentMonthSafe() {
    if (typeof getCurrentMonth === 'function') return getCurrentMonth();
    var d = new Date();
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
  }

  function formatBulanLabelSafe(bulan) {
    if (typeof formatBulanLabel === 'function') return formatBulanLabel(bulan);
    if (!bulan) return '';
    var parts = bulan.split('-');
    var namaBulan = ['','Januari','Februari','Maret','April','Mei','Juni',
                     'Juli','Agustus','September','Oktober','November','Desember'];
    return (namaBulan[parseInt(parts[1])] || parts[1]) + ' ' + parts[0];
  }
})();

document.addEventListener('DOMContentLoaded', function() {
  updateClock();
  setInterval(updateClock, 1000);
  initDefaultValues();
  showPage('dashboard');
  startAutoSesiSelesai();
  initMQTT();

  document.querySelectorAll('.modal-overlay').forEach(overlay => {
    overlay.addEventListener('click', function(e) {
      if (e.target === this) {
        this.style.display = 'none';
      }
    });
  });

  console.log('🙏 GKKD Timika - Sistem Absensi RFID v1.0');
});

function initDefaultValues() {
  const today = getTodayDate();
  const bulan = getCurrentMonth();

  const laporanTanggal = document.getElementById('laporanTanggal');
  if (laporanTanggal && !laporanTanggal.value) laporanTanggal.value = today;
  ['persekutuanBulanFilter', 'exportCepatBulan', 'detailBulanFilter', 'dashboardBulanFilter'].forEach(function(id) {
    const el = document.getElementById(id);
    if (el && !el.value) el.value = bulan;
  });
}
