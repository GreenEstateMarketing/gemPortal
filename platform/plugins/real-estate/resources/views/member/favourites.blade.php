@extends('plugins/real-estate::member.layouts.member_skeleton')
@section('content')
    <div class="page-content" style="background: none">
        <div class="row full-with-row">
            @include('plugins/real-estate::member.dashboard.sidebar')
            <div class="col-12 col-md-9 col-xl-10 pt-5 pr-md-5 mb-5 sidebar-inner-pages">
                @include('plugins/real-estate::favourites.table', ['favourites' => $favourites])
            </div>
        </div>
    </div>
@endsection
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/property-favourites.css') }}?v={{ @filemtime(public_path('css/property-favourites.css')) }}">
@endpush
@push('scripts')
    <script src="{{ asset('js/property-favourites.js') }}?v={{ @filemtime(public_path('js/property-favourites.js')) }}"></script>
@endpush
