/**
 * Monitoring Live (pengawas) — polling HTTP tiap 4 detik (tanpa WebSocket, cocok shared hosting).
 * Server men-cache ringkasan 2 detik per jadwal; event dikirim delta (since = id event terakhir).
 * Alarm suara (Web Audio, tanpa berkas), notifikasi browser (izin diminta sekali), judul tab berkedip
 * saat ada siswa terkunci.
 */
const STATUS_ORDER = { locked: 0, warned: 1, disconnected: 2, in_progress: 3, not_started: 4, submitted: 5 };

/** Helper bersama monitor per kelas & Pusat Pantau. */
const COMMON = {
  alarm() {
    if (this.muted) return;
    try {
      const Ctx = window.AudioContext || window.webkitAudioContext;
      const ctx = this._ctx || (this._ctx = new Ctx());
      [0, 0.28, 0.56].forEach((t) => {
        const o = ctx.createOscillator(); const g = ctx.createGain();
        o.type = 'square'; o.frequency.value = 880;
        g.gain.setValueAtTime(0.0001, ctx.currentTime + t);
        g.gain.exponentialRampToValueAtTime(0.25, ctx.currentTime + t + 0.02);
        g.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + t + 0.22);
        o.connect(g).connect(ctx.destination); o.start(ctx.currentTime + t); o.stop(ctx.currentTime + t + 0.24);
      });
    } catch (e) { /* abaikan */ }
  },
  toggleMute() { this.muted = !this.muted; try { localStorage.setItem('kq:mute', this.muted ? '1' : '0'); } catch (e) { /* abaikan */ } },
  statusLabel(s) { return ({ not_started: 'Belum masuk', in_progress: 'Mengerjakan', warned: 'Peringatan', locked: 'Terkunci', disconnected: 'Terputus', submitted: 'Selesai' })[s] || s; },
  statusClass(s) { return ({ not_started: 'st-idle', in_progress: 'st-active', warned: 'st-warned', locked: 'st-locked', disconnected: 'st-offline', submitted: 'st-done' })[s] || 'st-idle'; },
  statusIcon(s) { return ({ not_started: 'circle', in_progress: 'pencil', warned: 'warn', locked: 'lock', disconnected: 'wifioff', submitted: 'checkc' })[s] || 'circle'; },
  mmss(sec) { if (sec == null) return '-'; const m = Math.floor(sec / 60); return `${m}:${String(sec % 60).padStart(2, '0')}`; },
};
const lsGet = (k, d) => { try { const v = localStorage.getItem(k); return v === null ? d : v; } catch (e) { return d; } };
const lsSet = (k, v) => { try { localStorage.setItem(k, v); } catch (e) { /* abaikan */ } };

