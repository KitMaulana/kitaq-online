/**
 * Sinkronisasi jawaban yang tahan sinyal putus-putus — lapisan persistensi sisi HP (docs/PERSISTENSI.md).
 * - Jawaban terakhir per soal disimpan di localStorage (satu soal = satu entri, yang terbaru menang).
 *   localStorage ditulis SINKRON, jadi jawaban tetap ada walau browser ditutup paksa / HP mati sesaat setelah mengetuk.
 * - Dikirim berkelompok ke server; jika gagal, dicoba lagi dengan jeda bertambah.
 * - Saat halaman disembunyikan/ditutup, sisa jawaban dikirim dengan fetch keepalive (tetap jalan setelah halaman hilang).
 * - Browser diminta menjadikan penyimpanan situs "persisten" (navigator.storage.persist) agar tidak dibersihkan otomatis.
 * - Bila localStorage tidak bisa dipakai (mode privat/penuh), siswa diberi tahu: jawaban hanya di memori.
 * - Status ditampilkan ke siswa: "Tersimpan", "Menyimpan…", "Offline — jawaban aman di HP".
 * - Server tetap otoritatif: menolak jawaban bila waktu (dan masa tenggang) habis atau ujian terkunci (HTTP 423).
 * - Setiap jawaban membawa `rev` (nomor revisi) agar jawaban lama yang datang terlambat tidak menimpa jawaban baru.
 */
const KEEPALIVE_MAX_BYTES = 60000; // batas body fetch keepalive di browser ±64 KB

export class AnswerSync {
  constructor({ attemptId, endpoint, csrf, onStatus }) {
    this.key = `kitaq:ans:${attemptId}`;
    this.endpoint = endpoint;
    this.csrf = csrf;
    this.onStatus = onStatus || (() => {});
    this.busy = false;
    this.delay = 1500;
    this.timer = null;
    this.stopped = false;
    this._mem = null;
    this.storageOk = this._probe();
    window.addEventListener('online', () => this.flush());
  }

  /** Uji tulis-baca localStorage sekali. */
  _probe() {
    try {
      const k = `${this.key}:probe`;
      localStorage.setItem(k, '1');
      const ok = localStorage.getItem(k) === '1';
      localStorage.removeItem(k);
      return ok;
    } catch (e) {
      return false;
    }
  }

  _all() {
    if (!this.storageOk) return this._mem || {};
    try { return JSON.parse(localStorage.getItem(this.key) || '{}'); } catch (e) { return this._mem || {}; }
  }

  _save(o) {
    this._mem = o;
    if (!this.storageOk) return;
    try {
      if (Object.keys(o).length) localStorage.setItem(this.key, JSON.stringify(o));
      else localStorage.removeItem(this.key);
    } catch (e) {
      // Penuh (QuotaExceeded) → tetap di memori; beri tahu siswa agar tidak menutup halaman.
      this.storageOk = false;
      this.onStatus('nostorage');
    }
  }

  /** Minta penyimpanan persisten (tidak memunculkan dialog di Chrome/Android; aman diabaikan bila ditolak). */
  async requestPersist() {
    try {
      if (navigator.storage && navigator.storage.persist && !(await navigator.storage.persisted())) {
        await navigator.storage.persist();
      }
    } catch (e) { /* abaikan */ }
  }

  set(questionId, answer, flagged = false) {
    const all = this._all();
    const prev = all[questionId];
    all[questionId] = { answer, flagged, rev: (prev ? prev.rev : 0) + 1, at: Date.now() };
    this._save(all);
    this._status(navigator.onLine ? 'saving' : 'offline');
    clearTimeout(this.timer);
    this.timer = setTimeout(() => this.flush(), 600);
  }

  _status(s) { this.onStatus(!this.storageOk && s !== 'saved' && s !== 'locked' ? 'nostorage' : s); }

  pendingCount() { return Object.keys(this._all()).length; }

  /** Semua jawaban tertunda dalam bentuk payload API. */
  entries() {
    const all = this._all();
    return Object.keys(all).map((id) => ({ question_id: id, ...all[id] }));
  }

  /** Hapus jawaban yang sudah di-ack server (rev lebih baru tetap disimpan). */
  ack(saved) {
    const cur = this._all();
    (saved || []).forEach((s) => { if (cur[s.question_id] && cur[s.question_id].rev <= s.rev) delete cur[s.question_id]; });
    this._save(cur);
    return Object.keys(cur).length;
  }

  /** Bersihkan semua (setelah ujian benar-benar dikumpulkan). */
  clear() {
    this._mem = {};
    try { localStorage.removeItem(this.key); } catch (e) { /* abaikan */ }
  }

  /** Kirim satu kelompok. Mengembalikan true bila tidak ada lagi yang tertunda. */
  async flush() {
    if (this.busy || this.stopped) return this.pendingCount() === 0;
    const ids = Object.keys(this._all());
    if (!ids.length) { this._status('saved'); return true; }
    if (!navigator.onLine) { this._status('offline'); return false; }
    this.busy = true;
    const batch = this.entries().slice(0, 20);
    let left = ids.length;
    try {
      const res = await fetch(this.endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf },
        body: JSON.stringify({ answers: batch }),
      });
      if (res.status === 423) { this.stopped = true; this._status('locked'); return false; }
      if (!res.ok) throw new Error('HTTP ' + res.status);
      const data = await res.json();
      left = this.ack(data.saved);
      this.delay = 1500;
      this._status(left ? 'saving' : 'saved');
      if (left) setTimeout(() => this.flush(), 100);
    } catch (e) {
      this._status(navigator.onLine ? 'retrying' : 'offline');
      setTimeout(() => this.flush(), this.delay);
      this.delay = Math.min(this.delay * 2, 20000);
    } finally {
      this.busy = false;
    }
    return left === 0;
  }

  /**
   * Halaman disembunyikan/ditutup: kirim sisa jawaban dengan fetch keepalive (browser tetap mengirim
   * walau halaman sudah hilang). Best-effort — data juga tetap ada di localStorage untuk dikirim ulang nanti.
   */
  beacon() {
    if (this.stopped || !navigator.onLine) return;
    const list = this.entries();
    if (!list.length) return;
    const batch = [];
    let size = 20;
    for (const it of list) {
      const n = JSON.stringify(it).length + 1;
      if (batch.length >= 50 || size + n > KEEPALIVE_MAX_BYTES) break;
      batch.push(it);
      size += n;
    }
    if (!batch.length) return;
    try {
      fetch(this.endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        keepalive: true,
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf },
        body: JSON.stringify({ answers: batch }),
      }).then((r) => (r.ok ? r.json() : null)).then((d) => { if (d) this.ack(d.saved); }).catch(() => {});
    } catch (e) { /* abaikan */ }
  }
}
