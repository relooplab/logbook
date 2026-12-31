@extends('layouts.auth')
@section('title', 'Lupa Kata Sandi')
@section('auth-content')
    <h1 class="auth-title">Lupa kata sandi?</h1>
    @if (session('status'))
        <div class="auth-alert auth-alert--success" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="auth-alert" role="alert">{{ $errors->first() }}</div>
    @endif
    <form method="POST" action="{{ route('password.email') }}" class="auth-form">
        @csrf
        <div class="auth-field">
            <label for="email">Email / NIM / NIDN</label>
            <input type="text" name="email" id="email" required value="{{ old('email') }}" autofocus autocomplete="email"
                placeholder="Email, NIM, atau NIDN" class="auth-input">
        </div>
        <button type="submit" class="auth-submit">Kirim tautan reset</button>
    </form>
    <a href="{{ route('login') }}" class="auth-back"><x-icon name="arrow-left" /> Kembali ke halaman masuk</a>
@endsection
