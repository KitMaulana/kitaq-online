@extends('layouts.student')
@section('title', 'Masuk')
@section('content')
<div class="st-head" style="justify-content:flex-end">
    <button type="button" class="icon-btn" data-toggle-theme aria-label="Ganti tema terang/gelap" title="Ganti tema">
        <svg class="ico" data-theme-icon="moon"><use href="#i-moon"/></svg>
        <svg class="ico" data-theme-icon="sun" hidden><use href="#i-sun"/></svg>
    </button>
</div>
<div class="pad login" style="padding-top:4px">
    <img class="lg-logo kq-logo-light" src="/images/kitaq-online-logo.png" alt="KITAQ ONLINE">
    <img class="lg-logo kq-logo-dark" src="/images/kitaq-online-logo-dark.png" alt="KITAQ ONLINE">

    <div class="school">
        @if (school('school_logo'))
            <img src="{{ route('school.logo') }}" alt="Logo sekolah">
        @else
            <span class="avatar" style="width:42px;height:42px;border-radius:11px"><svg class="ico"><use href="#i-school"/></svg></span>
        @endif
        <div class="min-w-0"><b>{{ school('school_name') }}</b><small class="truncate block">Ujian Online · {{ site_host() }}</small></div>
    </div>

    @if ($errors->any())
        <x-ui.alert tone="danger">{{ $errors->first() }}</x-ui.alert>
    @endif

    <div class="st-login-card">
        <form method="POST" action="{{ route('student.login.submit') }}" data-once autocomplete="off">
            @csrf
            <label class="lbl" for="nisn">NISN</label>
            <input id="nisn" name="nisn" class="input xl" inputmode="numeric" pattern="[0-9 ]*" maxlength="12" value="{{ old('nisn') }}" placeholder="10 digit NISN" required autofocus>

            <label class="lbl" for="password">Tanggal lahir</label>
            <div class="pw">
                <input id="password" name="password" type="password" class="input xl" inputmode="numeric" maxlength="12" placeholder="DDMMYYYY" required>
                <button type="button" data-toggle-password="password" aria-label="Tampilkan"><svg class="ico"><use href="#i-eye"/></svg></button>
            </div>
            <span class="st-hint">Format <b>DDMMYYYY</b> · contoh lahir 20 Oktober 2008 → <b>20102008</b></span>

            <button type="submit" class="btn btn-primary btn-xl" style="margin-top:18px">Masuk ke Ujian</button>
        </form>
    </div>

    <div class="st-actions-grid">
        <a class="st-util-btn" href="/cek-perangkat">
            <span class="ic tone-info"><svg class="ico sm"><use href="#i-shield"/></svg></span>
            <span>Cek perangkat<small class="block muted font-normal">Uji kesiapan HP</small></span>
        </a>
        <a class="st-util-btn" href="{{ route('student.install') }}">
            <span class="ic tone-brand"><svg class="ico sm"><use href="#i-phone"/></svg></span>
            <span>Pasang aplikasi<small class="block muted font-normal">Layar Utama HP</small></span>
        </a>
    </div>
    <p class="by" style="padding-top:18px">by <b>CiptaKita.id</b></p>
</div>
@endsection
