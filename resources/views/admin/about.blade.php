@extends('layouts.admin', ['title' => 'Tentang KITAQ'])
@section('content')
    <x-ui.page-header title="Tentang KITAQ ONLINE" subtitle="KITA Assessment & Question — versi online" :crumbs="['Dashboard' => route('admin.dashboard'), 'Tentang KITAQ']" />
    <div class="grid g-2b">
        <x-ui.card>
            <img src="/images/kitaq-online-logo.png" alt="KITAQ ONLINE" style="width:260px;max-width:100%" class="mb-5 kq-logo-light">
            <img src="/images/kitaq-online-logo-dark.png" alt="KITAQ ONLINE" style="width:260px;max-width:100%" class="mb-5 kq-logo-dark">
            <dl class="kv-list">
                <dt>Versi</dt><dd>{{ kitaq_version() }}</dd>
                <dt>Framework</dt><dd>Laravel {{ app()->version() }}</dd>
                <dt>PHP</dt><dd>{{ PHP_VERSION }}</dd>
                <dt>Realtime</dt><dd>Polling HTTP ({{ config('kitaq.realtime.monitor_poll_sec') }} dtk)</dd>
                <dt>Sekolah</dt><dd>{{ school('school_name') }}</dd>
            </dl>
        </x-ui.card>
        <x-ui.card title="CiptaKita.id">
            <img src="/images/ciptakita-mark.png" alt="CiptaKita.id" style="width:60px" class="mb-3">
            <p class="font-semibold">Solusi Digitalmu, dari kita!</p>
            <p class="muted text-sm mt-2 leading-relaxed">KITAQ ONLINE adalah ujian online anti-contek untuk HP &amp; laptop: login NISN + tanggal lahir, token ujian berganti, KITAQ Shield, dan Keyboard Virtual KITAQ.</p>
            <p class="muted text-sm mt-2 leading-relaxed">Keterbatasan web (tangkapan layar, HP kedua, asisten AI tingkat sistem) dijelaskan di Spesifikasi Bagian 4 — tetap butuh pengawasan ruang.</p>
        </x-ui.card>
    </div>
@endsection
