@extends('plugins/real-estate::member.layouts.member_skeleton')
@section('content')
<div class="page-content" style="background: none">
    <div class="row full-with-row ">
        @include('plugins/real-estate::member.dashboard.sidebar')
        <div class="col-md-9 col-xl-10 pt-5 pr-5 sidebar-inner-pages">
            <div class="table-wrapper dashboard-table">
                @if ($table->isHasFilter())
                    <div class="table-configuration-wrap" @if (request()->has('filter_table_id')) style="display: block;" @endif>
                        <span class="configuration-close-btn btn-show-table-options"><i class="fa fa-times"></i></span>
                        {!! $table->renderFilter() !!}
                    </div>
                @endif
                <div class="portlet light bordered portlet-no-padding">
                    <div class="portlet-title">
                        <div class="caption">
                            <div class="wrapper-action">
                                @if ($actions)
                                    <div class="btn-group">
                                        <a class="btn btn-secondary dropdown-toggle" href="#" data-toggle="dropdown">{{ trans('core/table::general.bulk_actions') }}
                                        </a>
                                        <ul class="dropdown-menu">

                                            @foreach ($actions as $action)
                                                <li>
                                                    {!! $action !!}
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                                @if ($table->isHasFilter())
                                    <button class="btn btn-primary btn-show-table-options">{{ trans('core/table::general.filters') }}</button>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="portlet-body">
                        {!! Theme::partial('property-rating', ['type' => 'property','rating' =>1,'data' =>'rating']) !!}
                        <div class="table-responsive @if ($actions) table-has-actions @endif @if ($table->isHasFilter()) table-has-filter @endif">
                            @section('main-table')
                                {!! $dataTable->table(compact('id', 'class'), false) !!}
                            @show
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<div class="dashboard-table-modals">
@include('core/table::modal')
@include('core/table::partials.modal-item', [
    'type' => 'info',
    'name' => 'modal-confirm-renew',
    'title' => __('Renew confirmation'),
    'content' => __('Are you sure you want to renew this property, it will takes 1 credit from your credits'),
    'action_name' => __('Yes'),
    'action_button_attributes' => [
        'class' => 'button-confirm-renew',
    ],
])
</div>
@endsection
@push('styles')
    <link rel="stylesheet" href="{{ asset('custom/css/dashboard-table.css') }}?v={{ @filemtime(public_path('custom/css/dashboard-table.css')) }}">
@endpush
@push('scripts')
    <script type="text/javascript" src="{{ URL::asset ('js/alert.js') }}"></script>
    <script type="text/javascript" src="{{ URL::asset ('js/real-member-user.js') }}?v={{ @filemtime(public_path('js/real-member-user.js')) }}"></script>
    {!! $dataTable->scripts() !!}
@endpush
