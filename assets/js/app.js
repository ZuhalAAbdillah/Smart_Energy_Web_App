/* ==========================================================================
   Smart Energy Monitor — Frontend Logic (Vanilla JS, Decoupled from PHP)
   Kompatibel untuk Mode Lokal Pameran, Cloud Hosting, & Porting ESP32-S3 AP
   ========================================================================== */

(function () {
  'use strict';

  const APP_CONFIG = Object.assign(
    {
      IS_CLOUD: true,
      POLL_LIVE_MS: 1000,
      POLL_IDLE_MS: 3000,
      POLL_INTERVAL_MS: 1000,
      API_BASE: 'api/',
      AUTH_REQUIRED: false,
      CSRF_TOKEN: '',
    },
    window.APP_CONFIG || {}
  );

  const ALLOWED_USAGE_HOURS = [1, 2, 4, 8, 24];

  function loadSavedUsageHours() {
    try {
      const saved = parseInt(window.localStorage.getItem('se_usage_hours') || '', 10);
      if (ALLOWED_USAGE_HOURS.indexOf(saved) !== -1) {
        return saved;
      }
    } catch (err) {
      // Abaikan jika storage tidak tersedia
    }
    return 2;
  }

  // State aplikasi
  const state = {
    range: '1h',
    metric: 'power', // 'power' | 'kwh'
    tariff: 1444.7,
    usageHours: loadSavedUsageHours(),
    isOnline: false,
    pollTickCount: 0,
    lastData: null,
    chart: null,
    chartType: null,
    pollTimer: null,
    isFetching: false,
    currentMascotState: null,
    missingMascotPngs: {},
    tariffEditing: false,
    activeView: 'ringkasan',
    activeSession: null,
    lastRanking: [],
    sessionSyncAtMs: 0,
    sessionBaseElapsed: 0,
    sessionTickTimer: null,
    isFetchingSessions: false,
    lastRankingSig: '',
    mascotTipIndex: 0,
    mascotTipUntil: 0,
    mascotTipTimer: null,
    lastMood: 'idle',
    lastIsEmptyDb: false,
  };

  const prefersReducedMotion = !!(
    window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches
  );

  // Animasi gulir angka halus agar perubahan tiap 4 detik enak diikuti mata
  function animateNumber(el, targetValue, formatter, durationMs) {
    if (!el) return;
    const next = Number(targetValue);
    if (!Number.isFinite(next)) return;

    if (el._animFrame) {
      window.cancelAnimationFrame(el._animFrame);
      el._animFrame = null;
    }

    const prev = typeof el._animVal === 'number' ? el._animVal : null;
    if (prefersReducedMotion || prev === null || Math.abs(next - prev) < 0.0005) {
      el._animVal = next;
      el.textContent = formatter(next);
      return;
    }

    const duration = durationMs || 460;
    const startTime = window.performance ? window.performance.now() : Date.now();
    const diff = next - prev;

    function step(now) {
      const elapsed = now - startTime;
      const t = Math.min(1, Math.max(0, elapsed / duration));
      const eased = 1 - Math.pow(1 - t, 3);
      const current = prev + diff * eased;
      el.textContent = formatter(current);

      if (t < 1) {
        el._animFrame = window.requestAnimationFrame(step);
      } else {
        el._animVal = next;
        el.textContent = formatter(next);
        el._animFrame = null;
      }
    }

    el._animFrame = window.requestAnimationFrame(step);
  }

  // Formatter Bahasa Indonesia
  const fmtInt = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
  const fmtDec1 = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
  const fmtDec2 = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const fmtDec3 = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 3, maximumFractionDigits: 3 });

  function formatRupiah(value) {
    const num = Number(value) || 0;
    return 'Rp ' + fmtInt.format(Math.round(num));
  }

  function formatDecimal(value, digits) {
    const num = Number(value) || 0;
    if (digits === 1) return fmtDec1.format(num);
    if (digits === 2) return fmtDec2.format(num);
    if (digits === 3) return fmtDec3.format(num);
    return fmtInt.format(num);
  }

  // Referensi elemen DOM
  const els = {
    statusPill: document.getElementById('status-pill'),
    statusText: document.getElementById('status-text'),
    lastUpdate: document.getElementById('last-update-text'),
    anomalyBanner: document.getElementById('anomaly-banner'),
    anomalyIcon: document.getElementById('anomaly-icon'),
    anomalyTitle: document.getElementById('anomaly-title'),
    anomalyBody: document.getElementById('anomaly-body'),
    loadBadge: document.getElementById('load-badge'),
    wavyDivider: document.getElementById('wavy-divider'),
    topNav: document.querySelector('.top-nav'),
    topNavSlider: document.getElementById('top-nav-slider'),
    powerTimerBox: document.getElementById('power-timer-box'),
    powerMeterFill: document.getElementById('power-meter-fill'),
    powerMeterLabel: document.getElementById('power-meter-label'),
    heroPollSub: document.getElementById('hero-poll-sub'),
    heroPower: document.getElementById('hero-power-val'),
    heroCostHour: document.getElementById('hero-cost-hour'),
    mascotFigure: document.getElementById('mascot-figure'),
    mascotBubble: document.getElementById('mascot-bubble'),
    mascotTitle: document.getElementById('mascot-title'),
    mascotDesc: document.getElementById('mascot-desc'),
    mascotHint: document.getElementById('mascot-hint'),
    valVoltage: document.getElementById('val-voltage'),
    valCurrent: document.getElementById('val-current'),
    valPower: document.getElementById('val-power'),
    valKwh: document.getElementById('val-kwh'),
    valFrequency: document.getElementById('val-frequency'),
    valPf: document.getElementById('val-pf'),
    valPfPct: document.getElementById('val-pf-pct'),
    tagVoltage: document.getElementById('tag-voltage'),
    tagCurrent: document.getElementById('tag-current'),
    tagPower: document.getElementById('tag-power'),
    tagFrequency: document.getElementById('tag-frequency'),
    tagPf: document.getElementById('tag-pf'),
    tariffForm: document.getElementById('tariff-form'),
    tariffInput: document.getElementById('tariff-input'),
    tariffSubmit: document.getElementById('tariff-submit'),
    tariffFeedback: document.getElementById('tariff-feedback'),
    footerTariffText: document.getElementById('footer-tariff-text'),
    chartSubtitle: document.getElementById('chart-subtitle'),
    chartCanvas: document.getElementById('energy-chart'),
    chartEmptyNote: document.getElementById('chart-empty-note'),
    chartEmptyText: document.getElementById('chart-empty-text'),
    mobileFab: document.getElementById('mobile-fab-session'),
    sessionCountBadge: document.getElementById('session-count-badge'),
    sessionFeedback: document.getElementById('session-feedback'),
    sessionStartView: document.getElementById('session-start-view'),
    sessionLiveView: document.getElementById('session-live-view'),
    sessionStartForm: document.getElementById('session-start-form'),
    sessionDeviceInput: document.getElementById('session-device-input'),
    sessionNotesInput: document.getElementById('session-notes-input'),
    sessionStartBtn: document.getElementById('session-start-btn'),
    sessionStopBtn: document.getElementById('session-stop-btn'),
    liveSessionName: document.getElementById('live-session-name'),
    liveSessionNotes: document.getElementById('live-session-notes'),
    liveSessionTimer: document.getElementById('live-session-timer'),
    liveSessionAvgPower: document.getElementById('live-session-avg-power'),
    liveSessionPeakPower: document.getElementById('live-session-peak-power'),
    liveSessionCost1h: document.getElementById('live-session-cost-1h'),
    rankingCardSub: document.getElementById('ranking-card-sub'),
    sessionRankingList: document.getElementById('session-ranking-list'),
    ovCostToday: document.getElementById('ov-cost-today'),
    ovKwhToday: document.getElementById('ov-kwh-today'),
    ovCostMonth: document.getElementById('ov-cost-month'),
    ovProjMonth: document.getElementById('ov-proj-month'),
    ovHealthPill: document.getElementById('ov-health-pill'),
    ovHealthStatus: document.getElementById('ov-health-status'),
    ovHealthDetail: document.getElementById('ov-health-detail'),
    sessionActiveBox: document.getElementById('session-active-box'),
    openSettingsBtn: document.getElementById('open-settings-btn'),
    closeSettingsBtn: document.getElementById('close-settings-btn'),
    settingsDrawer: document.getElementById('settings-drawer'),
    settingsBackdrop: document.getElementById('settings-backdrop'),
    headerLogoutBtn: document.getElementById('header-logout-btn'),
    dbRefreshBtn: document.getElementById('db-refresh-btn'),
    dbReadingsCount: document.getElementById('db-readings-count'),
    dbStatusNote: document.getElementById('db-status-note'),
    dbSessionsCount: document.getElementById('db-sessions-count'),
    dbActiveSessions: document.getElementById('db-active-sessions'),
    dbSizeText: document.getElementById('db-size-text'),
    dbLastUpdate: document.getElementById('db-last-update'),
    dbAdminUser: document.getElementById('db-admin-user'),
    accountForm: document.getElementById('account-form'),
    accountFeedback: document.getElementById('account-feedback'),
    accountSubmitBtn: document.getElementById('account-submit-btn'),
    accNewUsername: document.getElementById('acc-new-username'),
    accCurrentPassword: document.getElementById('acc-current-password'),
    accNewPassword: document.getElementById('acc-new-password'),
    accConfirmPassword: document.getElementById('acc-confirm-password'),
    resetDbForm: document.getElementById('reset-db-form'),
    resetFeedback: document.getElementById('reset-feedback'),
    resetTariffCheckbox: document.getElementById('reset-tariff-checkbox'),
    resetConfirmInput: document.getElementById('reset-confirm-input'),
    resetSubmitBtn: document.getElementById('reset-submit-btn'),
  };

  // =========================================================================
  // 1. Maskot Interaktif (PNG di assets/img/ + Fallback Inline SVG Bergaya Loop)
  // =========================================================================

  const MASCOT_META = {
    normal: {
      png: 'assets/img/mascot-normal.png',
      badge: 'Hemat',
      title: 'Listrik lagi hemat',
      desc: 'Pemakaian ringan dan aliran listrik aman.',
    },
    active: {
      png: 'assets/img/mascot-active.png',
      badge: 'Dipakai',
      title: 'Ada alat yang menyala',
      desc: 'Listrik mengalir normal. Lihat perkiraan biayanya di samping.',
    },
    alert: {
      png: 'assets/img/mascot-alert.png',
      badge: 'Hati-hati',
      title: 'Pemakaian tinggi / ada gangguan',
      desc: 'Listrik sedang besar atau alirannya kurang stabil.',
    },
    idle: {
      png: 'assets/img/mascot-idle.png',
      badge: 'Terputus',
      title: 'Alat sedang tidak kirim data',
      desc: 'Belum ada data baru lewat 15 detik. Angka di layar masih catatan terakhir.',
    },
    waiting: {
      png: 'assets/img/mascot-waiting.png',
      badge: 'Siap',
      title: 'Belum ada data masuk',
      desc: 'Nyalakan alat meteran listrik untuk mulai mencatat.',
    },
  };

  function getMascotFallbackSvg(mood) {
    // Karakter 2D datar bergaya Loop: badan bulat krem #FAF7EB + outline slate-blue #52728C + pita infinity di kepala
    const ribbon = `
      <path d="M36 28 C28 18, 44 10, 50 22 C56 10, 72 18, 64 28 C58 34, 53 29, 50 25 C47 29, 42 34, 36 28 Z"
            fill="#E5F1FA" stroke="#52728C" stroke-width="4" stroke-linejoin="round"/>
    `;

    if (mood === 'alert') {
      return `
        <svg viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg">
          <circle cx="50" cy="56" r="28" fill="#FAF7EB" stroke="#C94A4A" stroke-width="4.5"/>
          <path d="M36 28 C28 18, 44 10, 50 22 C56 10, 72 18, 64 28 C58 34, 53 29, 50 25 C47 29, 42 34, 36 28 Z"
                fill="#FBE8E8" stroke="#C94A4A" stroke-width="4" stroke-linejoin="round"/>
          <circle cx="40" cy="52" r="3.5" fill="#1A1D21"/>
          <circle cx="60" cy="52" r="3.5" fill="#1A1D21"/>
          <ellipse cx="50" cy="65" rx="6" ry="5" fill="#C94A4A"/>
          <path d="M18 46 L10 38 M82 46 L90 38" stroke="#D4882A" stroke-width="4" stroke-linecap="round"/>
          <path d="M84 18 L77 30 H85 L80 41" stroke="#D4882A" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>
          <path d="M40 84 V91 M60 84 V91" stroke="#C94A4A" stroke-width="4.5" stroke-linecap="round"/>
        </svg>`;
    }

    if (mood === 'active') {
      return `
        <svg viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg">
          <circle cx="50" cy="56" r="28" fill="#FAF7EB" stroke="#52728C" stroke-width="4.5"/>
          ${ribbon}
          <circle cx="41" cy="53" r="3.5" fill="#1A1D21"/>
          <circle cx="59" cy="53" r="3.5" fill="#1A1D21"/>
          <path d="M43 62 Q50 70 57 62" stroke="#1A1D21" stroke-width="3.5" stroke-linecap="round" fill="none"/>
          <path d="M22 58 L13 50 M78 54 L89 45" stroke="#52728C" stroke-width="4.5" stroke-linecap="round"/>
          <path d="M82 22 L75 34 H83 L78 44" stroke="#52728C" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>
          <path d="M40 84 L35 92 M60 84 L66 91" stroke="#52728C" stroke-width="4.5" stroke-linecap="round"/>
        </svg>`;
    }

    if (mood === 'idle') {
      return `
        <svg viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg">
          <circle cx="50" cy="58" r="27" fill="#FAF7EB" stroke="#52728C" stroke-width="4.5"/>
          ${ribbon}
          <path d="M36 55 Q41 59 46 55 M54 55 Q59 59 64 55" stroke="#1A1D21" stroke-width="3.2" stroke-linecap="round"/>
          <circle cx="50" cy="65" r="3" fill="#52728C"/>
          <text x="72" y="34" fill="#52728C" font-family="sans-serif" font-weight="700" font-size="14">zZ</text>
          <path d="M39 85 H47 M55 85 H63" stroke="#52728C" stroke-width="4.5" stroke-linecap="round"/>
        </svg>`;
    }

    // Default: normal (hemat & melambai)
    return `
      <svg viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg">
        <circle cx="50" cy="56" r="28" fill="#FAF7EB" stroke="#52728C" stroke-width="4.5"/>
        ${ribbon}
        <circle cx="40" cy="53" r="3.5" fill="#1A1D21"/>
        <circle cx="60" cy="53" r="3.5" fill="#1A1D21"/>
        <path d="M43 62 Q50 68 57 62" stroke="#1A1D21" stroke-width="3.5" stroke-linecap="round" fill="none"/>
        <circle cx="34" cy="59" r="3" fill="#A7CBE8" opacity="0.7"/>
        <circle cx="66" cy="59" r="3" fill="#A7CBE8" opacity="0.7"/>
        <path d="M22 57 Q15 53 16 46 M78 57 Q86 50 84 42" stroke="#52728C" stroke-width="4.5" stroke-linecap="round"/>
        <path d="M42 84 V91 M58 84 V91" stroke="#52728C" stroke-width="4.5" stroke-linecap="round"/>
      </svg>`;
  }

  const MASCOT_TIPS = [
    {
      title: 'Tips Hemat #1',
      desc: 'Cabut charger HP atau laptop kalau sudah penuh, biar tidak tetap narik listrik pelan-pelan.',
    },
    {
      title: 'Tips Hemat #2',
      desc: 'Alat pemanas seperti setrika dan teko listrik punya watt besar. Pakai seperlunya lalu langsung matikan.',
    },
    {
      title: 'Tips Hemat #3',
      desc: 'Pakai menu Cek Alat selama 1 menit untuk tahu mana barang di rumah yang paling bikin tagihan naik.',
    },
    {
      title: 'Tips Hemat #4',
      desc: 'Kalau setrika sedang panas, sekalian gosok banyak baju sekaligus biar listrik tidak habis buat memanaskan ulang.',
    },
    {
      title: 'Tips Hemat #5',
      desc: 'Tegangan PLN yang sehat ada di kisaran 200 sampai 240 V. Kalau sering di bawah itu, alat elektronik gampang panas.',
    },
  ];

  function createMascotParticles(mood) {
    const wrap = document.createElement('span');
    wrap.className = 'mascot-particles';
    wrap.setAttribute('aria-hidden', 'true');

    if (mood === 'waiting') {
      return wrap;
    }

    const p1 = document.createElement('span');
    p1.className = 'mascot-p';
    const p2 = document.createElement('span');
    p2.className = 'mascot-p';

    if (mood === 'idle') {
      p1.textContent = 'z';
      p2.textContent = 'z';
    } else if (mood === 'alert') {
      p1.textContent = '!';
    }

    wrap.appendChild(p1);
    wrap.appendChild(p2);
    return wrap;
  }

  function applyMascotBubbleText(mood, isEmptyDb) {
    const visualKey = (mood === 'idle' && isEmptyDb) ? 'waiting' : mood;
    const meta = MASCOT_META[visualKey] || MASCOT_META.idle;
    if (els.mascotTitle) {
      els.mascotTitle.textContent = meta.title;
    }
    if (els.mascotDesc) {
      els.mascotDesc.textContent = meta.desc;
    }
    if (els.mascotHint) {
      els.mascotHint.textContent = 'Ketuk karakter untuk tips singkat';
    }
  }

  function triggerMascotBoop() {
    if (!els.mascotFigure) return;
    els.mascotFigure.classList.remove('is-booped');
    void els.mascotFigure.offsetWidth;
    els.mascotFigure.classList.add('is-booped');
    window.clearTimeout(els.mascotFigure._boopTimer);
    els.mascotFigure._boopTimer = window.setTimeout(function () {
      els.mascotFigure.classList.remove('is-booped');
    }, 540);

    const tip = MASCOT_TIPS[state.mascotTipIndex % MASCOT_TIPS.length];
    state.mascotTipIndex += 1;
    state.mascotTipUntil = Date.now() + 8000;

    if (els.mascotTitle) els.mascotTitle.textContent = tip.title;
    if (els.mascotDesc) els.mascotDesc.textContent = tip.desc;
    if (els.mascotHint) els.mascotHint.textContent = 'Ketuk lagi untuk tips berikutnya';

    if (els.mascotBubble) {
      els.mascotBubble.classList.remove('is-tip-swap');
      void els.mascotBubble.offsetWidth;
      els.mascotBubble.classList.add('is-tip-swap');
    }

    window.clearTimeout(state.mascotTipTimer);
    state.mascotTipTimer = window.setTimeout(function () {
      state.mascotTipUntil = 0;
      applyMascotBubbleText(state.lastMood, state.lastIsEmptyDb);
      if (els.mascotBubble) {
        els.mascotBubble.classList.remove('is-tip-swap');
        void els.mascotBubble.offsetWidth;
        els.mascotBubble.classList.add('is-tip-swap');
      }
    }, 8000);
  }

  function renderMascot(mood, isEmptyDb) {
    if (!els.mascotFigure) return;
    const visualKey = (mood === 'idle' && isEmptyDb) ? 'waiting' : mood;
    const meta = MASCOT_META[visualKey] || MASCOT_META.idle;
    state.lastMood = mood;
    state.lastIsEmptyDb = !!isEmptyDb;

    if (els.loadBadge) {
      els.loadBadge.textContent = meta.badge;
      els.loadBadge.className = 'load-badge state-' + (visualKey === 'waiting' ? 'idle' : visualKey);
    }

    // Jangan menimpa gelembung kalau user baru saja ketuk karakter untuk baca tips
    if (Date.now() >= state.mascotTipUntil) {
      applyMascotBubbleText(mood, isEmptyDb);
    }

    if (state.currentMascotState === visualKey) {
      return;
    }
    state.currentMascotState = visualKey;

    // Terapkan class mood agar animasi CSS sesuai pose + efek pop-in halus
    els.mascotFigure.className = 'mascot-figure mood-' + visualKey + ' is-entering';
    window.clearTimeout(els.mascotFigure._enterTimer);
    els.mascotFigure._enterTimer = window.setTimeout(function () {
      els.mascotFigure.classList.remove('is-entering');
    }, 360);

    if (state.missingMascotPngs[visualKey]) {
      els.mascotFigure.innerHTML = getMascotFallbackSvg(visualKey === 'waiting' ? 'idle' : visualKey);
      els.mascotFigure.appendChild(createMascotParticles(visualKey));
      return;
    }

    const img = document.createElement('img');
    img.src = meta.png;
    img.alt = meta.title;
    img.decoding = 'async';
    img.onerror = function () {
      state.missingMascotPngs[visualKey] = true;
      if (state.currentMascotState === visualKey) {
        els.mascotFigure.innerHTML = getMascotFallbackSvg(visualKey === 'waiting' ? 'idle' : visualKey);
        els.mascotFigure.appendChild(createMascotParticles(visualKey));
      }
    };
    els.mascotFigure.innerHTML = '';
    els.mascotFigure.appendChild(img);
    els.mascotFigure.appendChild(createMascotParticles(visualKey));
  }

  function computeMascotMood(data) {
    if (!data || !data.online) return 'idle';
    if (Array.isArray(data.anomalies) && data.anomalies.length > 0) return 'alert';
    const power = Number(data.latest && data.latest.power) || 0;
    if (power >= 1200) return 'alert';
    if (power >= 150) return 'active';
    return 'normal';
  }

  // =========================================================================
  // 2. Render Status, Anomali, 6 Metrik Realtime & 4 Kartu Biaya Rupiah
  // =========================================================================

  function renderConnectionStatus(online, lastUpdate) {
    state.isOnline = !!online;
    if (els.statusPill && els.statusText) {
      els.statusPill.classList.toggle('is-online', !!online);
      els.statusPill.classList.toggle('is-offline', !online);
      els.statusText.textContent = online ? 'Alat Terhubung' : 'Alat Terputus';
    }
    if (els.heroPollSub) {
      els.heroPollSub.textContent = online
        ? 'Pembaruan langsung tiap detik'
        : 'Menunggu alat terhubung (cek tiap 3 dtk)';
    }
    if (els.wavyDivider) {
      els.wavyDivider.classList.toggle('is-live', !!online);
    }
    if (els.lastUpdate) {
      els.lastUpdate.textContent = lastUpdate || '-';
    }
  }

  function renderAnomalyBanner(online, anomalies) {
    if (!els.anomalyBanner || !els.anomalyTitle || !els.anomalyBody) return;

    els.anomalyBanner.classList.remove('is-normal', 'is-warning', 'is-danger', 'is-offline');

    // Sembunyikan banner saat offline/normal agar Beranda tetap lega dan tenang
    if (!online || !Array.isArray(anomalies) || anomalies.length === 0) {
      els.anomalyBanner.classList.add('is-hidden');
      return;
    }

    els.anomalyBanner.classList.remove('is-hidden');

    const hasDanger = anomalies.some(function (a) {
      return a.level === 'danger';
    });

    els.anomalyBanner.classList.add(hasDanger ? 'is-danger' : 'is-warning');
    els.anomalyTitle.textContent = hasDanger
      ? 'Perhatian: Listrik Bermasalah'
      : 'Perhatian: Ada Gangguan Aliran';

    const list = document.createElement('ul');
    list.className = 'anomaly-list';
    anomalies.forEach(function (item) {
      const li = document.createElement('li');
      li.textContent = item.message || item.code || 'Ada gangguan aliran listrik';
      list.appendChild(li);
    });
    els.anomalyBody.innerHTML = '';
    els.anomalyBody.appendChild(list);

    els.anomalyIcon.innerHTML =
      '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>';
  }

  function setTag(el, text, kind) {
    if (!el) return;
    el.textContent = text;
    if (el.id === 'ov-health-pill') {
      el.className = 'health-dot-pill' + (kind ? ' ' + kind : '');
      return;
    }
    el.className = 'metric-tag' + (kind ? ' ' + kind : '');
  }

  function updatePowerMeter(power, mood, online) {
    if (!els.powerMeterFill) return;
    const visualMood = online ? mood : 'idle';
    const pct = online
      ? (power <= 1 ? 0 : Math.min(100, Math.max(6, Math.round((power / 1500) * 100))))
      : 0;

    els.powerMeterFill.style.width = pct + '%';
    els.powerMeterFill.className = 'power-meter-fill state-' + visualMood;

    if (els.powerTimerBox) {
      els.powerTimerBox.className = 'paper-stage power-stage state-' + visualMood;
    }

    if (els.powerMeterLabel) {
      if (!online) {
        els.powerMeterLabel.textContent = 'Menunggu aliran';
      } else if (power < 10) {
        els.powerMeterLabel.textContent = 'Standby / hampir mati';
      } else if (power < 150) {
        els.powerMeterLabel.textContent = 'Pemakaian ringan';
      } else if (power < 600) {
        els.powerMeterLabel.textContent = 'Pemakaian sedang';
      } else if (power < 1200) {
        els.powerMeterLabel.textContent = 'Pemakaian cukup besar';
      } else {
        els.powerMeterLabel.textContent = 'Pemakaian tinggi';
      }
    }
  }

  function renderRealtimeMetrics(latest, tariff, online, mood) {
    if (!latest) {
      updatePowerMeter(0, 'idle', false);
      return;
    }

    const voltage = Number(latest.voltage) || 0;
    const current = Number(latest.current) || 0;
    const power = Number(latest.power) || 0;
    const kwh = Number(latest.kwh) || 0;
    const frequency = Number(latest.frequency) || 0;
    const pf = Number(latest.pf) || 0;

    updatePowerMeter(power, mood || 'normal', online !== false);

    const animMs = state.isOnline ? 260 : 440;

    if (els.heroPower) {
      animateNumber(els.heroPower, power, function (v) {
        return formatDecimal(v, 1);
      }, animMs);
    }
    if (els.heroCostHour) {
      const estPerHour = (power / 1000) * (Number(tariff) || state.tariff);
      animateNumber(els.heroCostHour, estPerHour, formatRupiah, animMs);
    }

    renderOverviewDeviceSimulation(power, Number(tariff) || state.tariff);

    animateNumber(els.valVoltage, voltage, function (v) { return formatDecimal(v, 1); }, animMs);
    animateNumber(els.valCurrent, current, function (v) { return formatDecimal(v, 3); }, animMs);
    animateNumber(els.valPower, power, function (v) { return formatDecimal(v, 1); }, animMs);
    if (els.valKwh) els.valKwh.textContent = formatDecimal(kwh, 3);
    if (els.valFrequency) els.valFrequency.textContent = formatDecimal(frequency, 1);
    if (els.valPf) els.valPf.textContent = formatDecimal(pf, 2);
    if (els.valPfPct) els.valPfPct.textContent = '(' + Math.round(pf * 100) + '%)';

    // Status tag per parameter
    if (voltage === 0) {
      setTag(els.tagVoltage, 'Nol', '');
    } else if (voltage > 240) {
      setTag(els.tagVoltage, 'Tinggi', 'danger');
    } else if (voltage < 200) {
      setTag(els.tagVoltage, 'Rendah', voltage < 185 ? 'danger' : 'warn');
    } else {
      setTag(els.tagVoltage, 'Normal', 'ok');
    }

    setTag(els.tagCurrent, current < 0.05 ? 'Standby' : 'Mengalir', current < 0.05 ? '' : 'ok');

    if (power >= 1200) {
      setTag(els.tagPower, 'Tinggi', 'danger');
    } else if (power >= 450) {
      setTag(els.tagPower, 'Sedang', 'warn');
    } else {
      setTag(els.tagPower, 'Hemat', 'ok');
    }

    if (frequency === 0) {
      setTag(els.tagFrequency, '-', '');
    } else if (frequency < 49 || frequency > 51) {
      setTag(els.tagFrequency, 'Tidak Stabil', 'warn');
    } else {
      setTag(els.tagFrequency, 'Stabil', 'ok');
    }

    if (current > 0.05 && pf < 0.8) {
      setTag(els.tagPf, 'Kurang Efisien', 'warn');
    } else if (pf >= 0.9) {
      setTag(els.tagPf, 'Sangat Baik', 'ok');
    } else if (pf >= 0.8) {
      setTag(els.tagPf, 'Baik', 'ok');
    } else {
      setTag(els.tagPf, 'Standby', '');
    }
  }

  function renderOverviewDeviceSimulation(power, tariff) {
    const watts = Math.max(0, Number(power) || 0);
    const rate = Number(tariff) > 0 ? Number(tariff) : state.tariff;
    const hours = state.usageHours;
    const kwhDay = (watts / 1000) * hours;
    const costDay = kwhDay * rate;
    const costMonth = costDay * 30;
    const animMs = state.isOnline ? 260 : 420;

    animateNumber(els.ovCostToday, costDay, formatRupiah, animMs);
    if (els.ovKwhToday) {
      els.ovKwhToday.textContent = 'Dipakai ' + hours + ' jam/hari (' + formatDecimal(kwhDay, 3) + ' kWh)';
    }

    animateNumber(els.ovCostMonth, costMonth, formatRupiah, animMs);
    if (els.ovProjMonth) {
      els.ovProjMonth.textContent = 'Asumsi 30 hari • ' + hours + ' jam/hari';
    }
  }

  function syncUsageHoursUI() {
    document.querySelectorAll('[data-usage-hours]').forEach(function (btn) {
      const val = parseInt(btn.getAttribute('data-usage-hours') || '', 10);
      btn.classList.toggle('is-active', val === state.usageHours);
    });

    if (els.rankingCardSub) {
      els.rankingCardSub.textContent = 'Perkiraan biaya untuk pemakaian ' + state.usageHours + ' jam/hari';
    }

    document.querySelectorAll('[data-report-link]').forEach(function (link) {
      link.setAttribute('href', 'report.php?hours=' + encodeURIComponent(state.usageHours));
    });
  }

  function setUsageHours(hours) {
    const parsed = parseInt(hours, 10);
    if (ALLOWED_USAGE_HOURS.indexOf(parsed) === -1 || parsed === state.usageHours) {
      return;
    }
    state.usageHours = parsed;
    try {
      window.localStorage.setItem('se_usage_hours', String(parsed));
    } catch (err) {
      // Abaikan jika storage tidak tersedia
    }
    syncUsageHoursUI();
    const currentPower = state.lastData && state.lastData.latest ? state.lastData.latest.power : 0;
    renderOverviewDeviceSimulation(currentPower, state.tariff);
    renderOverviewSessionHighlight();
    renderRankingList(state.lastRanking);
  }

  function renderCosts(costs, tariff) {
    if (typeof tariff === 'number' && tariff > 0) {
      state.tariff = tariff;
      if (els.footerTariffText) {
        els.footerTariffText.textContent = 'Rp ' + formatDecimal(tariff, 2);
      }
      if (els.tariffInput && !state.tariffEditing) {
        els.tariffInput.value = tariff.toFixed(2);
      }
    }

    if (!costs) return;

    ['1h', '1d', '1w', '1m'].forEach(function (period) {
      const item = costs[period];
      if (!item) return;

      const kwhEl = document.getElementById('cost-kwh-' + period);
      const actualEl = document.getElementById('cost-actual-' + period);
      const projEl = document.getElementById('cost-proj-' + period);

      if (kwhEl) kwhEl.textContent = formatDecimal(item.kwh, 3) + ' kWh';
      if (actualEl) actualEl.textContent = formatRupiah(item.actual_cost);
      if (projEl) projEl.textContent = formatRupiah(item.projected_cost);
    });
  }

  function renderOverviewHealth(data) {
    if (!els.ovHealthStatus || !els.ovHealthDetail) return;

    const online = !!(data && data.online);
    const latest = (data && data.latest) ? data.latest : {};
    const anomalies = (data && Array.isArray(data.anomalies)) ? data.anomalies : [];
    const voltage = Number(latest.voltage) || 0;
    const pfPct = Math.round((Number(latest.pf) || 0) * 100);

    if (!online) {
      const isEmptyDb = !data || !data.last_update || data.last_update === '-';
      els.ovHealthStatus.textContent = isEmptyDb ? 'Belum Ada Data' : 'Terputus';
      setTag(els.ovHealthPill, isEmptyDb ? 'Kosong' : 'Offline', '');
      els.ovHealthDetail.textContent = isEmptyDb
        ? 'Nyalakan alat meteran listrik untuk mulai mencatat'
        : 'Catatan terakhir: ' + formatDecimal(voltage, 1) + ' V';
      return;
    }

    if (anomalies.length > 0) {
      const hasDanger = anomalies.some(function (a) { return a.level === 'danger'; });
      els.ovHealthStatus.textContent = hasDanger ? 'Bermasalah' : 'Kurang Stabil';
      setTag(els.ovHealthPill, hasDanger ? 'Bahaya' : 'Hati-hati', hasDanger ? 'danger' : 'warn');
      els.ovHealthDetail.textContent = anomalies[0].message || ('Tegangan ' + formatDecimal(voltage, 1) + ' V • Efisiensi ' + pfPct + '%');
      return;
    }

    els.ovHealthStatus.textContent = 'Aman';
    setTag(els.ovHealthPill, 'Stabil', 'ok');
    els.ovHealthDetail.textContent = 'Tegangan ' + formatDecimal(voltage, 1) + ' V • Efisiensi ' + pfPct + '%';
  }

  // =========================================================================
  // 3. Grafik Chart.js (Bar kWh / Line Watt + Tooltip Rupiah)
  // =========================================================================

  const RANGE_SUBTITLES = {
    'live': 'langsung per 5 detik (5 menit terakhir)',
    '1h': 'tiap 2 menit (1 jam terakhir)',
    '1d': 'tiap jam (24 jam terakhir)',
    '1w': 'tiap hari (7 hari terakhir)',
    '1m': 'tiap hari (30 hari terakhir)',
  };

  function updateChartSubtitle() {
    if (!els.chartSubtitle) return;
    const prefix = state.metric === 'kwh' ? 'Pemakaian listrik (kWh)' : 'Rata-rata daya (Watt)';
    els.chartSubtitle.textContent = prefix + ' ' + (RANGE_SUBTITLES[state.range] || '');
  }

  function renderChart(chartPayload) {
    updateChartSubtitle();

    if (state.activeView !== 'grafik') {
      return;
    }

    const labels = (chartPayload && Array.isArray(chartPayload.labels)) ? chartPayload.labels : [];
    const values = (chartPayload && Array.isArray(chartPayload[state.metric])) ? chartPayload[state.metric] : [];

    if (els.chartEmptyNote) {
      const isEmpty = labels.length === 0;
      const textTarget = els.chartEmptyText || els.chartEmptyNote;
      els.chartEmptyNote.classList.toggle('is-visible', isEmpty);
      if (!window.Chart && !isEmpty) {
        textTarget.textContent = 'Library Chart.js tidak ditemukan.';
        els.chartEmptyNote.classList.add('is-visible');
        return;
      } else {
        textTarget.textContent = state.range === 'live'
          ? 'Belum ada data masuk dalam 5 menit terakhir.'
          : 'Belum ada data di rentang waktu ini.';
      }
    }

    if (!window.Chart || !els.chartCanvas) return;

    const desiredType = state.metric === 'kwh' ? 'bar' : 'line';
    const isKwh = state.metric === 'kwh';

    const datasetConfig = isKwh
      ? {
        label: 'Energi (kWh)',
        data: values,
        backgroundColor: 'rgba(82, 114, 140, 0.78)',
        hoverBackgroundColor: '#3F5B72',
        borderColor: '#52728C',
        borderWidth: 1,
        borderRadius: 6,
        maxBarThickness: 34,
      }
      : {
        label: 'Daya Rata-rata (W)',
        data: values,
        borderColor: '#52728C',
        backgroundColor: 'rgba(155, 196, 226, 0.35)',
        borderWidth: 2.5,
        fill: true,
        tension: 0.32,
        pointRadius: labels.length > 25 ? 2 : 3.5,
        pointHoverRadius: 5,
        pointBackgroundColor: '#FFFDF7',
        pointBorderColor: '#52728C',
        pointBorderWidth: 2,
      };

    // Jika tipe grafik berubah (bar <-> line), recreate instance agar animasi & style bersih
    if (state.chart && state.chartType !== desiredType) {
      state.chart.destroy();
      state.chart = null;
    }

    if (!state.chart) {
      state.chartType = desiredType;
      state.chart = new window.Chart(els.chartCanvas.getContext('2d'), {
        type: desiredType,
        data: {
          labels: labels,
          datasets: [datasetConfig],
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          interaction: {
            mode: 'index',
            intersect: false,
          },
          plugins: {
            legend: { display: false },
            tooltip: {
              backgroundColor: '#14171A',
              titleColor: '#FAF7EB',
              bodyColor: '#FAF7EB',
              padding: 11,
              cornerRadius: 10,
              displayColors: false,
              callbacks: {
                label: function (ctx) {
                  const val = Number(ctx.parsed.y) || 0;
                  if (state.metric === 'kwh') {
                    const cost = val * state.tariff;
                    return [
                      'Energi: ' + formatDecimal(val, 3) + ' kWh',
                      'Biaya: ' + formatRupiah(cost),
                    ];
                  }
                  const costHour = (val / 1000) * state.tariff;
                  return [
                    'Daya: ' + formatDecimal(val, 1) + ' W',
                    'Perkiraan biaya: ' + formatRupiah(costHour) + ' / jam',
                  ];
                },
              },
            },
          },
          scales: {
            x: {
              grid: { display: false },
              ticks: {
                color: '#5C6B78',
                font: { size: 11, weight: '600' },
                maxRotation: 0,
                autoSkip: true,
                maxTicksLimit: 10,
              },
            },
            y: {
              beginAtZero: true,
              grid: {
                color: 'rgba(203, 216, 226, 0.55)',
              },
              ticks: {
                color: '#5C6B78',
                font: { size: 11, weight: '600' },
                callback: function (value) {
                  return state.metric === 'kwh'
                    ? formatDecimal(value, 2) + ' kWh'
                    : fmtInt.format(value) + ' W';
                },
              },
            },
          },
        },
      });
    } else {
      state.chart.data.labels = labels;
      state.chart.data.datasets[0].data = values;
      state.chart.update('none');
    }
  }

  // =========================================================================
  // 4. Fetch API (Relative Paths Only) & Tariff Update
  // =========================================================================

  async function fetchStats() {
    if (state.isFetching) return;
    state.isFetching = true;

    try {
      const url = APP_CONFIG.API_BASE + 'stats.php?range=' + encodeURIComponent(state.range);
      const res = await fetch(url, { cache: 'no-store' });

      if (res.status === 401) {
        window.location.href = 'login.php';
        return;
      }

      if (!res.ok) {
        throw new Error('HTTP ' + res.status);
      }

      const data = await res.json();
      state.lastData = data;

      const isEmptyDb = !data.online && (!data.last_update || data.last_update === '-');
      const mood = computeMascotMood(data);
      renderConnectionStatus(data.online, data.last_update);
      renderAnomalyBanner(data.online, data.anomalies, data.last_update);
      renderCosts(data.costs, data.tariff);
      renderRealtimeMetrics(data.latest, data.tariff, data.online, mood);
      renderOverviewHealth(data);
      renderMascot(mood, isEmptyDb);
      renderChart(data.chart);
    } catch (err) {
      renderConnectionStatus(false, state.lastData ? state.lastData.last_update : '-');
      updatePowerMeter(0, 'idle', false);
      renderOverviewHealth({ online: false, latest: state.lastData ? state.lastData.latest : null, anomalies: [] });
      renderMascot('idle');
    } finally {
      state.isFetching = false;
    }
  }

  function showTariffFeedback(message, isError) {
    if (!els.tariffFeedback) return;
    els.tariffFeedback.textContent = message;
    els.tariffFeedback.classList.toggle('is-error', !!isError);
    window.clearTimeout(els.tariffFeedback._timer);
    els.tariffFeedback._timer = window.setTimeout(function () {
      els.tariffFeedback.textContent = '';
    }, 3500);
  }

  async function handleTariffSubmit(event) {
    event.preventDefault();
    if (!els.tariffInput) return;

    const raw = parseFloat(els.tariffInput.value);
    if (!Number.isFinite(raw) || raw <= 0 || raw > 100000) {
      showTariffFeedback('Tarif tidak valid', true);
      return;
    }

    if (els.tariffSubmit) els.tariffSubmit.disabled = true;
    try {
      const res = await fetch(APP_CONFIG.API_BASE + 'settings.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': APP_CONFIG.CSRF_TOKEN,
        },
        body: JSON.stringify({ tariff: raw }),
      });

      if (res.status === 401) {
        window.location.href = 'login.php';
        return;
      }

      const data = await res.json();
      if (!res.ok || data.status !== 'ok') {
        showTariffFeedback(data.message || 'Gagal menyimpan', true);
        return;
      }

      state.tariff = Number(data.tariff) || raw;
      state.tariffEditing = false;
      showTariffFeedback('Tersimpan!', false);
      await Promise.all([fetchStats(), fetchSessions()]);
    } catch (err) {
      showTariffFeedback('Koneksi gagal', true);
    } finally {
      if (els.tariffSubmit) els.tariffSubmit.disabled = false;
    }
  }

  // =========================================================================
  // 4B. Sesi Perangkat & Ranking Perangkat Paling Boros (api/sessions.php)
  // =========================================================================

  function formatStopwatch(totalSeconds) {
    const sec = Math.max(0, Math.floor(Number(totalSeconds) || 0));
    const h = Math.floor(sec / 3600);
    const m = Math.floor((sec % 3600) / 60);
    const s = sec % 60;
    return [h, m, s]
      .map(function (n) {
        return String(n).padStart(2, '0');
      })
      .join(':');
  }

  function formatDurationShort(totalSeconds) {
    const sec = Math.max(0, Math.floor(Number(totalSeconds) || 0));
    const h = Math.floor(sec / 3600);
    const m = Math.floor((sec % 3600) / 60);
    const s = sec % 60;
    if (h > 0) return h + 'j ' + m + 'm';
    if (m > 0) return m + 'm ' + s + 'd';
    return s + ' dtk';
  }

  function showSessionFeedback(message, isError) {
    if (!els.sessionFeedback) return;
    els.sessionFeedback.textContent = message;
    els.sessionFeedback.className = 'session-feedback is-visible ' + (isError ? 'is-error' : 'is-success');
    window.clearTimeout(els.sessionFeedback._timer);
    els.sessionFeedback._timer = window.setTimeout(function () {
      els.sessionFeedback.className = 'session-feedback';
      els.sessionFeedback.textContent = '';
    }, 4000);
  }

  function stopSessionTicker() {
    if (state.sessionTickTimer) {
      window.clearInterval(state.sessionTickTimer);
      state.sessionTickTimer = null;
    }
  }

  function updateStopwatchDisplay() {
    if (!state.activeSession) return;
    const delta = Math.max(0, Math.floor((Date.now() - state.sessionSyncAtMs) / 1000));
    const formatted = formatStopwatch(state.sessionBaseElapsed + delta);
    if (els.liveSessionTimer) els.liveSessionTimer.textContent = formatted;
    if (els.ovSessionTimer) els.ovSessionTimer.textContent = formatted;
  }

  // Stiker ilustrasi datar bergaya Loop untuk tiap jenis alat rumah tangga
  function getDeviceStickerSvg(deviceName) {
    const n = String(deviceName || '').toLowerCase();

    if (n.indexOf('teko') !== -1 || n.indexOf('ketel') !== -1 || n.indexOf('kettle') !== -1 || n.indexOf('dispenser') !== -1) {
      return '<svg viewBox="0 0 40 40" fill="none"><path d="M11 16h14l2 14a3 3 0 0 1-3 3H12a3 3 0 0 1-3-3l2-14Z" fill="#E5F1FA" stroke="#52728C" stroke-width="2.4" stroke-linejoin="round"/><path d="M25 18h4a3 3 0 0 1 0 6h-3" stroke="#52728C" stroke-width="2.4" stroke-linecap="round"/><path d="M13 13h10" stroke="#52728C" stroke-width="2.4" stroke-linecap="round"/><path d="M15 9c0-2 2-2 2-4M20 9c0-2 2-2 2-4" stroke="#9BC4E2" stroke-width="2.2" stroke-linecap="round"/></svg>';
    }
    if (n.indexOf('hair') !== -1 || n.indexOf('dryer') !== -1 || n.indexOf('pengering') !== -1) {
      return '<svg viewBox="0 0 40 40" fill="none"><path d="M9 17a7 7 0 0 1 7-7h9l6 3v8l-6 3h-9a7 7 0 0 1-7-7Z" fill="#FCE7E7" stroke="#52728C" stroke-width="2.4" stroke-linejoin="round"/><path d="M16 24l-2 9h5l2-9" fill="#9BC4E2" stroke="#52728C" stroke-width="2.4" stroke-linejoin="round"/><path d="M33 14h3M33 18h4M33 22h3" stroke="#D4882A" stroke-width="2.2" stroke-linecap="round"/></svg>';
    }
    if (n.indexOf('setrika') !== -1 || n.indexOf('iron') !== -1) {
      return '<svg viewBox="0 0 40 40" fill="none"><path d="M8 27h24l-3-10H15c-4 0-7 4-7 10Z" fill="#E5F1FA" stroke="#52728C" stroke-width="2.4" stroke-linejoin="round"/><path d="M16 17v-3a3 3 0 0 1 3-3h8" stroke="#52728C" stroke-width="2.4" stroke-linecap="round"/><path d="M11 31h18" stroke="#D4882A" stroke-width="2.4" stroke-linecap="round"/></svg>';
    }
    if (n.indexOf('laptop') !== -1 || n.indexOf('pc') !== -1 || n.indexOf('komputer') !== -1 || n.indexOf('charger') !== -1 || n.indexOf('hp') !== -1) {
      return '<svg viewBox="0 0 40 40" fill="none"><rect x="9" y="10" width="22" height="15" rx="3" fill="#E5F1FA" stroke="#52728C" stroke-width="2.4"/><path d="M6 28h28" stroke="#52728C" stroke-width="2.8" stroke-linecap="round"/><path d="M19 15l-2 4h3l-1 3" stroke="#3B8A68" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    }
    if (n.indexOf('kipas') !== -1 || n.indexOf('fan') !== -1 || n.indexOf('ac') !== -1) {
      return '<svg viewBox="0 0 40 40" fill="none"><circle cx="20" cy="17" r="9.5" fill="#E2F3EB" stroke="#52728C" stroke-width="2.4"/><circle cx="20" cy="17" r="2.5" fill="#52728C"/><path d="M20 14.5c0-3 3-4.5 4.5-2.5M22.5 17c3 0 4.5 3 2.5 4.5M17.5 17c-3 0-4.5-3-2.5-4.5" stroke="#52728C" stroke-width="2" stroke-linecap="round"/><path d="M20 26.5V32M14 32h12" stroke="#52728C" stroke-width="2.4" stroke-linecap="round"/></svg>';
    }
    if (n.indexOf('kulkas') !== -1 || n.indexOf('fridge') !== -1 || n.indexOf('freezer') !== -1) {
      return '<svg viewBox="0 0 40 40" fill="none"><rect x="11" y="7" width="18" height="26" rx="4" fill="#E5F1FA" stroke="#52728C" stroke-width="2.4"/><line x1="11" y1="18" x2="29" y2="18" stroke="#52728C" stroke-width="2.2"/><line x1="15" y1="12" x2="15" y2="15" stroke="#52728C" stroke-width="2.4" stroke-linecap="round"/><line x1="15" y1="22" x2="15" y2="27" stroke="#52728C" stroke-width="2.4" stroke-linecap="round"/></svg>';
    }
    if (n.indexOf('rice') !== -1 || n.indexOf('magic') !== -1 || n.indexOf('cooker') !== -1) {
      return '<svg viewBox="0 0 40 40" fill="none"><rect x="10" y="15" width="20" height="16" rx="5" fill="#FDF1DC" stroke="#52728C" stroke-width="2.4"/><path d="M13 15a7 7 0 0 1 14 0" fill="#E5F1FA" stroke="#52728C" stroke-width="2.4"/><circle cx="20" cy="24" r="2.2" fill="#D4882A"/></svg>';
    }
    // Default stiker colokan listrik lucu
    return '<svg viewBox="0 0 40 40" fill="none"><path d="M16 9v6M24 9v6" stroke="#52728C" stroke-width="2.5" stroke-linecap="round"/><path d="M12 15h16v6a8 8 0 0 1-16 0v-6Z" fill="#E5F1FA" stroke="#52728C" stroke-width="2.4" stroke-linejoin="round"/><path d="M20 29v4" stroke="#52728C" stroke-width="2.5" stroke-linecap="round"/></svg>';
  }

  function hydratePresetStickers() {
    document.querySelectorAll('[data-device-art]').forEach(function (el) {
      el.innerHTML = getDeviceStickerSvg(el.getAttribute('data-device-art'));
    });
  }

  function renderOverviewSessionHighlight() {
    // Sinkronkan titik merah indikator rekaman di menu Desktop & Mobile FAB
    document.querySelectorAll('[data-session-rec-dot]').forEach(function (dot) {
      dot.classList.toggle('is-hidden', !state.activeSession);
    });
  }

  function startSessionTicker() {
    stopSessionTicker();
    updateStopwatchDisplay();
    state.sessionTickTimer = window.setInterval(updateStopwatchDisplay, 1000);
  }

  function renderActiveSession(activeSession, totalCompleted) {
    state.activeSession = activeSession || null;

    if (els.sessionActiveBox) {
      els.sessionActiveBox.classList.toggle('is-recording-active', !!activeSession);
    }

    if (els.sessionCountBadge) {
      if (activeSession) {
        els.sessionCountBadge.textContent = 'Mencatat';
        els.sessionCountBadge.classList.add('is-recording');
      } else {
        els.sessionCountBadge.textContent = totalCompleted + ' Alat';
        els.sessionCountBadge.classList.remove('is-recording');
      }
    }

    if (!activeSession) {
      stopSessionTicker();
      if (els.sessionStartView) els.sessionStartView.classList.remove('is-hidden');
      if (els.sessionLiveView) els.sessionLiveView.classList.add('is-hidden');
      return;
    }

    if (els.sessionStartView) els.sessionStartView.classList.add('is-hidden');
    if (els.sessionLiveView) els.sessionLiveView.classList.remove('is-hidden');

    if (els.liveSessionName) els.liveSessionName.textContent = activeSession.device_name || '-';
    if (els.liveSessionNotes) {
      const notesText = (activeSession.notes || '').trim();
      els.liveSessionNotes.textContent = notesText;
      els.liveSessionNotes.classList.toggle('is-hidden', notesText === '');
    }
    if (els.liveSessionAvgPower) {
      els.liveSessionAvgPower.textContent = formatDecimal(activeSession.current_avg_power, 1) + ' W';
    }
    if (els.liveSessionPeakPower) {
      els.liveSessionPeakPower.textContent = formatDecimal(activeSession.current_peak_power, 1) + ' W';
    }
    if (els.liveSessionCost1h) {
      els.liveSessionCost1h.textContent = formatRupiah(activeSession.current_est_cost_1h);
    }

    state.sessionBaseElapsed = Math.max(0, Number(activeSession.elapsed_seconds) || 0);
    state.sessionSyncAtMs = Date.now();
    startSessionTicker();
  }

  function renderRankingList(ranking) {
    if (!els.sessionRankingList) return;

    const sig = Array.isArray(ranking)
      ? [
        'h:' + state.usageHours,
        't:' + Math.round(state.tariff * 100),
        ranking.map(function (r) {
          return [r.id, r.device_name, Math.round((Number(r.avg_power) || 0) * 10)].join(':');
        }).join('|'),
      ].join('#')
      : 'empty';

    if (sig === state.lastRankingSig && els.sessionRankingList.children.length > 0) {
      return;
    }
    state.lastRankingSig = sig;
    els.sessionRankingList.innerHTML = '';

    if (!Array.isArray(ranking) || ranking.length === 0) {
      const empty = document.createElement('div');
      empty.className = 'ranking-empty';
      const emptyImg = document.createElement('img');
      emptyImg.src = 'assets/img/mascot-waiting.png';
      emptyImg.alt = '';
      emptyImg.className = 'empty-state-mascot';
      emptyImg.setAttribute('aria-hidden', 'true');
      emptyImg.loading = 'lazy';
      const emptyP = document.createElement('p');
      emptyP.textContent = 'Belum ada alat yang dicatat. Mulai catat alat pertama untuk melihat perkiraan biayanya.';
      empty.appendChild(emptyImg);
      empty.appendChild(emptyP);
      els.sessionRankingList.appendChild(empty);
      return;
    }

    const maxPower = Math.max(
      1,
      Number(ranking[0] && ranking[0].avg_power) || 1
    );

    ranking.forEach(function (item, idx) {
      const rank = idx + 1;
      const isTop = rank === 1;

      const card = document.createElement('article');
      card.className = 'ranking-item' + (isTop ? ' is-top-rank' : '');

      // Top row: appliance sticker + rank pill + device name + delete button
      const topRow = document.createElement('div');
      topRow.className = 'ranking-item-top';

      const lead = document.createElement('div');
      lead.className = 'ranking-lead';

      const sticker = document.createElement('span');
      sticker.className = 'ranking-sticker';
      sticker.setAttribute('aria-hidden', 'true');
      sticker.innerHTML = getDeviceStickerSvg(item.device_name);
      lead.appendChild(sticker);

      const titleGroup = document.createElement('div');
      titleGroup.className = 'ranking-title-group';

      const badgeRow = document.createElement('div');
      badgeRow.className = 'ranking-badge-row';

      const rankPill = document.createElement('span');
      rankPill.className = 'rank-pill' + (isTop ? ' is-top' : '');
      rankPill.textContent = isTop ? '#1 Paling Boros' : '#' + rank;
      badgeRow.appendChild(rankPill);

      const devName = document.createElement('span');
      devName.className = 'ranking-device-name';
      devName.textContent = item.device_name || 'Perangkat';
      badgeRow.appendChild(devName);

      titleGroup.appendChild(badgeRow);

      const meta = document.createElement('div');
      meta.className = 'ranking-meta tabular';
      const metaParts = [
        formatDecimal(item.avg_power, 1) + ' W',
        'PF ' + formatDecimal(item.avg_pf, 2),
        'Durasi ' + formatDurationShort(item.duration_seconds),
      ];
      if (item.notes && String(item.notes).trim() !== '') {
        metaParts.push(String(item.notes).trim());
      }
      meta.textContent = metaParts.join(' • ');
      titleGroup.appendChild(meta);

      lead.appendChild(titleGroup);

      const delBtn = document.createElement('button');
      delBtn.type = 'button';
      delBtn.className = 'ranking-del-btn';
      delBtn.title = 'Hapus sesi ' + (item.device_name || '');
      delBtn.setAttribute('aria-label', 'Hapus sesi ' + (item.device_name || ''));
      delBtn.innerHTML =
        '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>';
      delBtn.addEventListener('click', function () {
        handleDeleteSession(item.id, item.device_name);
      });

      topRow.appendChild(lead);
      topRow.appendChild(delBtn);
      card.appendChild(topRow);

      // Relative wattage comparison bar (smooth grow-in)
      const barTrack = document.createElement('div');
      barTrack.className = 'ranking-bar-track';
      const barFill = document.createElement('div');
      barFill.className = 'ranking-bar-fill';
      const pct = Math.min(100, Math.max(4, Math.round(((Number(item.avg_power) || 0) / maxPower) * 100)));
      if (prefersReducedMotion) {
        barFill.style.width = pct + '%';
      } else {
        barFill.style.width = '0%';
        window.requestAnimationFrame(function () {
          window.requestAnimationFrame(function () {
            barFill.style.width = pct + '%';
          });
        });
      }
      barTrack.appendChild(barFill);
      card.appendChild(barTrack);

      // 3 Rupiah cost cells: /Jam, /Hari (sesuai simulasi), /Bulan (30 hari)
      const costsRow = document.createElement('div');
      costsRow.className = 'ranking-costs tabular';

      const avgW = Number(item.avg_power) || 0;
      const cost1h = (avgW / 1000) * state.tariff;
      const costDay = cost1h * state.usageHours;
      const costMonth = costDay * 30;

      const costItems = [
        { label: 'Per Jam', val: formatRupiah(cost1h), cls: '' },
        { label: 'Per Hari (' + state.usageHours + 'j)', val: formatRupiah(costDay), cls: '' },
        { label: 'Per Bulan (' + state.usageHours + 'j/hr)', val: formatRupiah(costMonth), cls: ' is-month' },
      ];

      costItems.forEach(function (c) {
        const cell = document.createElement('div');
        cell.className = 'ranking-cost-cell' + c.cls;
        const lbl = document.createElement('span');
        lbl.textContent = c.label;
        const val = document.createElement('strong');
        val.textContent = c.val;
        cell.appendChild(lbl);
        cell.appendChild(val);
        costsRow.appendChild(cell);
      });

      card.appendChild(costsRow);
      els.sessionRankingList.appendChild(card);
    });
  }

  async function fetchSessions() {
    if (state.isFetchingSessions) return;
    state.isFetchingSessions = true;

    try {
      const res = await fetch(APP_CONFIG.API_BASE + 'sessions.php', { cache: 'no-store' });
      if (res.status === 401) {
        window.location.href = 'login.php';
        return;
      }
      if (!res.ok) {
        throw new Error('HTTP ' + res.status);
      }
      const data = await res.json();
      const ranking = Array.isArray(data.ranking) ? data.ranking : [];
      state.lastRanking = ranking;
      renderActiveSession(data.active_session, ranking.length);
      renderRankingList(ranking);
      renderOverviewSessionHighlight();
    } catch (err) {
      if (els.sessionRankingList && els.sessionRankingList.children.length === 0) {
        const empty = document.createElement('div');
        empty.className = 'ranking-empty';
        empty.textContent = 'Gagal memuat data sesi perangkat.';
        els.sessionRankingList.appendChild(empty);
      }
    } finally {
      state.isFetchingSessions = false;
    }
  }

  async function handleStartSession(event) {
    event.preventDefault();
    if (!els.sessionDeviceInput) return;

    const deviceName = els.sessionDeviceInput.value.trim();
    const notes = els.sessionNotesInput ? els.sessionNotesInput.value.trim() : '';

    if (!deviceName) {
      showSessionFeedback('Nama perangkat wajib diisi.', true);
      els.sessionDeviceInput.focus();
      return;
    }

    if (els.sessionStartBtn) els.sessionStartBtn.disabled = true;
    try {
      const res = await fetch(APP_CONFIG.API_BASE + 'sessions.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': APP_CONFIG.CSRF_TOKEN,
        },
        body: JSON.stringify({
          action: 'start',
          device_name: deviceName,
          notes: notes,
        }),
      });

      if (res.status === 401) {
        window.location.href = 'login.php';
        return;
      }

      const data = await res.json();
      if (!res.ok || data.status !== 'ok') {
        showSessionFeedback(data.message || 'Gagal memulai sesi.', true);
        return;
      }

      els.sessionDeviceInput.value = '';
      if (els.sessionNotesInput) els.sessionNotesInput.value = '';
      showSessionFeedback('Mulai mencatat "' + deviceName + '". Nyalakan alatnya sekarang.', false);
      await fetchSessions();
      pollCycle();
    } catch (err) {
      showSessionFeedback('Gagal terhubung ke server sesi.', true);
    } finally {
      if (els.sessionStartBtn) els.sessionStartBtn.disabled = false;
    }
  }

  async function handleStopSession() {
    if (!state.activeSession) return;
    if (els.sessionStopBtn) els.sessionStopBtn.disabled = true;

    try {
      const res = await fetch(APP_CONFIG.API_BASE + 'sessions.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': APP_CONFIG.CSRF_TOKEN,
        },
        body: JSON.stringify({
          action: 'stop',
          id: state.activeSession.id,
        }),
      });

      if (res.status === 401) {
        window.location.href = 'login.php';
        return;
      }

      const data = await res.json();
      if (!res.ok || data.status !== 'ok') {
        showSessionFeedback(data.message || 'Gagal menghentikan sesi.', true);
        return;
      }

      const saved = data.session || {};
      showSessionFeedback(
        '"' + (saved.device_name || 'Alat') + '" tersimpan (' + formatDecimal(saved.avg_power, 1) + ' W • ' + formatRupiah(saved.est_cost_1h) + '/jam).',
        false
      );
      await fetchSessions();
    } catch (err) {
      showSessionFeedback('Gagal menyimpan sesi ke server.', true);
    } finally {
      if (els.sessionStopBtn) els.sessionStopBtn.disabled = false;
    }
  }

  async function handleDeleteSession(id, deviceName) {
    const label = deviceName ? '"' + deviceName + '"' : 'ini';
    if (!window.confirm('Hapus riwayat sesi ' + label + ' dari daftar peringkat?')) {
      return;
    }

    try {
      const res = await fetch(APP_CONFIG.API_BASE + 'sessions.php?id=' + encodeURIComponent(id), {
        method: 'DELETE',
        headers: {
          'X-CSRF-Token': APP_CONFIG.CSRF_TOKEN,
        },
      });

      if (res.status === 401) {
        window.location.href = 'login.php';
        return;
      }

      const data = await res.json();
      if (!res.ok || data.status !== 'ok') {
        showSessionFeedback(data.message || 'Gagal menghapus sesi.', true);
        return;
      }

      showSessionFeedback('Riwayat sesi ' + label + ' berhasil dihapus.', false);
      await fetchSessions();
    } catch (err) {
      showSessionFeedback('Koneksi gagal saat menghapus sesi.', true);
    }
  }

  // =========================================================================
  // 4C. Pengaturan Database, Ganti Password Admin & Reset Data Total
  // =========================================================================

  function showSettingsFeedback(el, message, isError) {
    if (!el) return;
    el.textContent = message;
    el.className = 'settings-feedback is-visible ' + (isError ? 'is-error' : 'is-success');
  }

  function clearSettingsFeedback(el) {
    if (!el) return;
    el.textContent = '';
    el.className = 'settings-feedback';
  }

  async function fetchDbStatus() {
    if (!APP_CONFIG.IS_CLOUD || !els.dbReadingsCount) return;

    if (els.dbRefreshBtn) els.dbRefreshBtn.disabled = true;
    try {
      const res = await fetch(APP_CONFIG.API_BASE + 'reset.php', { cache: 'no-store' });
      if (res.status === 401) {
        window.location.href = 'login.php';
        return;
      }
      if (!res.ok) {
        throw new Error('HTTP ' + res.status);
      }

      const data = await res.json();
      const readings = Number(data.readings_count) || 0;
      const sessions = Number(data.sessions_count) || 0;
      const activeSessions = Number(data.active_sessions_count) || 0;
      const sizeKb = Number(data.db_size_kb) || 0;

      els.dbReadingsCount.textContent = fmtInt.format(readings) + ' data';
      if (els.dbStatusNote) {
        els.dbStatusNote.textContent =
          readings === 0 && sessions === 0
            ? 'Kosong dan siap dipakai'
            : 'Ada catatan tersimpan';
      }
      if (els.dbSessionsCount) {
        els.dbSessionsCount.textContent = fmtInt.format(sessions) + ' alat';
      }
      if (els.dbActiveSessions) {
        els.dbActiveSessions.textContent = activeSessions + ' sedang dicatat';
      }
      if (els.dbSizeText) {
        els.dbSizeText.textContent = formatDecimal(sizeKb, 1) + ' KB';
      }
      if (els.dbLastUpdate) {
        els.dbLastUpdate.textContent = data.last_update && data.last_update !== '-' ? data.last_update : 'Belum ada data';
      }
      if (els.dbAdminUser && data.admin_username) {
        els.dbAdminUser.textContent = data.admin_username;
      }
    } catch (err) {
      if (els.dbStatusNote) {
        els.dbStatusNote.textContent = 'Gagal memuat status database';
      }
    } finally {
      if (els.dbRefreshBtn) els.dbRefreshBtn.disabled = false;
    }
  }

  async function handleAccountSubmit(event) {
    event.preventDefault();
    if (!els.accCurrentPassword || !els.accNewPassword || !els.accConfirmPassword) return;

    const newUsername = els.accNewUsername ? els.accNewUsername.value.trim() : '';
    const currentPassword = els.accCurrentPassword.value;
    const newPassword = els.accNewPassword.value;
    const confirmPassword = els.accConfirmPassword.value;

    if (newPassword.length < 6) {
      showSettingsFeedback(els.accountFeedback, 'Password baru minimal 6 karakter.', true);
      return;
    }
    if (newPassword !== confirmPassword) {
      showSettingsFeedback(els.accountFeedback, 'Konfirmasi password baru tidak cocok.', true);
      return;
    }

    if (els.accountSubmitBtn) els.accountSubmitBtn.disabled = true;
    clearSettingsFeedback(els.accountFeedback);

    try {
      const res = await fetch(APP_CONFIG.API_BASE + 'account.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': APP_CONFIG.CSRF_TOKEN,
        },
        body: JSON.stringify({
          new_username: newUsername,
          current_password: currentPassword,
          new_password: newPassword,
          confirm_password: confirmPassword,
        }),
      });

      if (res.status === 401) {
        window.location.href = 'login.php';
        return;
      }

      const data = await res.json();
      if (!res.ok || data.status !== 'ok') {
        showSettingsFeedback(els.accountFeedback, data.message || 'Gagal menyimpan perubahan akun.', true);
        return;
      }

      if (els.accountForm) els.accountForm.reset();
      if (data.username) {
        if (els.dbAdminUser) els.dbAdminUser.textContent = data.username;
        if (els.accNewUsername) els.accNewUsername.placeholder = 'Saat ini: ' + data.username;
        if (els.headerLogoutBtn) els.headerLogoutBtn.title = 'Keluar (' + data.username + ')';
      }
      showSettingsFeedback(
        els.accountFeedback,
        'Password berhasil diganti. Gunakan password baru saat masuk nanti.',
        false
      );
    } catch (err) {
      showSettingsFeedback(els.accountFeedback, 'Koneksi gagal saat menyimpan perubahan.', true);
    } finally {
      if (els.accountSubmitBtn) els.accountSubmitBtn.disabled = false;
    }
  }

  function syncResetButtonState() {
    if (!els.resetConfirmInput || !els.resetSubmitBtn) return;
    const isMatch = els.resetConfirmInput.value.trim().toUpperCase() === 'RESET';
    els.resetSubmitBtn.disabled = !isMatch;
  }

  async function handleResetDatabase(event) {
    event.preventDefault();
    if (!els.resetConfirmInput) return;

    const confirmText = els.resetConfirmInput.value.trim().toUpperCase();
    if (confirmText !== 'RESET') {
      showSettingsFeedback(els.resetFeedback, 'Ketik kata RESET terlebih dahulu untuk melanjutkan.', true);
      return;
    }

    if (!window.confirm('Yakin ingin menghapus semua catatan listrik dan riwayat cek alat? Data yang dihapus tidak bisa dikembalikan.')) {
      return;
    }

    const resetTariff = !!(els.resetTariffCheckbox && els.resetTariffCheckbox.checked);
    if (els.resetSubmitBtn) els.resetSubmitBtn.disabled = true;
    clearSettingsFeedback(els.resetFeedback);

    try {
      const res = await fetch(APP_CONFIG.API_BASE + 'reset.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': APP_CONFIG.CSRF_TOKEN,
        },
        body: JSON.stringify({
          confirm: 'RESET',
          reset_tariff: resetTariff,
        }),
      });

      if (res.status === 401) {
        window.location.href = 'login.php';
        return;
      }

      const data = await res.json();
      if (!res.ok || data.status !== 'ok') {
        showSettingsFeedback(els.resetFeedback, data.message || 'Gagal mengosongkan database.', true);
        return;
      }

      const summary = data.summary || {};
      const delR = fmtInt.format(Number(summary.deleted_readings) || 0);
      const delS = fmtInt.format(Number(summary.deleted_sessions) || 0);

      if (els.resetDbForm) els.resetDbForm.reset();
      syncResetButtonState();
      showSettingsFeedback(
        els.resetFeedback,
        'Semua data sudah dihapus (' + delR + ' catatan listrik & ' + delS + ' riwayat alat). Sekarang sudah bersih dan siap dipakai dari awal.',
        false
      );

      await Promise.all([fetchDbStatus(), fetchStats(), fetchSessions()]);
    } catch (err) {
      showSettingsFeedback(els.resetFeedback, 'Koneksi gagal saat mereset database.', true);
    } finally {
      syncResetButtonState();
    }
  }

  // =========================================================================
  // 5. Router 3 Menu (Pantau & Cek / Grafik / Panduan) + Drawer Pengaturan
  // =========================================================================

  const VALID_VIEWS = ['ringkasan', 'grafik', 'panduan'];

  function openSettingsDrawer(focusSection) {
    if (!els.settingsDrawer || !els.settingsBackdrop) return;
    els.settingsBackdrop.classList.remove('is-hidden');
    els.settingsDrawer.classList.remove('is-hidden');
    document.body.classList.add('is-drawer-open');
    fetchDbStatus();
    if (focusSection === 'tariff' && els.tariffInput) {
      window.setTimeout(function () {
        els.tariffInput.focus();
        els.tariffInput.select();
      }, 240);
    }
  }

  function closeSettingsDrawer() {
    if (!els.settingsDrawer || !els.settingsBackdrop) return;
    els.settingsBackdrop.classList.add('is-hidden');
    els.settingsDrawer.classList.add('is-hidden');
    document.body.classList.remove('is-drawer-open');
  }

  function focusCheckPanel() {
    switchView('ringkasan', { skipScroll: true });
    const panel = document.getElementById('section-sessions');
    if (panel) {
      panel.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    if (!state.activeSession && els.sessionDeviceInput) {
      window.setTimeout(function () {
        els.sessionDeviceInput.focus();
      }, 280);
    }
  }

  function resolveViewFromHash() {
    const raw = (window.location.hash || '').replace(/^#/, '').toLowerCase();
    if (raw === 'sesi') return 'ringkasan';
    return VALID_VIEWS.indexOf(raw) !== -1 ? raw : 'ringkasan';
  }

  function updateTopNavSlider() {
    if (!els.topNav || !els.topNavSlider) return;
    const activeBtn = els.topNav.querySelector('.top-nav-item.is-active');
    if (!activeBtn || activeBtn.offsetWidth === 0) {
      els.topNav.classList.remove('has-slider');
      return;
    }
    els.topNavSlider.style.width = activeBtn.offsetWidth + 'px';
    els.topNavSlider.style.transform = 'translate3d(' + activeBtn.offsetLeft + 'px, 0, 0)';
    els.topNav.classList.add('has-slider');
  }

  function switchView(viewName, options) {
    const opts = options || {};
    if (viewName === 'sesi') {
      focusCheckPanel();
      return;
    }
    const target = VALID_VIEWS.indexOf(viewName) !== -1 ? viewName : 'ringkasan';
    state.activeView = target;

    document.querySelectorAll('.app-view[data-view]').forEach(function (panel) {
      panel.classList.toggle('is-active', panel.getAttribute('data-view') === target);
    });

    document.querySelectorAll('.top-nav-item[data-nav-view], .mob-nav-link[data-nav-view]').forEach(function (item) {
      const isMatch = item.getAttribute('data-nav-view') === target;
      item.classList.toggle('is-active', isMatch);
      if (isMatch) {
        item.setAttribute('aria-current', 'page');
      } else {
        item.removeAttribute('aria-current');
      }
    });

    window.requestAnimationFrame(updateTopNavSlider);

    if (!opts.skipHash && window.location.hash !== '#' + target) {
      if (window.history && typeof window.history.replaceState === 'function') {
        window.history.replaceState(null, '', '#' + target);
      } else {
        window.location.hash = target;
      }
    }

    if (target === 'grafik') {
      window.requestAnimationFrame(function () {
        if (state.lastData && state.lastData.chart) {
          renderChart(state.lastData.chart);
        }
        if (state.chart) {
          state.chart.resize();
        }
      });
    } else if (target === 'ringkasan') {
      fetchSessions();
    }

    if (!opts.skipScroll) {
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }
  }

  function applyCloudVisibility() {
    if (APP_CONFIG.IS_CLOUD) return;
    document.querySelectorAll('[data-cloud-only="true"]').forEach(function (node) {
      node.setAttribute('data-cloud-hidden', 'true');
    });
    if (state.range === '1m') {
      state.range = '1w';
    }
  }

  function bindEvents() {
    // Segmented range buttons
    document.querySelectorAll('[data-range]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const nextRange = btn.getAttribute('data-range');
        if (!nextRange || nextRange === state.range) return;
        state.range = nextRange;
        document.querySelectorAll('[data-range]').forEach(function (b) {
          b.classList.toggle('is-active', b === btn);
        });
        fetchStats();
      });
    });

    // Segmented metric buttons (kWh / Watt)
    document.querySelectorAll('[data-metric]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const nextMetric = btn.getAttribute('data-metric');
        if (!nextMetric || nextMetric === state.metric) return;
        state.metric = nextMetric;
        document.querySelectorAll('[data-metric]').forEach(function (b) {
          b.classList.toggle('is-active', b === btn);
        });
        if (state.lastData && state.lastData.chart) {
          renderChart(state.lastData.chart);
        }
      });
    });

    // Usage hours simulator pills (Beranda & Cek Alat)
    document.querySelectorAll('[data-usage-hours]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        setUsageHours(btn.getAttribute('data-usage-hours'));
      });
    });

    // Tariff form
    if (els.tariffForm) {
      els.tariffForm.addEventListener('submit', handleTariffSubmit);
    }
    if (els.tariffInput) {
      els.tariffInput.addEventListener('focus', function () {
        state.tariffEditing = true;
      });
      els.tariffInput.addEventListener('blur', function () {
        state.tariffEditing = false;
      });
    }

    // Preset sticker tiles
    document.querySelectorAll('.preset-sticker').forEach(function (chip) {
      chip.addEventListener('click', function () {
        const preset = chip.getAttribute('data-preset') || '';
        document.querySelectorAll('.preset-sticker').forEach(function (c) {
          c.classList.toggle('is-picked', c === chip);
        });
        if (els.sessionDeviceInput) {
          els.sessionDeviceInput.value = preset;
          els.sessionDeviceInput.focus();
        }
      });
    });

    // Settings drawer open/close
    if (els.openSettingsBtn) {
      els.openSettingsBtn.addEventListener('click', function () {
        openSettingsDrawer();
      });
    }
    if (els.closeSettingsBtn) {
      els.closeSettingsBtn.addEventListener('click', closeSettingsDrawer);
    }
    if (els.settingsBackdrop) {
      els.settingsBackdrop.addEventListener('click', closeSettingsDrawer);
    }
    document.querySelectorAll('[data-open-settings]').forEach(function (trigger) {
      trigger.addEventListener('click', function () {
        openSettingsDrawer(trigger.getAttribute('data-open-settings'));
      });
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && els.settingsDrawer && !els.settingsDrawer.classList.contains('is-hidden')) {
        closeSettingsDrawer();
      }
    });

    // Session start & stop controls
    if (els.sessionStartForm) {
      els.sessionStartForm.addEventListener('submit', handleStartSession);
    }
    if (els.sessionStopBtn) {
      els.sessionStopBtn.addEventListener('click', handleStopSession);
    }

    // Pengaturan database, akun admin & reset data
    if (els.dbRefreshBtn) {
      els.dbRefreshBtn.addEventListener('click', fetchDbStatus);
    }
    if (els.accountForm) {
      els.accountForm.addEventListener('submit', handleAccountSubmit);
    }
    if (els.resetConfirmInput) {
      els.resetConfirmInput.addEventListener('input', syncResetButtonState);
      syncResetButtonState();
    }
    if (els.resetDbForm) {
      els.resetDbForm.addEventListener('submit', handleResetDatabase);
    }

    // Interaksi ketuk karakter maskot untuk tips hemat singkat
    if (els.mascotFigure) {
      els.mascotFigure.addEventListener('click', triggerMascotBoop);
    }

    // Sinkronkan posisi slider pill navigasi saat ukuran layar berubah
    let resizeNavTimer = null;
    window.addEventListener('resize', function () {
      window.clearTimeout(resizeNavTimer);
      resizeNavTimer = window.setTimeout(updateTopNavSlider, 120);
    });

    // Navigasi antar menu SPA (Desktop top-nav, Mobile bottom-nav, tombol pintasan)
    document.querySelectorAll('[data-nav-view]').forEach(function (trigger) {
      trigger.addEventListener('click', function (event) {
        const targetView = trigger.getAttribute('data-nav-view');
        if (!targetView) return;
        if (trigger.tagName === 'A') {
          event.preventDefault();
        }
        switchView(targetView);
      });
    });

    window.addEventListener('hashchange', function () {
      const hashView = resolveViewFromHash();
      if (hashView !== state.activeView) {
        switchView(hashView, { skipHash: true });
      }
    });

    // Mobile FAB -> pindah & fokus langsung ke panel Catat Alat di Beranda
    if (els.mobileFab) {
      els.mobileFab.addEventListener('click', focusCheckPanel);
    }

    // Hemat baterai & server saat tab tidak aktif
    document.addEventListener('visibilitychange', function () {
      if (document.hidden) {
        stopPolling();
      } else {
        pollCycle();
      }
    });
  }

  function stopPolling() {
    if (state.pollTimer) {
      window.clearTimeout(state.pollTimer);
      state.pollTimer = null;
    }
  }

  function getNextPollDelay() {
    const liveMs = Number(APP_CONFIG.POLL_LIVE_MS) || 1000;
    const idleMs = Number(APP_CONFIG.POLL_IDLE_MS) || 3000;
    return (state.isOnline || state.activeSession) ? liveMs : idleMs;
  }

  async function pollCycle() {
    stopPolling();
    if (document.hidden) return;

    state.pollTickCount += 1;
    const shouldFetchSessions =
      state.pollTickCount === 1 ||
      !!state.activeSession ||
      state.activeView === 'ringkasan' ||
      state.pollTickCount % 3 === 0;

    const tasks = [fetchStats()];
    if (shouldFetchSessions) {
      tasks.push(fetchSessions());
    }
    await Promise.all(tasks);

    if (!document.hidden) {
      state.pollTimer = window.setTimeout(pollCycle, getNextPollDelay());
    }
  }

  function init() {
    applyCloudVisibility();
    hydratePresetStickers();
    syncUsageHoursUI();
    renderMascot('idle');
    bindEvents();
    switchView(resolveViewFromHash(), { skipHash: true, skipScroll: true });
    if (document.fonts && document.fonts.ready) {
      document.fonts.ready.then(updateTopNavSlider);
    }
    pollCycle();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
