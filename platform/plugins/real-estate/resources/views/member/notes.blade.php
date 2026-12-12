@extends('plugins/real-estate::member.layouts.member_skeleton')
@section('content')
    <div class="page-content" style="background: none">
        <div class="row full-with-row">
            @include('plugins/real-estate::member.dashboard.sidebar')
            <div class="col-12 col-md-9 col-xl-10 pt-5 pr-md-5 mb-5 sidebar-inner-pages">
                @include('plugins/real-estate::notes.table', ['notes' => $notes])
            </div>
        </div>
    </div>
@endsection
@push('styles')
    {{-- Table layout shared with Favourite Properties (dashboard/property-cells) --}}
    <link rel="stylesheet" href="{{ asset('css/property-favourites.css') }}?v={{ @filemtime(public_path('css/property-favourites.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/property-notes.css') }}?v={{ @filemtime(public_path('css/property-notes.css')) }}">
@endpush
@push('scripts')
    <script src="{{ asset('js/property-notes.js') }}?v={{ @filemtime(public_path('js/property-notes.js')) }}"></script>
@endpush
