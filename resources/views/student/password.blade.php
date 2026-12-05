@extends('layouts.student')
@section('title', 'Ganti Password')
@section('content')
<div class="st-head">
    <img class="kq-logo-light" src="/images/kitaq-online-logo.png" alt="KITAQ ONLINE">
    <img class="kq-logo-dark" src="/images/kitaq-online-logo-dark.png" alt="KITAQ ONLINE">
    <button type="button" class="icon-btn" data-toggle-theme aria-label="Ganti tema terang/gelap">
        <svg class="ico" data-theme-icon="moon"><use href="#i-moon"/></svg>
        <svg class="ico" data-theme-icon="sun" hidden><use href="#i-sun"/></svg>
    </button>
</div>
<div class="pad">
    <div class="hello mb-4"><h2>Ganti password</h2><p>Sekolah mewajibkan password baru sebelum ujian. Password lama = tanggal lahir (DDMMYYYY).</p></div>
    @if ($errors->any())<div class="mt-3"><x-ui.alert tone="danger">{{ $errors->first() }}</x-ui.alert></div>@endif
    <div class="st-login-card">
        <form method="POST" action="{{ route('student.password.update') }}" data-once>
            @csrf
            <label class="lbl" for="current_password">Password lama</label>
            <div class="pw">
                <input id="current_password" name="current_password" type="password" class="input xl" required>
                <button type="button" data-toggle-password="current_password" aria-label="Tampilkan"><svg class="ico"><use href="#i-eye"/></svg></button>
            </div>
            <label class="lbl" for="password">Password baru (min. 6 karakter)</label>
            <div class="pw">
                <input id="password" name="password" type="password" class="input xl" required>
                <button type="button" data-toggle-password="password" aria-label="Tampilkan"><svg class="ico"><use href="#i-eye"/></svg></button>
            </div>
            <label class="lbl" for="password_confirmation">Ulangi password baru</label>
            <div class="pw">
                <input id="password_confirmation" name="password_confirmation" type="password" class="input xl" required>
                <button type="button" data-toggle-password="password_confirmation" aria-label="Tampilkan"><svg class="ico"><use href="#i-eye"/></svg></button>
            </div>
            <button type="submit" class="btn btn-primary btn-xl" style="margin-top:20px">Simpan Password Baru</button>
        </form>
    </div>
    <form method="POST" action="{{ route('student.logout') }}" class="mt-3">@csrf<button class="btn btn-ghost w-full">Keluar</button></form>
</div>
@endsection
