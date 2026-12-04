/**
 * Tempel (Ctrl+V) atau seret-lepas gambar ke slot gambar Livewire — mis. screenshot rumus/pilihan jawaban
 * dari PDF/Word langsung ke opsi A–E tanpa menyimpan berkas dulu.
 *
 * Pemakaian (Blade):
 *   <div x-data="imagePaste('optionUploads.0')" x-on:paste="onPaste($event)"
 *        x-on:dragover.prevent="over = true" x-on:dragleave="over = false" x-on:drop.prevent="onDrop($event)"
 *        :class="over && 'paste-over'"> … </div>
 * Event paste dari textarea di dalam slot ikut tertangkap (bubbling); teks biasa tetap ditempel seperti biasa.
 */
export function registerImagePaste(Alpine) {
  Alpine.data('imagePaste', (field) => ({
    over: false,
    busy: false,
    pick(list) {
      return Array.from(list || []).find((f) => f && f.type && f.type.startsWith('image/')) || null;
    },
    send(file) {
      if (!file || this.busy) return false;
      this.busy = true;
      this.$wire.upload(field, file,
        () => { this.busy = false; },
        () => { this.busy = false; if (window.kqToast) window.kqToast('error', 'Gagal mengunggah gambar', 'Pastikan berkas gambar dan ukurannya maks 4 MB.'); });
      return true;
    },
    onPaste(e) {
      const file = this.pick(e.clipboardData && e.clipboardData.files);
      if (file) { e.preventDefault(); this.send(file); }
    },
    onDrop(e) {
      this.over = false;
      this.send(this.pick(e.dataTransfer && e.dataTransfer.files));
    },
  }));

  /** Varian banyak gambar (Soal Gambar Cepat): tempel/seret beberapa gambar sekaligus ke satu properti array. */
  Alpine.data('imagePasteMany', (field) => ({
    over: false,
    busy: false,
    images(list) { return Array.from(list || []).filter((f) => f && f.type && f.type.startsWith('image/')); },
    send(files) {
      if (!files.length || this.busy) return;
      this.busy = true;
      this.$wire.uploadMultiple(field, files,
        () => { this.busy = false; },
        () => { this.busy = false; if (window.kqToast) window.kqToast('error', 'Gagal mengunggah gambar', 'Pastikan berkas gambar dan ukurannya maks 4 MB.'); });
    },
    onPaste(e) {
      const files = this.images(e.clipboardData && e.clipboardData.files);
      if (files.length) { e.preventDefault(); this.send(files); }
    },
    onDrop(e) { this.over = false; this.send(this.images(e.dataTransfer && e.dataTransfer.files)); },
  }));
}
