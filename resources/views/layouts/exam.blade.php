{{--
  KITAQ ONLINE — Halaman ruang ujian siswa (diadaptasi dari kode referensi starter kit).
  PENTING:
   - JANGAN memakai <input>, <textarea>, contenteditable, Livewire, atau skrip pihak ketiga di halaman ini.
     Jawaban isian/uraian lewat Keyboard Virtual KITAQ (resources/js/keyboard).
   - Semua elemen di <body> diberi atribut data-kq agar guard ekstensi bisa membedakan elemen asing.
   - CSP nonce dipasang oleh middleware SecurityHeaders (Vite::useCspNonce()).
   - Kunci jawaban TIDAK PERNAH dikirim ke sini. Soal diambil satu per satu lewat API.
--}}
<!doctype html>
<html lang="id" translate="no" class="notranslate" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, user-scalable=no">
    <meta name="google" content="notranslate">
    <meta name="robots" content="noindex, nofollow">
    <meta name="format-detection" content="telephone=no, date=no, email=no, address=no">
    <meta name="theme-color" content="#022684">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <title>{{ $exam->title }} — KITAQ ONLINE</title>
    <script nonce="{{ Vite::cspNonce() }}">
        (function () { var t = null; try { t = localStorage.getItem('kq:theme'); } catch (e) {} if (!t) t = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'; document.documentElement.dataset.theme = t; })();
    </script>
    @vite(['resources/js/exam/exam-app.js'])
    <script nonce="{{ Vite::cspNonce() }}">
        window.KITAQ_EXAM = @json($examConfig);
    </script>
</head>
<body class="kitaq-exam @if($examConfig['largeFont']) kq-large @endif" data-kq>

{{-- 1. Konfirmasi & prapemeriksaan perangkat --}}
<section id="kq-confirm" class="kq-screen" data-kq>
    <img src="/images/kitaq-online-logo.png" alt="KITAQ ONLINE" class="kq-logo kq-logo-light">
    <img src="/images/kitaq-online-logo-dark.png" alt="KITAQ ONLINE" class="kq-logo kq-logo-dark">
    <p class="kq-sub">{{ $exam->subject }}</p>
    <h1>{{ $exam->title }}</h1>
    <div class="kq-kv">
        <div><small>Peserta</small><b>{{ $student->name }}</b></div>
        <div><small>NISN</small><b class="tabular">{{ $student->nisn }}</b></div>
        <div><small>Durasi</small><b class="tabular">{{ $exam->duration_minutes }} menit</b></div>
        <div><small>Soal</small><b class="tabular">{{ $exam->question_count }} soal</b></div>
    </div>
    <ul class="kq-rules">
        <li>Jangan keluar dari halaman ujian, membuka layar terpisah, atau jendela mengambang.</li>
        <li>Fitur terjemahan, ekstensi/asisten AI, dan keyboard bawaan HP tidak boleh dipakai. Jawaban isian diketik dengan Keyboard KITAQ.</li>
        <li>Pelanggaran ke-{{ $examConfig['shield']['maxWarnings'] + 1 }} mengunci ujian. Hanya pengawas yang dapat membuka.</li>
        <li>Jika sinyal putus, tetap kerjakan. Jawaban disimpan di HP dan dikirim saat online lagi.</li>
    </ul>
    <p class="kq-small kq-privacy">Yang dipantau selama ujian: aktivitas di halaman ujian (pindah aplikasi, layar terpisah, terjemahan, ekstensi), jenis perangkat &amp; browser, dan alamat IP — hanya untuk menjaga kejujuran ujian.</p>
    <div id="kq-precheck" class="kq-alert" hidden>
        <b>Perangkat belum siap:</b>
        <ul id="kq-precheck-list"></ul>
    </div>
    <div id="kq-precheck-ok" class="kq-ok" hidden>✓ Perangkat siap: browser diizinkan, layar tidak terbagi.</div>
    <button id="kq-start" type="button" class="kq-btn-primary">Saya Mengerti &amp; Mulai</button>
</section>

{{-- 2. Ruang ujian --}}
<main id="kq-exam" class="kq-exam-scroll" hidden data-kq>
    <div class="kq-watermark" aria-hidden="true" data-watermark="{{ $student->name }} · {{ $student->nisn }}"></div>
    <header class="kq-top">
        <div class="kq-top-inner">
            <div class="kq-top-l"><b>{{ $exam->title }}</b> <span id="kq-save" data-status="saved" aria-live="polite">Tersimpan</span></div>
            <div id="kq-timer" class="kq-timer" aria-label="Sisa waktu">--:--</div>
            <div class="kq-bar"><i id="kq-progress"></i></div>
        </div>
    </header>
    <div id="kq-conn" class="kq-conn" hidden></div>
    <article class="kq-q">
        <div id="kq-stimulus" class="kq-stim" hidden><b id="kq-stimulus-title">Bacaan</b><div id="kq-stimulus-text"></div><img id="kq-stimulus-img" alt="Gambar bacaan" hidden></div>
        <div class="kq-qno-row"><span id="kq-qno" class="kq-qno"></span><span id="kq-qtype" class="kq-qtype"></span></div>
        <div id="kq-qtext" class="kq-qtext"></div>
        <img id="kq-qimg" alt="Gambar soal" hidden>
        <div id="kq-audio" hidden></div>
        <div id="kq-options"></div>
        <div class="kq-tools">
            <button id="kq-doubt" type="button">Ragu-ragu</button>
            <button id="kq-font" type="button" aria-label="Ukuran huruf">A<sup>±</sup></button>
            <button id="kq-open-map" type="button">Peta soal</button>
        </div>
    </article>
    <nav class="kq-nav">
        <div class="kq-nav-inner">
            <button id="kq-prev" type="button">Sebelumnya</button>
            <button id="kq-next" type="button" class="kq-btn-primary">Berikutnya</button>
        </div>
    </nav>
</main>

{{-- Perbesar gambar soal/opsi (di bawah lapisan watermark agar tetap ber-watermark) --}}
<div id="kq-zoom" class="kq-zoom" hidden data-kq>
    <div class="kq-zoom-stage"><img id="kq-zoom-img" alt="Gambar diperbesar"></div>
    <div class="kq-zoom-bar">
        <button id="kq-zoom-out" type="button" aria-label="Perkecil">−</button>
        <span id="kq-zoom-level">100%</span>
        <button id="kq-zoom-in" type="button" aria-label="Perbesar">+</button>
        <button id="kq-zoom-close" type="button" class="kq-btn-primary">Tutup</button>
    </div>
</div>

{{-- Tirai privasi: menutup soal saat layar ujian tidak aktif (resources/js/exam/curtain.js) --}}
<div id="kq-curtain" class="kq-curtain" hidden aria-hidden="true" data-kq>
    <div class="kq-curtain-box">
        <div class="kq-curtain-ico" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
        </div>
        <b>Kembali ke halaman ujian</b>
        <p>Soal disembunyikan selama layar ujian tidak aktif.</p>
    </div>
</div>

{{-- Keyboard Virtual KITAQ --}}
<div id="kq-kb" data-kq hidden></div>

{{-- Peta soal --}}
<div id="kq-map-backdrop" class="kq-sheet-backdrop" hidden data-kq></div>
<div id="kq-map" class="kq-sheet" hidden data-kq role="dialog" aria-modal="true" aria-label="Peta soal">
    <div class="kq-grab"></div>
    <div class="kq-map-head"><b>Peta soal</b><span id="kq-map-count"></span></div>
    <div class="kq-legend"><span><i class="ans"></i>Dijawab</span><span><i class="dbt"></i>Ragu-ragu</span><span><i></i>Belum</span></div>
    <div class="kq-map-grid" id="kq-map-grid"></div>
    <button id="kq-finish" type="button" class="kq-btn-primary">Selesai &amp; Kumpulkan</button>
    <button id="kq-map-close" type="button" class="kq-btn-ghost">Tutup</button>
</div>

{{-- Konfirmasi kumpulkan (modal sendiri; jangan pakai confirm()) --}}
<div id="kq-submit-modal" class="kq-overlay kq-modal-ov" hidden data-kq role="dialog" aria-modal="true">
    <div class="kq-dialog">
        <div class="kq-big kq-big-info" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="38" height="38" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
        </div>
        <h2>Kumpulkan jawaban?</h2>
        <p id="kq-submit-info">Jawaban tidak bisa diubah setelah dikumpulkan.</p>
        <button id="kq-submit-ok" type="button" class="kq-btn-primary">Ya, kumpulkan</button>
        <button id="kq-submit-cancel" type="button" class="kq-btn-ghost">Periksa lagi</button>
    </div>
</div>

{{-- Status dari server --}}
<div class="kq-overlay warn" data-kq-overlay="warn" hidden data-kq>
    <div class="kq-big" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
    </div>
    <h2>Peringatan <span data-kq-warn-count></span></h2>
    <p data-kq-warn-reason></p>
    <div class="kq-count" data-kq-warn-bars></div>
    <button type="button" class="kq-btn-primary">Saya mengerti, lanjut</button>
</div>
<div class="kq-overlay lock" data-kq-overlay="lock" hidden data-kq>
    <div class="kq-big" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
    </div>
    <h2>Ujian dikunci</h2>
    <p data-kq-lock-reason></p>
    <p class="kq-who">{{ $student->name }} · NISN {{ $student->nisn }}</p>
    <p class="kq-small">Jawabanmu aman. Angkat tangan / hubungi pengawas untuk membuka kunci.</p>
</div>
<div class="kq-overlay off" data-kq-overlay="paused" hidden data-kq>
    <div class="kq-big" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/></svg>
    </div>
    <h2>Ujian dijeda pengawas</h2>
    <p>Tunggu sebentar. Waktu ujian tidak berkurang selama jeda.</p>
</div>
<div class="kq-overlay off" data-kq-overlay="blocked" hidden data-kq>
    <div class="kq-big" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="2" width="14" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>
    </div>
    <h2>Ujian aktif di perangkat/tab lain</h2>
    <p data-kq-blocked-reason>Tutup tab ini. Membuka ujian di dua tempat dicatat sebagai pelanggaran.</p>
    <button type="button" class="kq-btn-primary" data-kq-goto-token>Masukkan token lagi</button>
</div>

{{-- Penutup lokal (hilang otomatis bila kondisi kembali normal) --}}
<div class="kq-overlay block" data-kq-blocker="split" hidden data-kq>
    <h2>Layar terpisah terdeteksi</h2>
    <p>Tutup aplikasi lain / jendela mengambang agar ujian memenuhi seluruh layar. Kejadian ini sudah dicatat.</p>
</div>
<div class="kq-overlay block" data-kq-blocker="fullscreen" hidden data-kq>
    <h2>Kembali ke layar penuh</h2>
    <p>Kamu keluar dari layar penuh. Kejadian ini sudah dicatat.</p>
    <button type="button" class="kq-btn-primary">Kembali ke layar penuh</button>
</div>
<div class="kq-overlay block" data-kq-blocker="multitab" hidden data-kq>
    <h2>Ujian sudah terbuka di tab/jendela lain</h2>
    <p>Tutup tab ini. Membuka ujian di dua tempat dicatat sebagai pelanggaran.</p>
</div>

<div id="kq-toast" class="kq-toast" role="status" hidden data-kq></div>
</body>
</html>
