<?php

namespace Botble\RealEstate\Providers;

use Botble\RealEstate\Listeners\ApplyPendingFavourite;
use Botble\RealEstate\Listeners\EnhancePropertyImageListener;
use Botble\RealEstate\Listeners\UpdatedContentListener;
use Botble\Base\Events\UpdatedContentEvent;
use Botble\Media\Events\MediaFileUploaded;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event listener mappings for the application.
     *
     * @var array
     */
    protected $listen = [
        UpdatedContentEvent::class => [
            UpdatedContentListener::class,
        ],
        MediaFileUploaded::class => [
            EnhancePropertyImageListener::class,
        ],
        // Saves a favourite clicked while logged out, once the visitor logs in.
        Login::class => [
            ApplyPendingFavourite::class,
        ],
    ];
}
