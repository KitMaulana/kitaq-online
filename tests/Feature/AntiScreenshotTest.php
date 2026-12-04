<?php

/*
| Lapisan anti-screenshot (best effort): tirai privasi saat layar kehilangan fokus + watermark dinamis
| di atas kartu soal + blok cetak. Halaman web tidak bisa memblokir screenshot Power+Volume.
*/

beforeEach(function () {
    $this->schedule = examSchedule();
    $this->attempt = startedAttempt($this, $this->schedule);
});

it('ruang ujian memuat tirai privasi, watermark siswa, dan konfigurasi tirai aktif', function () {
    $html = $this->get("/ujian/{$this->schedule->id}/kerjakan")->assertOk()->getContent();

    expect($html)->toContain('id="kq-curtain"')->toContain('Soal disembunyikan selama layar ujian tidak aktif')
        ->toContain('class="kq-watermark"')->toContain('"curtainOnBlur":true')
        // tetap tanpa field teks / dialog bawaan
        ->not->toMatch('/<input\b/i')->not->toContain('alert(')->not->toContain('confirm(');
    $student = $this->attempt->student;
    expect($html)->toContain('data-watermark="' . e($student->name) . ' · ' . $student->nisn . '"');
});

it('tirai bisa dimatikan lewat KITAQ_CURTAIN', function () {
    config(['kitaq.shield.curtain_on_blur' => false]);
    $this->get("/ujian/{$this->schedule->id}/kerjakan")->assertOk()->assertSee('"curtainOnBlur":false', false);
});

it('watermark berada di atas kartu soal dan halaman ujian tidak bisa dicetak', function () {
    $css = file_get_contents(resource_path('css/exam.css'));
    preg_match('/\.kq-watermark \{[^}]*z-index:\s*(\d+)/', $css, $wm);
    preg_match('/\.kq-q \{[^}]*z-index:\s*(\d+)/', $css, $q);
    preg_match('/\.kq-curtain \{[^}]*z-index:\s*(\d+)/', $css, $cur);
    expect((int) $wm[1])->toBeGreaterThan((int) $q[1])
        ->and((int) $cur[1])->toBeGreaterThanOrEqual(60)
        ->and($css)->toContain('@media print')->toContain('pointer-events: none');

    $js = file_get_contents(resource_path('js/exam/curtain.js'));
    expect($js)->toContain("addEventListener('blur'")->toContain('beforeprint')->toContain('document.hasFocus()')
        ->toContain('seenFocus');

    // Watermark = ubin SVG berulang (bukan ::before yang dulu tergeser ke luar layar sehingga tak terlihat).
    expect($css)->not->toContain('.kq-watermark::before')->toContain('background-repeat: repeat')
        ->and($js)->toContain('watermark.style.backgroundImage')->toContain('export function watermarkTile(name, sub');
});

it('ubin watermark memuat nama dan NISN utuh dalam dua baris yang muat di layar HP', function () {
    $node = trim((string) shell_exec('node --version 2>&1'));
    if (! str_starts_with($node, 'v')) {
        $this->markTestSkipped('Node tidak tersedia');
    }
    $mod = 'file:///' . str_replace('\\', '/', resource_path('js/exam/curtain.js'));
    $script = "import('{$mod}').then(({watermarkTile}) => { const a = watermarkTile('Muhammad Rizky Ramadhan Syahputra', '0081234599 · 08:15'); const b = watermarkTile('Ani <&> Q', '1'); console.log(JSON.stringify({w: a.w, h: a.h, svg: a.svg, esc: b.svg})); })";
    $out = json_decode((string) shell_exec('node -e ' . escapeshellarg($script) . ' 2>&1'), true);

    expect($out)->toBeArray()
        ->and($out['svg'])->toContain('Muhammad Rizky Ramadhan Syahputra')->toContain('0081234599 · 08:15')->toContain('<tspan')
        ->and($out['w'])->toBeLessThanOrEqual(400)          // muat di HP selebar 400 px
        ->and($out['esc'])->toContain('Ani &lt;&amp;&gt; Q')->not->toContain('<&>');
});
