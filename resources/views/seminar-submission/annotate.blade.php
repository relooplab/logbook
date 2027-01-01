@extends('layouts.focus')

@section('title', 'Anotasi Materi · '.$submission->jenisLabel())

@section('head')
    @vite(['resources/js/seminar-annotator.jsx'])
@endsection

@section('content')
    <div id="seminar-annotator-root" class="h-[100dvh]"></div>
@endsection

@section('scripts')
    <script>
        window.SEMINAR_ANNOTATOR = {{ \Illuminate\Support\Js::from($config) }};
    </script>
@endsection
