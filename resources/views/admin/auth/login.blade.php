@extends('layouts.guest')
@section('title', 'Masuk Staf')
@section('content')
    <div class="flex items-center gap-3 mb-5 pb-4" style="border-bottom:1px solid var(--border)">
        <span class="avatar" style="width:42px;height:42px;border-radius:12px">
            <x-ui.icon name="school" />
        </span>
        <div class="min-w-0">
            <h1 class="text-lg font-bold leading-tight">Masuk Staf</h1>
            <p class="muted text-xs truncate">Admin, operator, guru &amp; pengawas · {{ school('school_name') }}</p>
        </div>
    </div>

    @if (session('status'))<x-ui.alert tone="info">{{ session('status') }}</x-ui.alert>@endif

    <form method="POST" action="{{ route('admin.login.submit') }}" class="space-y-4" data-once>
        @csrf
        <x-ui.input name="login" label="Username atau email" icon="user" value="{{ old('login') }}" autocomplete="username" placeholder="Masukkan username / email" required autofocus />
        <div class="field">
            <label for="password">Password</label>
            <div class="pw input-ico">
                <x-ui.icon name="lock" />
                <input id="password" name="password" type="password" class="input" autocomplete="current-password" placeholder="••••••••••" required>
                <button type="button" data-toggle-password="password" aria-label="Tampilkan"><svg class="ico"><use href="#i-eye"/></svg></button>
            </div>
        </div>
        <button type="submit" class="btn btn-primary w-full lg">Masuk ke Dashboard</button>
    </form>
    <div class="text-center mt-5 pt-4" style="border-top:1px solid var(--border)">
        <a href="{{ route('student.login') }}" class="text-sm font-semibold inline-flex items-center gap-1.5">
            <x-ui.icon name="chevl" size="sm" />Halaman login siswa
        </a>
    </div>
@endsection
