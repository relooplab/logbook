@extends('layouts.focus')

@section('title', 'Anotasi Materi · '.$submission->jenisLabel())

@section('head')
    {{-- Viewer anotasi yang sama dengan logbook, dalam mode materi seminar. --}}
    @vite(['resources/js/pdf-viewer.jsx'])
@endsection

@section('content')
    <div id="pdf-viewer-root" class="h-full"></div>
@endsection

@section('scripts')
    <script>
        window.PDF_VIEWER_DATA = {{ \Illuminate\Support\Js::from($config) }};
    </script>
@endsection
