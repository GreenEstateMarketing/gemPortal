<?php

namespace Botble\RealEstate\Listeners;

use Botble\RealEstate\Models\FavouriteProperty;
use Botble\RealEstate\Models\Property;
use Illuminate\Auth\Events\Login;

/**
 * A logged-out visitor who clicks a favourite heart is sent to login, and the
 * property id is parked in the session (GeneralPropertyController::
 * toggleFavouriteProperty). Once they log in - as a member or an agent - the
 * favourite is saved for them, so they come back with the heart filled.
 */
class ApplyPendingFavourite
{
    public const SESSION_KEY = 'pending_favourite_property_id';

    public function handle(Login $event): void
    {
        $userType = ['member' => 'member', 'account' => 'agent'][$event->guard] ?? null;
        if (! $userType || ! app()->bound('session')) {
            return;
        }

        $propertyId = (int) session()->pull(self::SESSION_KEY);
        if (! $propertyId || ! Property::query()->whereKey($propertyId)->exists()) {
            return;
        }

        FavouriteProperty::query()->firstOrCreate([
            'user_id' => $event->user->getAuthIdentifier(),
            'user_type' => $userType,
            'property_id' => $propertyId,
        ]);
    }
}
