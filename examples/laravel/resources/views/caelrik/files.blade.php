@extends('caelrik.layout')

@section('title', 'File manager')

{{-- The File Manager is the only component that needs jQuery. --}}
@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/jquery@4.0.0/dist/jquery.min.js" defer></script>
@endpush

@section('content')
    <x-caelrik :component="$fileManager" />
@endsection
