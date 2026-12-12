<?php

namespace Botble\RealEstate\Models;

use Botble\Base\Models\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's or agent's favourite property. user_type is 'member'
 * (members.id) or 'agent' (re_accounts.id).
 */
class FavouriteProperty extends BaseModel
{
    protected $table = 'favourite_properties';

    protected $fillable = [
        'user_id',
        'property_id',
        'user_type',
    ];

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function scopeForUser(Builder $query, $userId, string $userType): Builder
    {
        return $query->where('user_id', $userId)->where('user_type', $userType);
    }
}
