<?php

namespace Botble\RealEstate\Models;

use Botble\Base\Models\BaseModel;

class Currency extends BaseModel
{
    /**
     * The database table used by the model.
     *
     * @var string
     */
    protected $table = 're_currencies';

    /**
     * @var array
     */
    protected $fillable = [
        'title',
        'symbol',
        'flag',
        'is_prefix_symbol',
        'order',
        'decimals',
        'is_default',
        'show_in_price_tooltip',
        'exchange_rate',
    ];

    /**
     * @var array
     */
    protected $casts = [
        'rate_synced_at' => 'datetime',
        'show_in_price_tooltip' => 'boolean',
    ];

    protected static function booted()
    {
        // A rate changed by hand (admin form, settings page) is no longer the
        // feed's value: clear rate_synced_at so the next currency:update-rates
        // run replaces it without the 50% safety check. The command sets both
        // fields together, so its own saves keep the timestamp.
        static::saving(function (Currency $currency) {
            if ($currency->isDirty('exchange_rate') && ! $currency->isDirty('rate_synced_at')) {
                $currency->rate_synced_at = null;
            }
        });
    }
}
