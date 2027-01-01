@extends('layouts.app')

@section('title', 'Profil Akademik')

@section('content')
@php
    $lanjutKeTa = $kp && in_array($kp->fase, ['laporan', 'seminar_kp', 'selesai'], true) && $programs->where('jenis', 'ta')->isEmpty();
@endphp
<div class="profile-workspace space-y-6">
    <header>
        <h1 class="font-heading text-page font-semibold text-text-primary">Profil Akademik</h1>
        <p class="mt-1 text-sm text-text-secondary">Program TA/KP, pembimbing, penguji, dan kelompok Anda.</p>
    </header>

    @if ($errors->any())
        <div role="alert" class="rounded-xl border border-status-danger/20 bg-status-danger/10 p-4 text-sm text-status-danger"><ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <div class="academic-workspace-grid">
        @include('profile.partials.program-card', [
            'program' => $ta,
            'jenis' => 'ta',
            'icon' => 'graduation-cap',
            'title' => 'Tugas Akhir',
            'subtitle' => 'Program Tugas Akhir (TA) Anda.',
        ])
        @include('profile.partials.program-card', [
            'program' => $kp,
            'jenis' => 'kp',
            'icon' => 'briefcase',
            'title' => 'Kerja Praktik',
            'subtitle' => 'Program Kerja Praktik (KP) Anda.',
        ])
    </div>
</div>
@endsection