export function registerMonitoring(Alpine) {
  Alpine.data('liveMonitor', (cfg) => ({
    ...COMMON,
    url: cfg.url,
    actionUrl: cfg.actionUrl,           // .../attempts/__ID__/__ACTION__
    csrf: cfg.csrf,
    interval: (cfg.pollSec || 4) * 1000,
    cards: [],
    feed: [],
    summary: {},
    token: null,
    schedule: {},
    since: 0,
    alertSince: -1,
    filter: 'all',
    search: '',
    muted: lsGet('kq:mute', '0') === '1',
    lastOk: null,
    error: false,
    timer: null,
    titleTimer: null,
    baseTitle: document.title,
    knownLocked: new Set(),
    first: true,
    // modal aksi
    act: null,          // {type, card}
    reason: '',
    minutes: 10,
    message: '',
    resetWarnings: true,
    busy: false,
    detail: null,       // drawer linimasa

    init() {
      this.poll();
      document.addEventListener('visibilitychange', () => { if (!document.hidden) this.poll(); });
      if ('Notification' in window && Notification.permission === 'default' && !localStorage.getItem('kq:notif-asked')) {
        localStorage.setItem('kq:notif-asked', '1');
        setTimeout(() => Notification.requestPermission().catch(() => {}), 1500);
      }
    },
    destroy() { clearTimeout(this.timer); clearInterval(this.titleTimer); },

    async poll() {
      clearTimeout(this.timer);
      try {
        const r = await fetch(`${this.url}?since=${this.since}&alert_since=${this.alertSince}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (r.status === 401 || r.status === 419) { location.reload(); return; }
        if (!r.ok) throw new Error('HTTP ' + r.status);
        const d = await r.json();
        this.cards = d.cards || [];
        this.summary = d.summary || {};
        this.token = d.token || null;
        this.schedule = d.schedule || {};
        if (d.events && d.events.length) {
          this.feed = [...d.events.slice().reverse(), ...this.feed].slice(0, 150);
          this.since = d.events[d.events.length - 1].id;
        }
        if (d.alerts && d.alerts.length) {
          this.alertSince = d.alerts[d.alerts.length - 1].id;
          if (!this.first) d.alerts.filter((a) => a.kind !== 'init').forEach((a) => this.notify(a));
        }
        this.checkLocked();
        this.lastOk = new Date();
        this.error = false;
        this.first = false;
      } catch (e) {
        this.error = true;
      }
      this.timer = setTimeout(() => this.poll(), document.hidden ? this.interval * 3 : this.interval);
    },

    checkLocked() {
      const locked = this.cards.filter((c) => c.status === 'locked');
      locked.forEach((c) => { if (!this.knownLocked.has(c.id) && !this.first) { this.alarm(); } });
      this.knownLocked = new Set(locked.map((c) => c.id));
      clearInterval(this.titleTimer);
      if (locked.length) {
        let on = false;
        this.titleTimer = setInterval(() => { on = !on; document.title = on ? `🔒 ${locked.length} terkunci — KITAQ` : this.baseTitle; }, 1000);
      } else document.title = this.baseTitle;
    },

    notify(a) {
      const tone = a.kind === 'locked' || a.kind === 'second_instance' ? 'error' : 'warning';
      window.kqToast && window.kqToast(tone, a.title || 'Perhatian', a.message);
      if (tone === 'error') this.alarm();
      if ('Notification' in window && Notification.permission === 'granted' && document.hidden) {
        try { new Notification('KITAQ ONLINE', { body: a.message, icon: '/icons/icon-192.png', tag: 'kq-' + a.id }); } catch (e) { /* abaikan */ }
      }
    },


    get visible() {
      const s = this.search.trim().toLowerCase();
      return this.cards
        .filter((c) => this.filter === 'all' || c.status === this.filter)
        .filter((c) => !s || c.name.toLowerCase().includes(s) || c.nisn.includes(s))
        .sort((a, b) => (STATUS_ORDER[a.status] - STATUS_ORDER[b.status]) || a.name.localeCompare(b.name));
    },

    open(type, card) { this.act = { type, card }; this.reason = ''; this.message = ''; this.minutes = 10; this.resetWarnings = true; },
    async submitAction() {
      if (!this.act || this.busy) return;
      const { type, card } = this.act;
      if (type === 'unlock' && this.reason.trim().length < 5) { window.kqToast('warning', 'Alasan wajib diisi', 'Tulis alasan membuka kunci (min. 5 karakter).'); return; }
      if (type === 'message' && !this.message.trim()) return;
      this.busy = true;
      try {
        const r = await fetch(this.actionUrl.replace('__ID__', card.attempt_id).replace('__ACTION__', type), {
          method: 'POST', credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': this.csrf },
          body: JSON.stringify({ reason: this.reason, minutes: this.minutes, message: this.message, reset_warnings: this.resetWarnings }),
        });
        const d = await r.json().catch(() => ({}));
        if (!r.ok) throw new Error(d.message || 'Gagal');
        window.kqToast('success', d.message || 'Berhasil');
        this.act = null;
        this.poll();
      } catch (e) {
        window.kqToast('error', 'Aksi gagal', e.message);
      } finally { this.busy = false; }
    },

    bulk: null,         // konfirmasi aksi massal {action, label}
    bulkMinutes: 10,
    async scheduleAction(action) {
      if (this.busy) return;
      this.busy = true;
      try {
        const r = await fetch(cfg.scheduleActionUrl.replace('__ACTION__', action), {
          method: 'POST', credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': this.csrf },
          body: JSON.stringify({ minutes: this.bulkMinutes }),
        });
        const d = await r.json().catch(() => ({}));
        if (!r.ok) throw new Error(d.message || 'Gagal');
        window.kqToast('success', d.message || 'Berhasil');
        this.bulk = null;
        this.poll();
      } catch (e) { window.kqToast('error', 'Aksi gagal', e.message); } finally { this.busy = false; }
    },

    async showDetail(card) {
      this.detail = { card, loading: true, events: [], instances: [], unlocks: [] };
      if (!card.attempt_id) { this.detail.loading = false; return; }
      try {
        const r = await fetch(cfg.detailUrl.replace('__ID__', card.attempt_id), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const d = await r.json();
        this.detail = { card, loading: false, ...d };
      } catch (e) { this.detail.loading = false; }
    },

  }));

  Alpine.data('monitorCenter', monitorCenter);
}

/**
 * Pusat Pantau — semua peserta dari semua sesi yang terlihat oleh staf ini (polling /api/monitor/semua).
 * Filter (status, sesi, kelas, cari, pelanggaran, jawaban tertunda) diingat di browser.
 * Notifikasi: riwayat + jumlah belum dibaca, toast, alarm suara, notifikasi browser, judul tab berkedip.
 * Aksi: buka kunci (satu / terpilih / semua terkunci) dengan alasan cepat, kirim pesan & tambah waktu massal.
 */
const PP_KEY = 'kq:pp';
const PP_DEFAULT = { status: 'all', schedule: '', klass: '', search: '', onlyViolations: false, onlyPending: false, sort: 'priority', view: 'auto', showClosed: false };
const QUICK_REASONS = ['Sudah diperiksa pengawas, aman', 'Notifikasi/telepon masuk tanpa sengaja', 'Gangguan HP/browser', 'Siswa sudah ditegur'];
const ACT_TITLE = { unlock: 'Buka kunci', 'reset-login': 'Reset login', extend: 'Tambah waktu', 'force-submit': 'Kumpulkan paksa', message: 'Kirim pesan' };

function monitorCenter(cfg) {
  let saved = {};
  try { saved = JSON.parse(lsGet(PP_KEY, '{}')) || {}; } catch (e) { saved = {}; }
  return {
    ...COMMON,
    ...PP_DEFAULT,
    ...saved,
    search: '',            // pencarian tidak diingat
    quickReasons: QUICK_REASONS,
    actTitle: ACT_TITLE,
    interval: (cfg.pollSec || 4) * 1000,
    schedules: [],
    cards: [],
    summary: {},
    feed: [],
    feedFilter: 'all',
    since: 0,
    alertSince: -1,
    first: true,
    lastOk: null,
    error: false,
    timer: null,
    titleTimer: null,
    baseTitle: document.title,
    knownLocked: new Set(),
    muted: lsGet('kq:mute', '0') === '1',
    notifPerm: 'Notification' in window ? Notification.permission : 'unsupported',
    notifications: [],
    notifOpen: false,
    limit: 150,
    selected: [],          // attempt_id
    act: null,             // {type, card} — aksi satu siswa
    bulkAct: null,         // {type, ids, label} — aksi massal
    reason: '',
    minutes: 10,
    message: '',
    resetWarnings: true,
    busy: false,
    detail: null,

    init() {
      this.poll();
      document.addEventListener('visibilitychange', () => { if (!document.hidden) this.poll(); });
      ['status', 'schedule', 'klass', 'onlyViolations', 'onlyPending', 'sort', 'view', 'showClosed'].forEach((k) => this.$watch(k, () => { this.limit = 150; this.saveFilters(); }));
      this.$watch('showClosed', () => { this.since = 0; this.feed = []; this.poll(); });
      this.$watch('search', () => { this.limit = 150; });
    },
    destroy() { clearTimeout(this.timer); clearInterval(this.titleTimer); },

    saveFilters() {
      const o = {};
      Object.keys(PP_DEFAULT).forEach((k) => { if (k !== 'search') o[k] = this[k]; });
      lsSet(PP_KEY, JSON.stringify(o));
    },
    resetFilters() { Object.assign(this, PP_DEFAULT, { view: this.view, showClosed: this.showClosed }); this.saveFilters(); },
    get filtersActive() { return this.status !== 'all' || this.schedule !== '' || this.klass !== '' || this.search.trim() !== '' || this.onlyViolations || this.onlyPending; },

    async poll() {
      clearTimeout(this.timer);
      try {
        const q = 'since=' + this.since + '&alert_since=' + this.alertSince + (this.showClosed ? '&closed=1' : '');
        const r = await fetch(cfg.url + '?' + q, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (r.status === 401 || r.status === 419) { location.reload(); return; }
        if (!r.ok) throw new Error('HTTP ' + r.status);
        const d = await r.json();
        this.schedules = d.schedules || [];
        this.cards = d.cards || [];
        this.summary = d.summary || {};
        if (this.schedule && !this.schedules.some((s) => String(s.id) === String(this.schedule))) this.schedule = '';
        if (d.events && d.events.length) {
          this.feed = [...d.events.slice().reverse(), ...this.feed].slice(0, 200);
          this.since = d.events[d.events.length - 1].id;
        }
        if (d.alerts && d.alerts.length) {
          this.alertSince = d.alerts[d.alerts.length - 1].id;
          if (!this.first) d.alerts.filter((a) => a.kind !== 'init').forEach((a) => this.notify(a));
        }
        const live = new Set(this.cards.map((c) => c.attempt_id).filter(Boolean));
        this.selected = this.selected.filter((id) => live.has(id));
        this.checkLocked();
        this.lastOk = new Date();
        this.error = false;
        this.first = false;
      } catch (e) {
        this.error = true;
      }
      this.timer = setTimeout(() => this.poll(), document.hidden ? this.interval * 3 : this.interval);
    },

    /* ---------- Notifikasi ---------- */
    notify(a) {
      const tone = a.kind === 'locked' || a.kind === 'second_instance' ? 'error' : 'warning';
      this.notifications = [{ ...a, tone, read: false }, ...this.notifications].slice(0, 80);
      if (window.kqToast) window.kqToast(tone, a.title || 'Perhatian', a.message + (a.where ? ' — ' + a.where : ''));
      if (tone === 'error') this.alarm();
      if (this.notifPerm === 'granted' && document.hidden) {
        try { new Notification('KITAQ ONLINE · ' + (a.title || 'Perhatian'), { body: a.message + (a.where ? '\n' + a.where : ''), icon: '/icons/icon-192.png', tag: 'kq-' + a.id }); } catch (e) { /* abaikan */ }
      }
    },
    get unread() { return this.notifications.filter((n) => !n.read).length; },
    markAllRead() { this.notifications = this.notifications.map((n) => ({ ...n, read: true })); },
    async requestNotif() {
      if (!('Notification' in window)) return;
      try { this.notifPerm = await Notification.requestPermission(); } catch (e) { /* abaikan */ }
      if (this.notifPerm === 'granted') window.kqToast('success', 'Notifikasi aktif', 'Anda akan diberi tahu walau tab ini tidak sedang dibuka.');
    },
    openNotif(n) {
      n.read = true;
      this.notifOpen = false;
      this.focusAttempt(n.attempt_id);
    },
    focusAttempt(id) {
      const c = this.cards.find((x) => x.attempt_id === id);
      if (c) this.focusCard(c);
    },
    focusCard(c) {
      this.status = 'all'; this.schedule = ''; this.klass = ''; this.onlyViolations = false; this.onlyPending = false;
      this.search = String(c.nisn);
      this.$nextTick(() => { const el = document.getElementById('pp-list'); if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' }); });
    },

    checkLocked() {
      const locked = this.cards.filter((c) => c.status === 'locked');
      locked.forEach((c) => { if (!this.knownLocked.has(c.key) && !this.first) this.alarm(); });
      this.knownLocked = new Set(locked.map((c) => c.key));
      clearInterval(this.titleTimer);
      if (locked.length) {
        let on = false;
        this.titleTimer = setInterval(() => { on = !on; document.title = on ? '🔒 ' + locked.length + ' terkunci — KITAQ' : this.baseTitle; }, 1000);
      } else document.title = this.baseTitle;
    },

    /* ---------- Data turunan ---------- */
    get lockedCards() { return this.cards.filter((c) => c.status === 'locked').sort((a, b) => a.name.localeCompare(b.name)); },
    get classes() { return [...new Set(this.cards.map((c) => c.class || c.schedule_class).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'id', { numeric: true })); },
    get filtered() {
      const s = this.search.trim().toLowerCase();
      const sorters = {
        priority: (a, b) => (STATUS_ORDER[a.status] - STATUS_ORDER[b.status]) || (b.warnings - a.warnings) || a.name.localeCompare(b.name),
        name: (a, b) => a.name.localeCompare(b.name),
        class: (a, b) => (a.class || '').localeCompare(b.class || '', 'id', { numeric: true }) || a.name.localeCompare(b.name),
        violations: (a, b) => (b.warnings - a.warnings) || a.name.localeCompare(b.name),
        progress: (a, b) => ((a.total ? a.answered / a.total : 0) - (b.total ? b.answered / b.total : 0)) || a.name.localeCompare(b.name),
        time: (a, b) => ((a.remaining ?? 1e9) - (b.remaining ?? 1e9)) || a.name.localeCompare(b.name),
      };
      return this.cards
        .filter((c) => this.status === 'all' || c.status === this.status)
        .filter((c) => !this.schedule || String(c.schedule_id) === String(this.schedule))
        .filter((c) => !this.klass || (c.class || c.schedule_class) === this.klass)
        .filter((c) => !this.onlyViolations || c.warnings > 0)
        .filter((c) => !this.onlyPending || c.pending > 0)
        .filter((c) => !s || c.name.toLowerCase().includes(s) || String(c.nisn).includes(s) || (c.exam || '').toLowerCase().includes(s))
        .sort(sorters[this.sort] || sorters.priority);
    },
    get visible() { return this.filtered.slice(0, this.limit); },
    get effectiveView() { return this.view === 'auto' ? (this.cards.length > 80 ? 'table' : 'cards') : this.view; },
    get feedVisible() { return this.feed.filter((e) => this.feedFilter === 'all' || e.action === this.feedFilter); },
    countFor(status) { return this.summary[status] ?? 0; },

    /* ---------- Pilihan massal ---------- */
    isSelected(c) { return !!c.attempt_id && this.selected.includes(c.attempt_id); },
    toggleSelect(c) {
      if (!c.attempt_id) return;
      this.selected = this.isSelected(c) ? this.selected.filter((id) => id !== c.attempt_id) : [...this.selected, c.attempt_id];
    },
    get allVisibleSelected() { const ids = this.visible.map((c) => c.attempt_id).filter(Boolean); return ids.length > 0 && ids.every((id) => this.selected.includes(id)); },
    toggleSelectVisible() {
      const ids = this.visible.map((c) => c.attempt_id).filter(Boolean);
      this.selected = this.allVisibleSelected ? this.selected.filter((id) => !ids.includes(id)) : [...new Set([...this.selected, ...ids])];
    },
    clearSelection() { this.selected = []; },
    get selectedLocked() { return this.cards.filter((c) => c.status === 'locked' && this.selected.includes(c.attempt_id)).map((c) => c.attempt_id); },
    get selectedActive() { return this.cards.filter((c) => ['in_progress', 'warned', 'locked', 'disconnected'].includes(c.status) && this.selected.includes(c.attempt_id)).map((c) => c.attempt_id); },

    /* ---------- Aksi satu siswa ---------- */
    open(type, card) { this.act = { type, card }; this.reason = ''; this.message = ''; this.minutes = 10; this.resetWarnings = true; },
    async submitAction() {
      if (!this.act || this.busy) return;
      const { type, card } = this.act;
      if (type === 'unlock' && this.reason.trim().length < 5) { window.kqToast('warning', 'Alasan wajib diisi', 'Pilih alasan cepat atau tulis minimal 5 karakter.'); return; }
      if (type === 'message' && !this.message.trim()) return;
      this.busy = true;
      try {
        const d = await this.post(cfg.actionUrl.replace('__ID__', card.attempt_id).replace('__ACTION__', type),
          { reason: this.reason, minutes: this.minutes, message: this.message, reset_warnings: this.resetWarnings });
        window.kqToast('success', d.message || 'Berhasil', card.name);
        this.act = null;
        this.poll();
      } catch (e) {
        window.kqToast('error', 'Aksi gagal', e.message);
      } finally { this.busy = false; }
    },

    /* ---------- Aksi massal ---------- */
    openBulk(type, ids) {
      if (!ids.length) { window.kqToast('warning', 'Tidak ada siswa yang sesuai', type === 'unlock' ? 'Tidak ada siswa terkunci di pilihan ini.' : 'Tidak ada siswa yang sedang mengerjakan di pilihan ini.'); return; }
      const label = { unlock: 'Buka kunci ' + ids.length + ' siswa', message: 'Kirim pesan ke ' + ids.length + ' siswa', extend: 'Tambah waktu ' + ids.length + ' siswa' }[type];
      this.bulkAct = { type, ids, label };
      this.reason = ''; this.message = ''; this.minutes = 10; this.resetWarnings = true;
    },
    async submitBulk() {
      if (!this.bulkAct || this.busy) return;
      const { type, ids } = this.bulkAct;
      if (type === 'unlock' && this.reason.trim().length < 5) { window.kqToast('warning', 'Alasan wajib diisi', 'Pilih alasan cepat atau tulis minimal 5 karakter.'); return; }
      if (type === 'message' && !this.message.trim()) return;
      this.busy = true;
      try {
        const d = await this.post(cfg.bulkUrl.replace('__ACTION__', type),
          { attempt_ids: ids, reason: this.reason, minutes: this.minutes, message: this.message, reset_warnings: this.resetWarnings });
        window.kqToast('success', d.message || 'Berhasil');
        this.bulkAct = null;
        this.clearSelection();
        this.poll();
      } catch (e) {
        window.kqToast('error', 'Aksi gagal', e.message);
      } finally { this.busy = false; }
    },

    async post(url, body) {
      const r = await fetch(url, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf },
        body: JSON.stringify(body),
      });
      const d = await r.json().catch(() => ({}));
      if (!r.ok) {
        const first = d.errors ? Object.values(d.errors)[0] : null;
        throw new Error((Array.isArray(first) ? first[0] : first) || d.message || 'Gagal');
      }
      return d;
    },

    async showDetail(card) {
      this.detail = { card, loading: true, events: [], instances: [], unlocks: [] };
      if (!card.attempt_id) { this.detail.loading = false; return; }
      try {
        const r = await fetch(cfg.detailUrl.replace('__ID__', card.attempt_id), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const d = await r.json();
        this.detail = { card, loading: false, ...d };
      } catch (e) { this.detail.loading = false; }
    },
  };
}
