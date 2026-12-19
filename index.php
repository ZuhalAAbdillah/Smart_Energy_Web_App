<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_auth_page();

$pdo           = get_db();
$initialTariff = get_tariff($pdo);
$isAuthEnabled = AUTH_REQUIRED;
$adminUser     = isset($_SESSION['username']) ? (string) $_SESSION['username'] : DEFAULT_ADMIN_USER;
$csrfToken     = get_csrf_token();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Smart Energy - Pantau Listrik &amp; Biaya</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/style.css') ?>">
</head>
<body>

  <!-- Header Ramping: Brand + 3 Menu Utama + Status Live & Pengaturan -->
  <header class="site-header">
    <div class="header-inner">
      <a href="#ringkasan" class="brand-group brand-link" data-nav-view="ringkasan">
        <span class="brand-ribbon" aria-hidden="true">
          <svg width="36" height="36" viewBox="0 0 48 48" fill="none">
            <path d="M13 24C8 17 16 10 24 18C32 10 40 17 35 24C31 29 26 26 24 23C22 26 17 29 13 24Z" fill="#9BC4E2" stroke="#52728C" stroke-width="3.2" stroke-linejoin="round"/>
            <path d="M24 24V34" stroke="#52728C" stroke-width="3.2" stroke-linecap="round"/>
            <circle cx="24" cy="37" r="3.5" fill="#FAF7EB" stroke="#52728C" stroke-width="2.8"/>
          </svg>
        </span>
        <span class="brand-text">
          <span class="brand-name">Smart Energy</span>
        </span>
      </a>

      <!-- 3 Menu Utama (Desktop) -->
      <nav class="top-nav" aria-label="Menu Utama">
        <span class="top-nav-slider" id="top-nav-slider" aria-hidden="true"></span>
        <button type="button" class="top-nav-item is-active" data-nav-view="ringkasan" aria-current="page">
          <span>Pantau &amp; Cek</span>
          <span class="nav-rec-dot is-hidden" data-session-rec-dot aria-hidden="true"></span>
        </button>

        <button type="button" class="top-nav-item" data-nav-view="grafik">
          <span>Grafik</span>
        </button>

        <button type="button" class="top-nav-item" data-nav-view="panduan">
          <span>Panduan</span>
        </button>
      </nav>

      <div class="header-actions">
        <div id="status-pill" class="status-pill is-offline" role="status" aria-live="polite" title="Pembaruan terakhir">
          <span class="status-dot" aria-hidden="true"></span>
          <span id="status-text">Menghubungkan...</span>
          <span class="status-time tabular" id="last-update-wrap">&bull; <strong id="last-update-text">-</strong></span>
        </div>

        <button type="button" id="open-settings-btn" class="icon-tactile-btn" aria-label="Buka Pengaturan" title="Pengaturan (Tarif PLN, Akun, Reset, PDF)">
          <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="12" cy="12" r="3.2"/>
            <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.6.85 1 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>
          </svg>
        </button>
      </div>
    </div>

    <div class="wavy-divider" id="wavy-divider" aria-hidden="true">
      <div class="wavy-track">
        <svg viewBox="0 0 1440 24" preserveAspectRatio="none">
          <path d="M0,12 C90,22 180,2 270,12 C360,22 450,2 540,12 C630,22 720,2 810,12 C900,22 990,2 1080,12 C1170,22 1260,2 1350,12 C1395,17 1420,14 1440,12" fill="none" stroke="#8AA9C2" stroke-width="2" stroke-linecap="round"/>
        </svg>
        <svg viewBox="0 0 1440 24" preserveAspectRatio="none">
          <path d="M0,12 C90,22 180,2 270,12 C360,22 450,2 540,12 C630,22 720,2 810,12 C900,22 990,2 1080,12 C1170,22 1260,2 1350,12 C1395,17 1420,14 1440,12" fill="none" stroke="#8AA9C2" stroke-width="2" stroke-linecap="round"/>
        </svg>
      </div>
    </div>
  </header>

  <main class="dashboard-container">

    <!-- ===================================================================
         VIEW 1: PANTAU & CEK (SATU ALUR MENGALIR, LEGA, TANPA KOTAK DOBEL)
         =================================================================== -->
    <div id="view-ringkasan" class="app-view is-active" data-view="ringkasan">

      <!-- Peringatan Anomali: hanya tampil saat benar-benar ada gangguan listrik -->
      <section id="anomaly-banner" class="anomaly-banner is-hidden" role="region" aria-label="Peringatan Kelistrikan">
        <div id="anomaly-icon" class="anomaly-icon" aria-hidden="true"></div>
        <div class="anomaly-content">
          <div id="anomaly-title" class="anomaly-title">Perhatian Kelistrikan</div>
          <div id="anomaly-body" class="anomaly-subtitle"></div>
        </div>
      </section>

      <div class="home-flow-grid">
        <!-- KOLOM UTAMA: Panggung Daya + Maskot + Daftar Alat Paling Boros -->
        <div class="home-primary-col">

          <!-- Panggung Utama: Daya Langsung & Maskot Hidup (Tanpa kotak di dalam kotak) -->
          <section class="paper-stage power-stage" id="power-timer-box" aria-label="Alat Tercolok Saat Ini">
            <div class="stage-top-row">
              <div class="stage-heading">
                <span class="stage-eyebrow">Alat tercolok sekarang</span>
                <span id="hero-poll-sub" class="stage-live-note">Menghubungkan ke alat...</span>
              </div>
              <span id="load-badge" class="load-badge state-idle">Menunggu</span>
            </div>

            <!-- Baris Tengah: Maskot di atas blob organik + kabel aliran energi + angka Watt besar -->
            <div class="stage-hero-row">
              <div class="stage-mascot-wrap" id="mascot-stage">
                <span class="stage-mascot-blob" aria-hidden="true"></span>
                <button type="button" id="mascot-figure" class="mascot-figure" aria-label="Ketuk karakter untuk tips hemat listrik" title="Ketuk untuk tips hemat"></button>
              </div>

              <!-- Garis aliran energi animasi (menghubungkan maskot dengan angka daya) -->
              <div class="energy-cord" id="energy-cord" aria-hidden="true">
                <svg viewBox="0 0 64 24" fill="none">
                  <path class="energy-cord-base" d="M2 12 C 18 4, 46 20, 62 12" stroke="#CBD8E2" stroke-width="3" stroke-linecap="round"/>
                  <path class="energy-cord-flow" d="M2 12 C 18 4, 46 20, 62 12" stroke="#52728C" stroke-width="3" stroke-linecap="round" stroke-dasharray="6 10"/>
                </svg>
              </div>

              <div class="stage-readout">
                <div class="stage-watt-row tabular">
                  <span id="hero-power-val" class="stage-watt-num">0,0</span>
                  <span class="stage-watt-unit">W</span>
                </div>
                <div class="stage-cost-row tabular">
                  <strong id="hero-cost-hour">Rp 0</strong>
                  <span>/ jam kalau menyala terus</span>
                </div>

                <!-- Catatan suara maskot (bukan kotak kaku) -->
                <div class="mascot-note" id="mascot-bubble">
                  <strong id="mascot-title" class="mascot-note-title">Menunggu alat...</strong>
                  <span id="mascot-desc" class="mascot-note-desc">Pastikan alat meteran sudah menyala dan terhubung Wi-Fi.</span>
                  <span id="mascot-hint" class="mascot-note-hint">Ketuk karakter untuk tips singkat</span>
                </div>
              </div>
            </div>

            <!-- Pengukur Beban + Ringkasan Aliran dalam satu garis rapi -->
            <div class="stage-gauge-block">
              <div class="power-meter-track" aria-label="Tingkat pemakaian listrik">
                <div id="power-meter-fill" class="power-meter-fill state-idle" style="width: 0%"></div>
              </div>
              <div class="stage-gauge-foot">
                <span id="power-meter-label" class="gauge-mood-label">Menunggu aliran</span>
                <span class="gauge-health-inline tabular">
                  <span id="ov-health-pill" class="health-dot-pill">-</span>
                  <span id="ov-health-status" class="sr-only">Memuat</span>
                  <span id="ov-health-detail">Tegangan 0,0 V &bull; Efisiensi 0%</span>
                </span>
              </div>
            </div>

            <!-- Pemisah garis putus halus ala buku catatan -->
            <div class="paper-seam" aria-hidden="true"></div>

            <!-- Simulasi Pemakaian Per Hari & Bulan (terpadu, bukan 3 kartu KPI terpisah) -->
            <div class="stage-sim-block">
              <div class="usage-hours-bar" role="group" aria-label="Simulasi lama pemakaian per hari">
                <span class="usage-hours-label">Kalau dipakai per hari:</span>
                <div class="usage-hours-pills">
                  <button type="button" class="usage-pill" data-usage-hours="1">1 jam</button>
                  <button type="button" class="usage-pill is-active" data-usage-hours="2">2 jam</button>
                  <button type="button" class="usage-pill" data-usage-hours="4">4 jam</button>
                  <button type="button" class="usage-pill" data-usage-hours="8">8 jam</button>
                  <button type="button" class="usage-pill" data-usage-hours="24">24 jam</button>
                </div>
              </div>

              <div class="sim-figures-row tabular">
                <div class="sim-figure">
                  <span class="sim-figure-label">Perkiraan / Hari</span>
                  <strong id="ov-cost-today" class="sim-figure-val">Rp 0</strong>
                  <small id="ov-kwh-today" class="sim-figure-sub">2 jam/hari (0,000 kWh)</small>
                </div>
                <div class="sim-figure is-sky">
                  <span class="sim-figure-label">Perkiraan / Bulan</span>
                  <strong id="ov-cost-month" class="sim-figure-val">Rp 0</strong>
                  <small id="ov-proj-month" class="sim-figure-sub">Asumsi 30 hari &bull; 2 jam/hari</small>
                </div>
              </div>
            </div>
          </section>

          <!-- Panel Daftar Alat Paling Boros (Gaya Panel Biru Pastel Loop) -->
          <section class="loop-sky-panel" id="section-ranking" aria-label="Urutan Alat Paling Boros">
            <div class="loop-sky-head">
              <div>
                <div class="loop-sky-title-row">
                  <h2 class="loop-sky-title">Alat Paling Boros</h2>
                  <span id="session-count-badge" class="count-pill tabular">0 Alat</span>
                </div>
                <p id="ranking-card-sub" class="loop-sky-sub">Perkiraan biaya untuk pemakaian 2 jam/hari</p>
              </div>
              <a href="report.php" class="btn btn-paper btn-sm" data-report-link="true">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <polyline points="6 9 6 2 18 2 18 9"/>
                  <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
                  <rect x="6" y="14" width="12" height="8"/>
                </svg>
                <span>Laporan PDF</span>
              </a>
            </div>

            <div id="session-ranking-list" class="ranking-list" aria-live="polite">
              <div class="ranking-empty">
                <img src="assets/img/mascot-waiting.png" alt="" class="empty-state-mascot" aria-hidden="true" loading="lazy">
                <p>Memuat daftar alat...</p>
              </div>
            </div>
          </section>
        </div>

        <!-- KOLOM KANAN: Cek Alat Langsung (Sticky di Laptop) -->
        <aside class="home-check-col" id="section-sessions" aria-label="Catat Pemakaian Alat">
          <div class="paper-stage check-stage" id="session-active-box">
            <div id="session-feedback" class="session-feedback" role="status" aria-live="polite"></div>

            <!-- Mode Siap Catat: Pilih Stiker Alat + Form Singkat -->
            <div id="session-start-view">
              <div class="check-stage-head">
                <div>
                  <h2 class="check-stage-title">Catat Alat Ini</h2>
                  <p class="check-stage-sub">Colok satu alat, pilih namanya, lalu mulai catat.</p>
                </div>
                <img src="assets/img/mascot-waiting.png" alt="" class="check-head-mascot" aria-hidden="true" loading="lazy">
              </div>

              <!-- Pilihan Cepat Stiker Alat Bergambar -->
              <div class="preset-sticker-grid" aria-label="Pilihan cepat alat">
                <button type="button" class="preset-sticker" data-preset="Teko Listrik">
                  <span class="preset-sticker-art" data-device-art="Teko Listrik" aria-hidden="true"></span>
                  <span>Teko Listrik</span>
                </button>
                <button type="button" class="preset-sticker" data-preset="Hair Dryer">
                  <span class="preset-sticker-art" data-device-art="Hair Dryer" aria-hidden="true"></span>
                  <span>Hair Dryer</span>
                </button>
                <button type="button" class="preset-sticker" data-preset="Setrika">
                  <span class="preset-sticker-art" data-device-art="Setrika" aria-hidden="true"></span>
                  <span>Setrika</span>
                </button>
                <button type="button" class="preset-sticker" data-preset="Charger Laptop">
                  <span class="preset-sticker-art" data-device-art="Charger Laptop" aria-hidden="true"></span>
                  <span>Laptop</span>
                </button>
                <button type="button" class="preset-sticker" data-preset="Kipas Angin">
                  <span class="preset-sticker-art" data-device-art="Kipas Angin" aria-hidden="true"></span>
                  <span>Kipas Angin</span>
                </button>
                <button type="button" class="preset-sticker" data-preset="Kulkas">
                  <span class="preset-sticker-art" data-device-art="Kulkas" aria-hidden="true"></span>
                  <span>Kulkas</span>
                </button>
              </div>

              <form id="session-start-form" class="session-form" autocomplete="off">
                <div class="session-field">
                  <label for="session-device-input" class="session-label">Nama Alat</label>
                  <input
                    id="session-device-input"
                    name="device_name"
                    type="text"
                    maxlength="100"
                    class="session-input"
                    placeholder="Ketik atau pilih stiker di atas..."
                    required
                  >
                </div>
                <div class="session-field">
                  <label for="session-notes-input" class="session-label">Catatan <span class="session-optional">(opsional)</span></label>
                  <input
                    id="session-notes-input"
                    name="notes"
                    type="text"
                    maxlength="255"
                    class="session-input"
                    placeholder="Misal: suhu maksimal / speed 3"
                  >
                </div>
                <button type="submit" id="session-start-btn" class="btn btn-primary btn-block session-action-btn">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <polygon points="6 4 20 12 6 20 6 4"/>
                  </svg>
                  <span>Mulai Catat</span>
                </button>
              </form>
            </div>

            <!-- Mode Sedang Mencatat: Stopwatch Bergaya Loop -->
            <div id="session-live-view" class="is-hidden">
              <div class="session-live-head">
                <span class="rec-pill">
                  <span class="rec-dot" aria-hidden="true"></span>
                  <span>Sedang Mencatat</span>
                </span>
                <span class="session-live-hint">Langsung 1 dtk</span>
              </div>

              <div class="session-live-device-row">
                <div class="session-live-device">
                  <div id="live-session-name" class="session-live-name">-</div>
                  <div id="live-session-notes" class="session-live-notes"></div>
                </div>
                <img src="assets/img/mascot-pending.png" alt="" class="session-live-mascot" aria-hidden="true" loading="lazy">
              </div>

              <!-- Kotak Stopwatch Khas Loop -->
              <div class="loop-stopwatch-box">
                <div id="live-session-timer" class="loop-stopwatch-digits tabular">00:00:00</div>
                <div class="loop-stopwatch-units" aria-hidden="true">
                  <span>jam</span>
                  <span>menit</span>
                  <span>detik</span>
                </div>
              </div>

              <div class="session-live-stats tabular">
                <div class="session-mini-stat">
                  <span>Rata-rata</span>
                  <strong id="live-session-avg-power">0,0 W</strong>
                </div>
                <div class="session-mini-stat">
                  <span>Tertinggi</span>
                  <strong id="live-session-peak-power">0,0 W</strong>
                </div>
                <div class="session-mini-stat">
                  <span>Per Jam</span>
                  <strong id="live-session-cost-1h">Rp 0</strong>
                </div>
              </div>

              <button type="button" id="session-stop-btn" class="btn btn-stop btn-block session-action-btn">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                  <rect x="5" y="5" width="14" height="14" rx="2"/>
                </svg>
                <span>Selesai &amp; Simpan</span>
              </button>
            </div>
          </div>

          <!-- Satu tautan santai menuju Grafik Langsung -->
          <button type="button" class="graph-nudge-strip" data-nav-view="grafik">
            <span class="graph-nudge-wave" aria-hidden="true">
              <svg width="34" height="22" viewBox="0 0 36 22" fill="none">
                <path d="M2 17 L9 12 L15 15 L23 5 L34 10" stroke="#52728C" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>
                <circle cx="23" cy="5" r="3" fill="#9BC4E2" stroke="#52728C" stroke-width="2"/>
              </svg>
            </span>
            <span class="graph-nudge-copy">
              <strong>Lihat Grafik &amp; 6 Angka Listrik</strong>
              <small>Pantau garis naik-turun Watt dan tegangan PLN</small>
            </span>
            <span class="graph-nudge-arrow" aria-hidden="true">&rarr;</span>
          </button>
        </aside>
      </div>
    </div>

    <!-- ===================================================================
         VIEW 2: GRAFIK & RINCIAN ALIRAN LISTRIK
         =================================================================== -->
    <div id="view-grafik" class="app-view" data-view="grafik">

      <div class="view-header">
        <div>
          <h2 class="view-title">Grafik &amp; Detail Aliran</h2>
          <p class="view-subtitle">Lihat perubahan Watt detik demi detik dan kondisi listrik PLN.</p>
        </div>
        <div class="view-header-actions">
          <a href="report.php" class="btn btn-paper btn-sm" data-report-link="true">Laporan PDF</a>
          <button type="button" class="btn btn-soft btn-sm" data-nav-view="ringkasan">&larr; Kembali</button>
        </div>
      </div>

      <!-- Grafik Utama -->
      <section id="section-chart" class="paper-stage" aria-label="Grafik Pemakaian Listrik">
        <div class="card-header">
          <div>
            <h3 class="card-title">Grafik Pemakaian Alat</h3>
            <p id="chart-subtitle" class="card-subtitle">Rata-rata daya (Watt) tiap 2 menit (1 jam terakhir)</p>
          </div>

          <div class="chart-controls">
            <div class="segmented-control" role="group" aria-label="Pilih Rentang Waktu Grafik">
              <button type="button" class="seg-btn" data-range="live">Live</button>
              <button type="button" class="seg-btn is-active" data-range="1h">1 Jam</button>
              <button type="button" class="seg-btn" data-range="1d">1 Hari</button>
              <button type="button" class="seg-btn" data-range="1w">1 Minggu</button>
              <button type="button" class="seg-btn" data-range="1m" data-cloud-only="true">1 Bulan</button>
            </div>

            <div class="segmented-control" role="group" aria-label="Pilih Metrik Grafik">
              <button type="button" class="seg-btn is-active" data-metric="power">Watt</button>
              <button type="button" class="seg-btn" data-metric="kwh">kWh</button>
            </div>
          </div>
        </div>

        <div class="chart-canvas-wrap">
          <canvas id="energy-chart" aria-label="Grafik pemakaian listrik" role="img"></canvas>
          <div id="chart-empty-note" class="chart-empty-note">
            <img src="assets/img/mascot-waiting.png" alt="" class="empty-state-mascot" aria-hidden="true" loading="lazy">
            <span id="chart-empty-text">Belum ada data di rentang waktu ini.</span>
          </div>
        </div>
      </section>

      <!-- 6 Angka Listrik dalam Satu Lembar Catatan Rapi (bukan 6 kotak berat terpisah) -->
      <section id="section-realtime" class="paper-stage ledger-stage" aria-label="Rincian Angka Listrik">
        <div class="ledger-head">
          <h3 class="card-title">Rincian Aliran Saat Ini</h3>
          <button type="button" class="text-link-btn" data-open-settings="tariff">Ubah tarif PLN &rarr;</button>
        </div>

        <div class="ledger-grid tabular">
          <div class="ledger-cell">
            <div class="ledger-cell-top">
              <span class="ledger-label">Tegangan</span>
              <span id="tag-voltage" class="metric-tag">-</span>
            </div>
            <div class="ledger-val-row"><strong id="val-voltage">0,0</strong><span>V</span></div>
            <small class="ledger-foot">Aman 200-240 V</small>
          </div>

          <div class="ledger-cell">
            <div class="ledger-cell-top">
              <span class="ledger-label">Arus Listrik</span>
              <span id="tag-current" class="metric-tag">Aktif</span>
            </div>
            <div class="ledger-val-row"><strong id="val-current">0,000</strong><span>A</span></div>
            <small class="ledger-foot">Aliran di kabel</small>
          </div>

          <div class="ledger-cell is-highlight">
            <div class="ledger-cell-top">
              <span class="ledger-label">Daya Dipakai</span>
              <span id="tag-power" class="metric-tag">Stabil</span>
            </div>
            <div class="ledger-val-row"><strong id="val-power">0,0</strong><span>W</span></div>
            <small class="ledger-foot">Detik ini</small>
          </div>

          <div class="ledger-cell">
            <div class="ledger-cell-top">
              <span class="ledger-label">Total Meteran</span>
              <span class="metric-tag">Total</span>
            </div>
            <div class="ledger-val-row"><strong id="val-kwh">0,000</strong><span>kWh</span></div>
            <small class="ledger-foot">Angka kumulatif</small>
          </div>

          <div class="ledger-cell">
            <div class="ledger-cell-top">
              <span class="ledger-label">Frekuensi</span>
              <span id="tag-frequency" class="metric-tag">-</span>
            </div>
            <div class="ledger-val-row"><strong id="val-frequency">0,0</strong><span>Hz</span></div>
            <small class="ledger-foot">Aman 49-51 Hz</small>
          </div>

          <div class="ledger-cell">
            <div class="ledger-cell-top">
              <span class="ledger-label">Efisiensi (PF)</span>
              <span id="tag-pf" class="metric-tag">-</span>
            </div>
            <div class="ledger-val-row"><strong id="val-pf">0,00</strong><span id="val-pf-pct">(0%)</span></div>
            <small class="ledger-foot">Bagus &ge; 80%</small>
          </div>
        </div>
      </section>

      <!-- Ringkasan Total yang Melewati Meteran -->
      <section id="section-costs" class="paper-stage" aria-label="Catatan Total Meteran">
        <div class="ledger-head">
          <div>
            <h3 class="card-title">Total yang Sudah Lewat Meteran</h3>
            <p class="card-subtitle">Akumulasi semua alat yang pernah dicolok ke meteran</p>
          </div>
        </div>

        <div class="costs-grid tabular">
          <div class="cost-item">
            <div class="cost-item-top">
              <span>1 Jam Terakhir</span>
              <strong id="cost-kwh-1h" class="cost-kwh-pill">0,000 kWh</strong>
            </div>
            <div id="cost-actual-1h" class="cost-item-val">Rp 0</div>
            <div class="cost-item-proj">Nyala terus: <strong id="cost-proj-1h">Rp 0</strong></div>
          </div>

          <div class="cost-item">
            <div class="cost-item-top">
              <span>1 Hari (24 Jam)</span>
              <strong id="cost-kwh-1d" class="cost-kwh-pill">0,000 kWh</strong>
            </div>
            <div id="cost-actual-1d" class="cost-item-val">Rp 0</div>
            <div class="cost-item-proj">Nyala terus: <strong id="cost-proj-1d">Rp 0</strong></div>
          </div>

          <div class="cost-item">
            <div class="cost-item-top">
              <span>1 Minggu</span>
              <strong id="cost-kwh-1w" class="cost-kwh-pill">0,000 kWh</strong>
            </div>
            <div id="cost-actual-1w" class="cost-item-val">Rp 0</div>
            <div class="cost-item-proj">Nyala terus: <strong id="cost-proj-1w">Rp 0</strong></div>
          </div>

          <div class="cost-item" data-cloud-only="true">
            <div class="cost-item-top">
              <span>1 Bulan</span>
              <strong id="cost-kwh-1m" class="cost-kwh-pill">0,000 kWh</strong>
            </div>
            <div id="cost-actual-1m" class="cost-item-val">Rp 0</div>
            <div class="cost-item-proj">Nyala terus: <strong id="cost-proj-1m">Rp 0</strong></div>
          </div>
        </div>
      </section>
    </div>

    <!-- ===================================================================
         VIEW 3: PANDUAN (MURNI EDUKASI PENGGUNA AWAM, BEBAS FORM ADMIN)
         =================================================================== -->
    <div id="view-panduan" class="app-view" data-view="panduan">

      <div class="view-header view-header-with-mascot">
        <div class="view-header-lead">
          <img src="assets/img/mascot-pending.png" alt="" class="view-header-mascot" aria-hidden="true" loading="lazy">
          <div>
            <h2 class="view-title">Panduan Membaca Listrik</h2>
            <p class="view-subtitle">Penjelasan ringan arti angka listrik, ekspresi karakter, dan cara membandingkan alat.</p>
          </div>
        </div>
        <button type="button" class="btn btn-soft btn-sm" data-nav-view="ringkasan">&larr; Kembali</button>
      </div>

      <!-- 1. Arti Karakter -->
      <section class="paper-stage" aria-label="Arti Gambar Karakter">
        <div class="card-header">
          <div>
            <h3 class="card-title">Arti Ekspresi Karakter</h3>
            <p class="card-subtitle">Karakter di Beranda berubah otomatis mengikuti kondisi listrik saat itu.</p>
          </div>
        </div>

        <div class="mascot-legend-grid">
          <article class="mascot-legend-card is-normal">
            <img src="assets/img/mascot-normal.png" alt="Karakter Hemat" class="mascot-legend-img" loading="lazy">
            <div class="mascot-legend-body">
              <span class="load-badge state-normal">Hemat</span>
              <h4>Di bawah 150 W</h4>
              <p>Pemakaian masih ringan dan aliran listrik aman.</p>
            </div>
          </article>

          <article class="mascot-legend-card is-active">
            <img src="assets/img/mascot-active.png" alt="Karakter Dipakai" class="mascot-legend-img" loading="lazy">
            <div class="mascot-legend-body">
              <span class="load-badge state-active">Dipakai</span>
              <h4>150 - 1.199 W</h4>
              <p>Alat rumah tangga menyala normal tanpa gangguan.</p>
            </div>
          </article>

          <article class="mascot-legend-card is-alert">
            <img src="assets/img/mascot-alert.png" alt="Karakter Hati-hati" class="mascot-legend-img" loading="lazy">
            <div class="mascot-legend-body">
              <span class="load-badge state-alert">Hati-hati</span>
              <h4>1.200 W+ / Gangguan</h4>
              <p>Daya tinggi, tegangan naik-turun, atau efisiensi turun.</p>
            </div>
          </article>

          <article class="mascot-legend-card is-idle">
            <img src="assets/img/mascot-idle.png" alt="Karakter Terputus" class="mascot-legend-img" loading="lazy">
            <div class="mascot-legend-body">
              <span class="load-badge state-idle">Terputus</span>
              <h4>Belum ada data (&gt; 15 dtk)</h4>
              <p>Alat meteran berhenti mengirim data baru sementara.</p>
            </div>
          </article>
        </div>

        <div class="mascot-extra-strip">
          <div class="mascot-extra-item">
            <img src="assets/img/mascot-waiting.png" alt="Karakter Menunggu" class="mascot-extra-img" loading="lazy">
            <div>
              <strong>Menunggu Data / Alat</strong>
              <p>Muncul saat data masih kosong atau belum ada alat yang dicek.</p>
            </div>
          </div>
          <div class="mascot-extra-item">
            <img src="assets/img/mascot-pending.png" alt="Karakter Mencatat" class="mascot-extra-img" loading="lazy">
            <div>
              <strong>Menemani Pengecekan</strong>
              <p>Muncul saat stopwatch Cek Alat berjalan dan di halaman panduan.</p>
            </div>
          </div>
        </div>
      </section>

      <!-- 2. Arti Angka Listrik -->
      <section class="paper-stage" aria-label="Arti Angka Listrik">
        <div class="card-header">
          <div>
            <h3 class="card-title">Kamus Singkat Angka Listrik</h3>
            <p class="card-subtitle">Pakai perumpamaan sederhana biar gampang dipahami siapa saja.</p>
          </div>
        </div>

        <div class="guide-grid">
          <article class="guide-card is-highlight">
            <span class="guide-badge">Watt (W)</span>
            <h4>Daya Dipakai Sekarang</h4>
            <p>Besar listrik yang dipakai <strong>detik ini</strong>. Mirip derasnya air keluar dari keran.</p>
            <small>Kipas &plusmn;45 W &bull; Setrika &plusmn;350 W &bull; Hair Dryer &plusmn;1.000 W</small>
          </article>

          <article class="guide-card">
            <span class="guide-badge">kWh</span>
            <h4>Dasar Tagihan PLN</h4>
            <p>Total listrik yang habis terpakai. Mirip banyaknya air terkumpul di ember.</p>
            <small>1 kWh = alat 1.000 W nyala 1 jam.</small>
          </article>

          <article class="guide-card">
            <span class="guide-badge">Volt (V)</span>
            <h4>Tegangan (Aman 200-240 V)</h4>
            <p>Dorongan listrik dari PLN, normalnya sekitar 220 V. Kalau terlalu turun alat gampang panas.</p>
            <small>Layar memberi peringatan otomatis jika keluar batas aman.</small>
          </article>

          <article class="guide-card">
            <span class="guide-badge">Ampere (A)</span>
            <h4>Arus di Kabel</h4>
            <p>Banyaknya listrik yang mengalir lewat kabel. Makin berat kerja alat, makin besar angkanya.</p>
            <small>Di bawah 0,05 A berarti alat mati atau standby.</small>
          </article>

          <article class="guide-card">
            <span class="guide-badge">PF (0 - 1)</span>
            <h4>Efisiensi (Bagus &ge; 80%)</h4>
            <p>Seberapa baik listrik yang masuk benar-benar terpakai. Makin dekat ke 100%, makin hemat.</p>
            <small>Kulkas, pompa, dan kipas umumnya di 70%-90%.</small>
          </article>

          <article class="guide-card">
            <span class="guide-badge">Hertz (Hz)</span>
            <h4>Frekuensi (Aman 49-51 Hz)</h4>
            <p>Irama aliran listrik dari PLN. Standar di Indonesia adalah <strong>50 Hz</strong>.</p>
            <small>Keluar dari 49-51 Hz menandakan sumber listrik kurang stabil.</small>
          </article>
        </div>
      </section>

      <!-- 3. Cara Cek Alat dalam 3 Langkah -->
      <section class="loop-sky-panel" aria-label="Cara Cek Alat Paling Boros">
        <div class="loop-sky-head">
          <div>
            <h3 class="loop-sky-title">Cara Cek Alat Paling Boros</h3>
            <p class="loop-sky-sub">3 langkah singkat langsung dari halaman Pantau &amp; Cek.</p>
          </div>
          <button type="button" class="btn btn-paper btn-sm" data-nav-view="ringkasan">Coba Sekarang</button>
        </div>

        <div class="steps-grid">
          <div class="step-card">
            <span class="step-num">1</span>
            <div>
              <h4>Colok &amp; Pilih Alat</h4>
              <p>Colok satu alat ke stopkontak meteran. Pilih stiker alatnya di panel <strong>Catat Alat Ini</strong>, lalu tekan <strong>Mulai Catat</strong>.</p>
            </div>
          </div>

          <div class="step-card">
            <span class="step-num">2</span>
            <div>
              <h4>Nyalakan 30-60 Detik</h4>
              <p>Biarkan alat bekerja seperti biasa. Stopwatch dan rata-rata Watt berjalan otomatis tiap detik, lalu klik <strong>Selesai &amp; Simpan</strong>.</p>
            </div>
          </div>

          <div class="step-card">
            <span class="step-num">3</span>
            <div>
              <h4>Bandingkan &amp; Cetak PDF</h4>
              <p>Alat paling boros langsung naik ke posisi #1 dengan estimasi biaya per jam, hari, dan bulan. Cetak ke PDF kapan saja.</p>
            </div>
          </div>
        </div>
      </section>

    </div>

  </main>

  <footer class="site-footer">
    <span>Smart Energy &bull; Pemantau Listrik Per Alat</span>
    <button type="button" class="footer-tariff-btn tabular" data-open-settings="tariff">
      Tarif PLN: <strong id="footer-tariff-text">Rp <?= e(number_format($initialTariff, 2, ',', '.')) ?></strong> / kWh
    </button>
  </footer>

  <!-- Mobile Floating Dark Pill Navigation (Signature Loop UI) -->
  <nav class="mobile-bottom-nav" aria-label="Navigasi Mobile">
    <button type="button" class="mob-nav-link is-active" data-nav-view="ringkasan" aria-current="page">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M3 9.5L12 3l9 6.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1V9.5z"/>
      </svg>
      <span>Pantau</span>
    </button>

    <button type="button" class="mob-nav-link" data-nav-view="grafik">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <line x1="18" y1="20" x2="18" y2="10"/>
        <line x1="12" y1="20" x2="12" y2="4"/>
        <line x1="6" y1="20" x2="6" y2="14"/>
      </svg>
      <span>Grafik</span>
    </button>

    <button type="button" id="mobile-fab-session" class="mob-nav-fab" title="Mulai Catat Alat" aria-label="Mulai Catat Alat">
      <span class="nav-rec-dot is-hidden" data-session-rec-dot aria-hidden="true"></span>
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.7" stroke-linecap="round" aria-hidden="true">
        <line x1="12" y1="5" x2="12" y2="19"/>
        <line x1="5" y1="12" x2="19" y2="12"/>
      </svg>
    </button>

    <button type="button" class="mob-nav-link" data-nav-view="panduan">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <circle cx="12" cy="12" r="10"/>
        <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/>
        <line x1="12" y1="17" x2="12.01" y2="17"/>
      </svg>
      <span>Panduan</span>
    </button>

    <a href="report.php" class="mob-nav-link" data-report-link="true">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
        <polyline points="14 2 14 8 20 8"/>
      </svg>
      <span>PDF</span>
    </a>
  </nav>

  <!-- =====================================================================
       DRAWER PENGATURAN TERPADU (Tarif PLN, Database, Password, Reset, Keluar)
       ===================================================================== -->
  <div id="settings-backdrop" class="drawer-backdrop is-hidden" aria-hidden="true"></div>
  <aside id="settings-drawer" class="settings-drawer is-hidden" role="dialog" aria-modal="true" aria-labelledby="settings-drawer-title">
    <div class="drawer-head">
      <div>
        <h2 id="settings-drawer-title" class="drawer-title">Pengaturan</h2>
        <p class="drawer-sub">Tarif PLN, akun masuk, dan pengelolaan data</p>
      </div>
      <button type="button" id="close-settings-btn" class="icon-tactile-btn is-sm" aria-label="Tutup Pengaturan">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true">
          <line x1="18" y1="6" x2="6" y2="18"/>
          <line x1="6" y1="6" x2="18" y2="18"/>
        </svg>
      </button>
    </div>

    <div class="drawer-body">
      <!-- 1. Tarif PLN -->
      <section class="drawer-group" id="drawer-group-tariff">
        <div class="drawer-group-head">
          <h3>Tarif Listrik PLN</h3>
          <span class="drawer-hint">Rp / kWh</span>
        </div>
        <form id="tariff-form" class="tariff-drawer-form" autocomplete="off">
          <div class="tariff-input-wrap">
            <span class="tariff-prefix">Rp</span>
            <input
              id="tariff-input"
              name="tariff"
              type="number"
              step="0.01"
              min="1"
              max="100000"
              class="tariff-input tabular"
              value="<?= e(number_format($initialTariff, 2, '.', '')) ?>"
              aria-label="Tarif listrik per kWh dalam Rupiah"
              required
            >
          </div>
          <button type="submit" id="tariff-submit" class="btn btn-primary btn-sm">Simpan</button>
        </form>
        <div id="tariff-feedback" class="tariff-feedback" role="status" aria-live="polite"></div>
      </section>

      <!-- 2. Ringkasan Data Tersimpan -->
      <section class="drawer-group" data-cloud-only="true">
        <div class="drawer-group-head">
          <h3>Data Tersimpan</h3>
          <button type="button" id="db-refresh-btn" class="text-link-btn">Perbarui</button>
        </div>
        <div class="drawer-db-grid tabular" aria-live="polite">
          <div class="drawer-db-cell">
            <span>Catatan Listrik</span>
            <strong id="db-readings-count">-</strong>
            <small id="db-status-note">Mengecek...</small>
          </div>
          <div class="drawer-db-cell">
            <span>Riwayat Alat</span>
            <strong id="db-sessions-count">-</strong>
            <small id="db-active-sessions">0 sedang dicatat</small>
          </div>
          <div class="drawer-db-cell">
            <span>Ukuran File</span>
            <strong id="db-size-text">-</strong>
            <small>SQLite lokal</small>
          </div>
          <div class="drawer-db-cell">
            <span>Terakhir Masuk</span>
            <strong id="db-last-update">-</strong>
            <small>Akun: <span id="db-admin-user"><?= e($adminUser) ?></span></small>
          </div>
        </div>
      </section>

      <!-- 3. Ganti Username & Password -->
      <section class="drawer-group" data-cloud-only="true">
        <div class="drawer-group-head">
          <h3>Akun &amp; Password</h3>
        </div>
        <div id="account-feedback" class="settings-feedback" role="status" aria-live="polite"></div>
        <form id="account-form" class="settings-form" autocomplete="off">
          <div class="form-group">
            <label for="acc-new-username" class="form-label">Username Baru <span class="session-optional">(opsional)</span></label>
            <input id="acc-new-username" name="new_username" type="text" maxlength="32" class="form-input" placeholder="Saat ini: <?= e($adminUser) ?>">
          </div>
          <div class="form-group">
            <label for="acc-current-password" class="form-label">Password Lama</label>
            <input id="acc-current-password" name="current_password" type="password" class="form-input" placeholder="Ketik password sekarang" required>
          </div>
          <div class="settings-two-fields">
            <div class="form-group">
              <label for="acc-new-password" class="form-label">Password Baru</label>
              <input id="acc-new-password" name="new_password" type="password" minlength="6" class="form-input" placeholder="Min. 6 huruf" required>
            </div>
            <div class="form-group">
              <label for="acc-confirm-password" class="form-label">Ulangi</label>
              <input id="acc-confirm-password" name="confirm_password" type="password" minlength="6" class="form-input" placeholder="Ketik ulang" required>
            </div>
          </div>
          <button type="submit" id="account-submit-btn" class="btn btn-primary btn-block btn-sm">Simpan Password</button>
        </form>
      </section>

      <!-- 4. Hapus Semua Data -->
      <section class="drawer-group is-danger" data-cloud-only="true">
        <div class="drawer-group-head">
          <h3>Hapus Semua Data</h3>
        </div>
        <p class="drawer-danger-note">Mengosongkan semua catatan listrik dan riwayat cek alat sampai 0. Akun login tidak ikut terhapus.</p>
        <div id="reset-feedback" class="settings-feedback" role="status" aria-live="polite"></div>
        <form id="reset-db-form" class="settings-form" autocomplete="off">
          <label class="checkbox-row" for="reset-tariff-checkbox">
            <input id="reset-tariff-checkbox" name="reset_tariff" type="checkbox">
            <span>Kembalikan juga tarif PLN ke Rp 1.444,70 / kWh</span>
          </label>
          <div class="form-group">
            <label for="reset-confirm-input" class="form-label">Ketik <code>RESET</code> untuk membuka tombol hapus:</label>
            <input id="reset-confirm-input" name="confirm" type="text" maxlength="12" class="form-input" placeholder="Ketik RESET" required>
          </div>
          <button type="submit" id="reset-submit-btn" class="btn btn-danger-solid btn-block btn-sm" disabled>Hapus Semua Data</button>
        </form>
      </section>
    </div>

    <div class="drawer-foot">
      <a href="report.php" class="btn btn-paper btn-sm" data-report-link="true">Buka Laporan PDF</a>
      <?php if ($isAuthEnabled): ?>
        <a href="logout.php" class="btn btn-danger-soft btn-sm" id="header-logout-btn" title="Keluar (<?= e($adminUser) ?>)">Keluar</a>
      <?php endif; ?>
    </div>
  </aside>

  <script>
    window.APP_CONFIG = {
      IS_CLOUD: true,
      POLL_LIVE_MS: 1000,
      POLL_IDLE_MS: 3000,
      POLL_INTERVAL_MS: 1000,
      API_BASE: 'api/',
      AUTH_REQUIRED: <?= $isAuthEnabled ? 'true' : 'false' ?>,
      CSRF_TOKEN: <?= json_encode($csrfToken, JSON_UNESCAPED_SLASHES) ?>
    };
  </script>
  <script src="assets/js/chart.umd.min.js"></script>
  <script src="assets/js/app.js"></script>
</body>
</html>
