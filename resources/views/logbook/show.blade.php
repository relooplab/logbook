@extends('layouts.app')

@section('title', 'Detail Entri')

@section('content')
@if (! empty($studentDetail))
@include('logbook.partials.student-detail.page', ['detail' => $studentDetail])
@else
@include('logbook.partials.lecturer-detail.page', ['detail' => $lecturerDetail])
@endif
@endsection

@section('scripts')
@include('logbook.partials.student-detail.script')
@if (empty($studentDetail))
@include('logbook.partials.lecturer-detail.script')
@if (! empty($reviewWorkspace))
    @vite(['resources/js/review-workspace.jsx'])
@endif
@if ($lecturerDetail['can_review'])
@if (! empty($reviewWorkspace))<noscript>@endif
@include('logbook.partials.review.decision-script')
@if (! empty($reviewWorkspace))</noscript>@endif
@endif
@endif
@endsection
