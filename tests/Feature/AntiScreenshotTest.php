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
});
