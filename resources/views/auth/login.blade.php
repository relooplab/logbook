@extends('layouts.auth')
@section('title', 'Masuk')
@section('auth-content')
    <h1 class="auth-title">Masuk</h1>
    @if ($errors->any())
        <div class="auth-alert" role="alert">{{ $errors->first() }}</div>
    @endif
    <form method="POST" action="{{ route('login.attempt') }}" class="auth-form">
        @csrf
        <div class="auth-field">
            <label for="email">Email / NIM / NIDN</label>
            <input type="text" name="email" id="email" required value="{{ old('email') }}" autofocus autocomplete="username"
                placeholder="Email, NIM, atau NIDN" class="auth-input">
        </div>
        @include('auth.partials.password', ['id' => 'password', 'label' => 'Kata sandi', 'placeholder' => 'Masukkan kata sandi', 'autocomplete' => 'current-password'])
        <div class="auth-row">
            <label class="auth-check"><input type="checkbox" name="remember"> Ingat saya</label>
            <a href="{{ route('password.request') }}">Lupa kata sandi?</a>
        </div>
        <button type="submit" class="auth-submit">Masuk</button>
    </form>
    <p class="auth-switch">Belum punya akun? <a href="{{ route('register') }}">Daftar</a>
        <span aria-hidden="true">·</span> <a href="{{ route('petunjuk.public') }}">Panduan</a></p>
    @if (!empty($adminContactEmail ?? null))
        <p class="auth-switch">Ada kendala? Hubungi <a href="mailto:{{ $adminContactEmail }}">kami</a></p>
    @endif
@endsection
