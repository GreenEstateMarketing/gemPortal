@extends('plugins/real-estate::account.layouts.skeleton')
@section('content')
    <div class="dashboard crop-avatar">
        <div class="">
            <div class="row full-with-row">
                @include('plugins/real-estate::account.dashboard.sidebar')
                <div class="col-md-9 mb-3 col-xl-10 pt-5 pr-5 sidebar-inner-pages">
                    {!! apply_filters(ACCOUNT_TOP_STATISTIC_FILTER, null) !!}
                    <div class="container ">
                        @if (!auth('account')->user()->canPost())
                            <div class="alert alert-warning">{{ trans('plugins/real-estate::package.add_credit_warning') }}
                                <a href="{{ route('public.account.packages') }}">{{ trans('plugins/real-estate::package.add_credit') }}</a>
                            </div>
                        @endif

                    </div>
                    <br>
                    <div class="row">
                        <div class="col-md-4">
                            <a href="/account/properties?filter_table_id=plugins-real-estate-properties&class=Botble%5CRealEstate%5CTables%5CAccountPropertyTable&filter_columns%5B%5D=re_properties.moderation_status&filter_operators%5B%5D=%3D&filter_values%5B%5D=approved" class="text-decoration-none">
                                <div class="agent-primary-text">
                                    <div class="br2 pa3 mb3 card-hover card-active p-4"
                                         style="box-shadow: 0 1px 1px #ccc;">
                                        <div class="media-body">
                                            <div class="f3">
                                                <span class="fw6"><i class="far fa-check-circle"></i></span>
                                                <span class="fr">{{ $propertyCounts[\Botble\RealEstate\Enums\ModerationStatusEnum::APPROVED] ?? 0 }}</span>
                                            </div>
                                            <h5 class="black-text text-right">{{ trans('plugins/real-estate::dashboard.approved_properties') }}</h5>
                                        </div>
                                    </div>
                                </div>
                            </a>
                        </div>
                        <div class="col-md-4">
                            <a href="/account/properties?filter_table_id=plugins-real-estate-properties&class=Botble%5CRealEstate%5CTables%5CAccountPropertyTable&filter_columns%5B%5D=re_properties.moderation_status&filter_operators%5B%5D=%3D&filter_values%5B%5D=pending" class="text-decoration-none">
                                <div class="agent-primary-text">
                                    <div class="br2 pa3 bg-white mb3 card-hover p-4"
                                         style="box-shadow: 0 1px 1px #ccc;">
                                        <div class="media-body">
                                            <div class="f3">
                                                <span class="fw6"><i class="fas fa-user-clock"></i></span>
                                                <span class="fr">{{ $propertyCounts[\Botble\RealEstate\Enums\ModerationStatusEnum::PENDING] ?? 0 }}</span>
                                            </div>
                                            <h5 class="black-text text-right">{{ trans('plugins/real-estate::dashboard.pending_approve_properties') }}</h5>
                                        </div>
                                    </div>
                                </div>
                            </a>
                        </div>
                        <div class="col-md-4">
                            <a href="/account/properties?filter_table_id=plugins-real-estate-properties&class=Botble%5CRealEstate%5CTables%5CAccountPropertyTable&filter_columns%5B%5D=re_properties.moderation_status&filter_operators%5B%5D=%3D&filter_values%5B%5D=rejected" class="text-decoration-none">
                                <div class="agent-primary-text">
                                    <div class="br2 pa3 bg-white mb3 card-hover p-4"
                                         style="box-shadow: 0 1px 1px #ccc;">
                                        <div class="media-body">
                                            <div class="f3">
                                                <span class="fw6"><i class="far fa-edit"></i></span>
                                                <span class="fr">{{ $propertyCounts[\Botble\RealEstate\Enums\ModerationStatusEnum::REJECTED] ?? 0 }}</span>
                                            </div>
                                            <h5 class="black-text text-right">{{ trans('plugins/real-estate::dashboard.rejected_properties') }}</h5>
                                        </div>
                                    </div>
                                </div>
                            </a>
                        </div>
                    </div>
                    @include('plugins/real-estate::dashboard.saved-cards', [
                        'favouritesUrl' => route('public.account.favourites'),
                        'notesUrl' => route('public.account.notes'),
                        'favouriteCount' => $favouriteCount,
                        'noteCount' => $noteCount,
                    ])

                    <div id="app-real-estate">
                        <activity-log-component default-active-tab="activity-logs"></activity-log-component>
                    </div>
                </div>
            </div>
        </div>
        @include('plugins/real-estate::account.modals.avatar')
    </div>
@endsection
@push('styles')
    <link rel="stylesheet" href="{{ asset('custom/css/dashboard-home.css') }}?v={{ @filemtime(public_path('custom/css/dashboard-home.css')) }}">
@endpush
