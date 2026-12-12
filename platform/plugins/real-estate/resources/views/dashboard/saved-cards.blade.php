{{--
    Favourite Properties + Notes count cards on the member and agent
    dashboards (member/dashboard/index, account/dashboard/index). Same card
    markup as the property-status cards above them.
    Expects $favouritesUrl, $notesUrl, $favouriteCount, $noteCount.
--}}
<div class="row">
    <div class="col-md-4 mb-3">
        <a href="{{ $favouritesUrl }}" class="text-decoration-none d-block h-100">
            <div class="agent-primary-text h-100">
                <div class="br2 pa3 bg-white card-hover p-4 h-100" style="box-shadow: 0 1px 1px #ccc;">
                    <div class="media-body">
                        <div class="f3">
                            <span class="fw6"><i class="far fa-heart"></i></span>
                            <span class="fr">{{ number_format($favouriteCount) }}</span>
                        </div>
                        <h5 class="black-text text-right">{{ __('Favourite Properties') }}</h5>
                    </div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-md-4 mb-3">
        <a href="{{ $notesUrl }}" class="text-decoration-none d-block h-100">
            <div class="agent-primary-text h-100">
                <div class="br2 pa3 bg-white card-hover p-4 h-100" style="box-shadow: 0 1px 1px #ccc;">
                    <div class="media-body">
                        <div class="f3">
                            <span class="fw6"><i class="far fa-sticky-note"></i></span>
                            <span class="fr">{{ number_format($noteCount) }}</span>
                        </div>
                        <h5 class="black-text text-right">{{ __('Notes') }}</h5>
                    </div>
                </div>
            </div>
        </a>
    </div>
</div>
