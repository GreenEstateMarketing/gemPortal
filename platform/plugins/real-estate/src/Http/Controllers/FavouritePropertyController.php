<?php

namespace Botble\RealEstate\Http\Controllers;

use Botble\RealEstate\Models\FavouriteProperty;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use SeoHelper;

/**
 * Dashboard "Favourite Properties" page for members and agents. Adding and
 * removing still go through the existing toggle endpoint
 * (GeneralPropertyController::toggleFavouriteProperty).
 */
class FavouritePropertyController extends Controller
{
    public function index(Request $request)
    {
        $isAgent = $request->routeIs('public.account.*');
        $user = auth($isAgent ? 'account' : 'member')->user();
        abort_unless($user, 403);

        SeoHelper::setTitle(__('Favourite Properties'));

        $favourites = FavouriteProperty::query()
            ->forUser($user->getAuthIdentifier(), $isAgent ? 'agent' : 'member')
            ->with(['property' => function ($query) {
                $query->with(['slugable', 'category', 'currency', 'city']);
            }])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10);

        return view(
            $isAgent ? 'plugins/real-estate::account.favourites' : 'plugins/real-estate::member.favourites',
            compact('favourites')
        );
    }
}
