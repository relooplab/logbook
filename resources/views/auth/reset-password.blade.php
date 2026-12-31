@extends('layouts.auth')
@section('title', 'Reset Kata Sandi')
@section('auth-content')
    <h1 class="auth-title">Reset kata sandi</h1>
    @if ($errors->any())
        <div class="auth-alert" role="alert">{{ $errors->first() }}</div>
    @endif
    <form method="POST" action="{{ route('password.update') }}" class="auth-form auth-form--compact">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="auth-field">
            <label for="email">Email</label>
            <input type="email" name="email" id="email" required value="{{ $email ?? old('email') }}" autocomplete="email"
                placeholder="nama@kampus.ac.id" class="auth-input">
        </div>
        @include('auth.partials.password', ['id' => 'password', 'label' => 'Kata sandi baru', 'placeholder' => 'Masukkan kata sandi baru', 'autocomplete' => 'new-password', 'minlength' => 6, 'help' => 'Gunakan minimal 6 karakter.'])
        @include('auth.partials.password', ['id' => 'password_confirmation', 'label' => 'Konfirmasi kata sandi', 'placeholder' => 'Ulangi kata sandi', 'autocomplete' => 'new-password', 'minlength' => 6])
        <button type="submit" class="auth-submit">Simpan kata sandi</button>
    </form>
    <a href="{{ route('login') }}" class="auth-back"><x-icon name="arrow-left" /> Kembali ke halaman masuk</a>
@endsection
