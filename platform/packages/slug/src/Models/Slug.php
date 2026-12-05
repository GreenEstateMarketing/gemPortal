<?php

namespace Botble\Slug\Models;

use Botble\Base\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Slug extends BaseModel
{
    /**
     * The database table used by the model.
     *
     * @var string
     */
    protected $table = 'slugs';

    /**
     * @var array
     */
    protected $fillable = [
        'key',
        'reference_type',
        'reference_id',
        'prefix',
    ];

    /**
     * Keep a record of every key a slug used to have, so old links to a
     * renamed record can 301 to its new URL (see SlugRedirect::targetUrl()).
     */
    protected static function booted()
    {
        static::updating(function (Slug $slug) {
            $oldKey = $slug->getOriginal('key');

            if (! $slug->isDirty('key') || ! $oldKey || ! SlugRedirect::tableExists()) {
                return;
            }

            SlugRedirect::query()->updateOrCreate([
                'old_key' => $oldKey,
                'prefix' => $slug->getOriginal('prefix'),
                'reference_type' => $slug->reference_type,
            ], [
                'reference_id' => $slug->reference_id,
            ]);
        });

        // A key that is live again (renamed back, or re-used) is no longer
        // an old one for that prefix - the real slug always wins.
        static::saved(function (Slug $slug) {
            if (SlugRedirect::tableExists()) {
                SlugRedirect::query()
                    ->where('old_key', $slug->key)
                    ->where('prefix', $slug->prefix)
                    ->where('reference_type', $slug->reference_type)
                    ->delete();
            }
        });
    }

    /**
     * @return BelongsTo
     */
    public function reference()
    {
        return $this->morphTo();
    }
}
