@extends('layouts.auth')
@section('title', 'Daftar')
@section('column-attributes', 'data-selected-role=mahasiswa')
@section('auth-content')
    <h1 class="auth-title">Daftar</h1>
    @if ($errors->any())
        <div class="auth-alert" role="alert">
            @foreach ($errors->all() as $e)
                <p>{{ $e }}</p>
            @endforeach
        </div>
    @endif

    {{-- Pemilih peran: kartu Mahasiswa / Dosen. --}}
    <div id="role-cards" class="auth-roles" role="radiogroup" aria-label="Pilih peran pendaftaran">
        <button type="button" data-role="mahasiswa" id="role-mahasiswa" role="radio" aria-checked="true" class="auth-role">
            <span class="auth-role-head"><x-icon name="graduation-cap" /> Mahasiswa</span>
            <span class="auth-role-desc">Catat logbook bimbingan TA/KP</span>
            <span class="auth-role-dot" aria-hidden="true"><x-icon name="check" /></span>
        </button>
        <button type="button" data-role="dosen" id="role-dosen" role="radio" aria-checked="false" class="auth-role">
            <span class="auth-role-head"><x-icon name="users" /> Dosen</span>
            <span class="auth-role-desc">Bimbing &amp; nilai mahasiswa</span>
            <span class="auth-role-dot" aria-hidden="true"><x-icon name="check" /></span>
        </button>
    </div>
    <p id="role-hint" class="auth-role-hint">Setelah verifikasi email, isi NIM dan pilih dosen pembimbing Anda.</p>

    <form method="POST" action="{{ route('register') }}" class="auth-form auth-form--compact">
        @csrf
        <input type="hidden" name="role" id="role-input" value="mahasiswa">
        <div class="auth-field">
            <label for="name">Nama</label>
            <input type="text" name="name" id="name" required value="{{ old('name') }}" autocomplete="name"
                placeholder="Nama lengkap" class="auth-input">
        </div>
        <div class="auth-field">
            <label for="email">Email</label>
            <input type="email" name="email" id="email" required value="{{ old('email') }}" autocomplete="email"
                placeholder="nama@kampus.ac.id" class="auth-input">
        </div>
        @include('auth.partials.password', ['id' => 'password', 'label' => 'Kata sandi', 'placeholder' => 'Masukkan kata sandi', 'autocomplete' => 'new-password', 'minlength' => 6, 'help' => 'Gunakan minimal 6 karakter.'])
        @include('auth.partials.password', ['id' => 'password_confirmation', 'label' => 'Konfirmasi kata sandi', 'placeholder' => 'Ulangi kata sandi', 'autocomplete' => 'new-password', 'minlength' => 6])
        <button type="submit" id="submit-btn" class="auth-submit">Daftar akun</button>
    </form>
    <p class="auth-switch auth-switch--tight">Sudah punya akun? <a href="{{ route('login') }}">Masuk</a>
        <span aria-hidden="true">·</span> <a href="{{ route('petunjuk.public') }}">Panduan</a></p>
    @if (!empty($adminContactEmail ?? null))
        <p class="auth-switch">Ada kendala? Hubungi <a href="mailto:{{ $adminContactEmail }}">kami</a></p>
    @endif
@endsection

@section('auth-scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var roleInput = document.getElementById('role-input');
            var roleHint = document.getElementById('role-hint');
            var roleCards = document.getElementById('role-cards');

            if (!roleInput || !roleCards) return;

            function setRole(role) {
                roleInput.value = role;
                roleCards.closest('.auth-column').dataset.selectedRole = role;
                roleCards.querySelectorAll('.auth-role').forEach(function (card) {
                    card.setAttribute('aria-checked', String(card.dataset.role === role));
                });
                roleHint.textContent = role === 'dosen'
                    ? 'Setelah daftar, lengkapi afiliasi institusi dan NIDN Anda di halaman profil.'
                    : 'Setelah verifikasi email, isi NIM dan pilih dosen pembimbing Anda.';
            }

            roleCards.addEventListener('click', function (e) {
                var card = e.target.closest('.auth-role');
                if (card) setRole(card.dataset.role);
            });

            // Pertahankan peran yang dipilih saat ada error validasi.
            var oldRole = @json(old('role', 'mahasiswa'));
            setRole(oldRole === 'dosen' ? 'dosen' : 'mahasiswa');
        });
    </script>
@endsection
