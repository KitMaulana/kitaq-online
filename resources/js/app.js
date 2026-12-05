/**
 * KITAQ ONLINE — entry admin (Vite). Livewire 3 + Alpine dibundel lokal (tanpa CDN).
 * Halaman ujian siswa memakai entry terpisah: resources/js/exam/exam-app.js (tanpa Livewire).
 */
import '../css/app.css';
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import { registerTheme } from './admin/theme.js';
import { registerToast } from './admin/toast.js';
import { registerPalette } from './admin/command-palette.js';
import { registerCharts } from './admin/charts.js';
import { registerEditor } from './admin/editor.js';
import { registerMonitoring } from './admin/monitoring.js';
import { registerTokenRing } from './admin/token-ring.js';
import { registerImagePaste } from './admin/image-paste.js';

registerTheme(Alpine);
registerToast(Alpine);
registerPalette(Alpine);
registerCharts(Alpine);
registerEditor(Alpine);
registerMonitoring(Alpine);
registerTokenRing(Alpine);
registerImagePaste(Alpine);

// Sidebar: lipat (desktop) / drawer (HP). Pilihan lipat disimpan per browser.
Alpine.data('appShell', () => ({
  collapsed: localStorage.getItem('kq:sidebar') === '1',
  open: false,
  init() {
    this.$watch('open', (v) => {
      document.documentElement.style.overflow = v && window.innerWidth <= 900 ? 'hidden' : '';
    });
    window.addEventListener('resize', () => {
      if (window.innerWidth > 900 && this.open) this.open = false;
    });
  },
  toggle() {
    if (window.innerWidth <= 900) { this.open = !this.open; return; }
    this.collapsed = !this.collapsed;
    try { localStorage.setItem('kq:sidebar', this.collapsed ? '1' : '0'); } catch (e) { /* abaikan */ }
  },
}));

/**
 * Dropdown mengambang anti-terpotong (fixed positioning relatif terhadap viewport).
 * Otomatis membalik ke atas bila dekat bagian bawah layar dan menjaga jarak aman tepi kanan/kiri.
 */
Alpine.data('kqDropdown', () => ({
  open: false,
  menuStyle: '',
  _onScroll: null,
  _onResize: null,
  toggle() {
    this.open = !this.open;
    if (this.open) {
      this.$nextTick(() => this.place());
    }
  },
  close() {
    this.open = false;
  },
  place() {
    const trigger = this.$refs.trigger;
    const menu = this.$refs.menu;
    if (!trigger || !menu) return;
    if (!menu.offsetWidth) { requestAnimationFrame(() => { if (this.open) this.place(); }); return; }
    // Leluhur ber-backdrop-filter/transform (mis. topbar) menggeser titik nol position:fixed — ukur dulu.
    Object.assign(menu.style, { position: 'fixed', top: '0px', left: '0px', right: 'auto', bottom: 'auto' });
    const origin = menu.getBoundingClientRect();
    const r = trigger.getBoundingClientRect();
    const mw = menu.offsetWidth || 210;
    const mh = menu.offsetHeight || 160;
    const vw = window.innerWidth;
    const vh = window.innerHeight;
    const gap = 6;
    const spaceBelow = vh - r.bottom;
    const flipUp = spaceBelow < mh + gap && r.top > mh + gap;
    const top = flipUp ? Math.max(8, r.top - mh - gap) : Math.min(vh - mh - 8, r.bottom + gap);
    let left = r.right - mw;
    if (left < 8) left = Math.max(8, r.left);
    if (left + mw > vw - 8) left = Math.max(8, vw - mw - 8);
    const y = `${Math.round(top - origin.top)}px`;
    const x = `${Math.round(left - origin.left)}px`;
    Object.assign(menu.style, { top: y, left: x });
    this.menuStyle = `position:fixed;top:${y};left:${x};right:auto;bottom:auto;`;
  },
  init() {
    const repositionOrClose = (e) => {
      if (!this.open) return;
      if (this.$refs.menu && e.target instanceof Node && this.$refs.menu.contains(e.target)) return;
      this.open = false;
    };
    this._onScroll = repositionOrClose;
    this._onResize = () => { if (this.open) this.place(); };
    window.addEventListener('scroll', this._onScroll, true);
    window.addEventListener('resize', this._onResize);
  },
  destroy() {
    if (this._onScroll) window.removeEventListener('scroll', this._onScroll, true);
    if (this._onResize) window.removeEventListener('resize', this._onResize);
  },
}));

// Peringatan saat meninggalkan form dengan perubahan belum tersimpan (DESIGN_SYSTEM 5.2).
Alpine.data('dirtyGuard', () => ({
  dirty: false,
  init() {
    this.$el.addEventListener('input', () => { this.dirty = true; });
    this.$el.addEventListener('submit', () => { this.dirty = false; });
    window.addEventListener('beforeunload', (e) => { if (this.dirty) { e.preventDefault(); e.returnValue = ''; } });
    Livewire.hook('commit', ({ succeed }) => succeed(() => { if (this.$el.dataset.cleanOnSave !== undefined) this.dirty = false; }));
  },
}));

Livewire.start();
