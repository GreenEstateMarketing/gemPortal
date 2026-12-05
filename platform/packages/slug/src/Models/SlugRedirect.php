<?php

namespace Botble\Slug\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * A slug a record used to have (see Slug::booted()). Lets public routes
 * 301 an old link to the record's current URL after it has been renamed.
 */
class SlugRedirect extends Model
{
    protected $table = 'slug_redirects';

    protected $fillable = ['old_key', 'prefix', 'reference_type', 'reference_id'];

    /**
     * Current URL of whatever record used to live at $key, or null when
     * there is none (never existed, or the record has since been deleted).
     */
    public static function targetUrl(string $key, string $referenceType, ?string $prefix = null): ?string
    {
        if (! self::tableExists()) {
            return null;
        }

        $redirect = static::query()
            ->where('old_key', $key)
            ->where('reference_type', $referenceType)
            ->where(function ($query) use ($prefix) {
                $prefix === null || $prefix === ''
                    ? $query->whereNull('prefix')->orWhere('prefix', '')
                    : $query->where('prefix', $prefix);
            })
            ->latest('id')
            ->first();

        if (! $redirect || ! class_exists($referenceType)) {
            return null;
        }

        $current = Slug::query()
            ->where('reference_type', $referenceType)
            ->where('reference_id', $redirect->reference_id)
            ->first();

        // Never redirect to itself (the old key may have been re-used).
        if (! $current || $current->key === $key) {
            return null;
        }

        $model = $referenceType::find($redirect->reference_id);
        $url = $model ? $model->url : null;

        return $url && $url !== url('/') ? $url : null;
    }

    public static function tableExists(): bool
    {
        static $exists = null;

        return $exists ??= Schema::hasTable('slug_redirects');
    }
}
