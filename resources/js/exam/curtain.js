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
    watermark.dataset.watermark = base + ' · ' + hhmm;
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
