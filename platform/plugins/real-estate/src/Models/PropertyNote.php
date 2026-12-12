<?php

namespace Botble\RealEstate\Models;

use Botble\Base\Models\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's or agent's private note on a property - one per user per
 * property. user_type is 'member' (members.id) or 'agent' (re_accounts.id),
 * the same convention as FavouriteProperty.
 */
class PropertyNote extends BaseModel
{
    public const TYPE_MEMBER = 'member';
    public const TYPE_AGENT = 'agent';

    protected $table = 're_property_notes';

    protected $fillable = [
        'property_id',
        'user_id',
        'user_type',
        'notes',
    ];

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function scopeForUser(Builder $query, $userId, string $userType): Builder
    {
        return $query->where('user_id', $userId)->where('user_type', $userType);
    }

    /**
     * The logged-in note owner: member guard first, then the agent (account)
     * guard - same order as the favourites toggle.
     *
     * @return array{0: \Illuminate\Contracts\Auth\Authenticatable|null, 1: string|null}
     */
    public static function currentOwner(): array
    {
        if ($member = auth('member')->user()) {
            return [$member, self::TYPE_MEMBER];
        }

        if ($agent = auth('account')->user()) {
            return [$agent, self::TYPE_AGENT];
        }

        return [null, null];
    }
}
