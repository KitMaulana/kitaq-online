/**
 * Tirai privasi + watermark dinamis (lapisan anti-screenshot, docs/ANTI_CONTEK.md).
 *
 * Halaman web TIDAK bisa memblokir screenshot (Power+Volume tidak memberi sinyal ke browser). Modul ini
 * mempersulit dan membuat jera:
 *  - Tirai: begitu halaman kehilangan fokus (panel notifikasi ditarik, aplikasi lain/jendela mengambang
 *    disentuh, pindah aplikasi, dialog cetak), soal langsung ditutup — TANPA masa tenggang. Screenshot dari
 *    tombol di panel notifikasi menangkap layar kosong bila browser melaporkan kehilangan fokus.
 *    Pelaporan pelanggaran tetap diurus shield (dengan masa tenggang & server yang memutuskan).
 *  - Watermark: nama · NISN · jam, di ATAS kartu soal (tembus sentuhan) dan bergeser pelan, sehingga
 *    screenshot yang dipotong ke bagian soal tetap bisa dilacak ke siswanya.
 */
const xml = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&apos;' })[c]);

/**
 * Satu ubin watermark: SATU teks miring utuh di tengah ubin. Ukuran ubin mengikuti panjang teks
 * (nama panjang tidak terpotong di batas ubin). @returns {{svg:string,w:number,h:number}}
 */
export function watermarkTile(name, sub = '') {
  const lines = [String(name).slice(0, 48), String(sub)].filter((l) => l !== '');
  const len = Math.max(120, Math.max(...lines.map((l) => l.length)) * 8.6);   // perkiraan lebar teks 15px tebal
  const w = Math.ceil(Math.max(340, len * 0.93 + 70));        // cos 22° ≈ 0,93
  const h = Math.ceil(Math.max(170, len * 0.37 + 90));        // sin 22° ≈ 0,37 + tinggi 2 baris
  const cx = w / 2;
  const cy = h / 2;
  const tspans = lines.map((l, i) => '<tspan x="' + cx + '" dy="' + (i === 0 ? (lines.length > 1 ? '-0.55em' : '0') : '1.25em') + '">' + xml(l) + '</tspan>').join('');
  const svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' + w + '" height="' + h + '">'
    + '<text x="' + cx + '" y="' + cy + '" text-anchor="middle" dominant-baseline="middle"'
    + ' transform="rotate(-22 ' + cx + ' ' + cy + ')" fill="#022684"'
    + ' font-family="Inter,Arial,sans-serif" font-size="15" font-weight="800">' + tspans + '</text></svg>';

  return { svg, w, h };
}

export function createCurtain({ curtain, watermark, enabled = true, isActive = () => true }) {
  const base = watermark ? (watermark.dataset.watermark || '') : '';
  let poll = null;
  let clock = null;
  let seenFocus = false; // pengecekan cadangan hanya bila perangkat pernah melaporkan fokus = true

  const show = () => { if (enabled && curtain && isActive()) curtain.hidden = false; };
  const hide = () => { if (curtain) curtain.hidden = true; };

  const onVisibility = () => (document.visibilityState === 'hidden' ? show() : (document.hasFocus() && hide()));
  const onBlur = () => show();
  const onFocus = () => { seenFocus = true; hide(); };

  const stamp = () => {
    if (!watermark || !base) return;
    const d = new Date();
    const hhmm = String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
    const text = base + ' · ' + hhmm;
    watermark.dataset.watermark = text;
    // Ubin SVG berulang memenuhi seluruh layar (CSP halaman ujian mengizinkan img-src data:).
    // base = "Nama · NISN" → baris 1 nama, baris 2 "NISN · jam" (muat di layar HP walau nama panjang).
    const cut = base.lastIndexOf(' · ');
    const tile = cut > 0 ? watermarkTile(base.slice(0, cut), base.slice(cut + 3) + ' · ' + hhmm) : watermarkTile(text);
    watermark.style.backgroundImage = 'url("data:image/svg+xml,' + encodeURIComponent(tile.svg) + '")';
    watermark.style.backgroundSize = tile.w + 'px ' + tile.h + 'px';
  };

  return {
    start() {
      stamp();
      clock = setInterval(stamp, 30000);
      if (!enabled || !curtain) return;
      seenFocus = document.hasFocus();
      document.addEventListener('visibilitychange', onVisibility);
      window.addEventListener('blur', onBlur);
      window.addEventListener('focus', onFocus);
      window.addEventListener('pagehide', onBlur);
      window.addEventListener('beforeprint', onBlur);
      window.addEventListener('afterprint', onFocus);
      // Cadangan cepat: sebagian browser Android tidak memicu event blur, tetapi document.hasFocus() berubah.
      poll = setInterval(() => {
        if (!isActive()) { hide(); return; }
        const focused = document.hasFocus();
        if (focused) { seenFocus = true; if (document.visibilityState === 'visible') hide(); }
        else if (seenFocus) show();
      }, 200);
    },
    stop() {
      clearInterval(poll); clearInterval(clock);
      document.removeEventListener('visibilitychange', onVisibility);
      window.removeEventListener('blur', onBlur);
      window.removeEventListener('focus', onFocus);
      window.removeEventListener('pagehide', onBlur);
      window.removeEventListener('beforeprint', onBlur);
      window.removeEventListener('afterprint', onFocus);
      hide();
    },
  };
}
