<?php

namespace Theme\FlexHome\Http\Controllers;

use App;
use Botble\Base\Enums\BaseStatusEnum;
use Botble\Base\Http\Responses\BaseHttpResponse;
use Botble\Blog\Repositories\Interfaces\PostInterface;
use Botble\Location\Repositories\Eloquent\CityAreaRepository;
use Botble\Location\Repositories\Interfaces\CityInterface;
use Botble\RealEstate\Enums\ModerationStatusEnum;
use Botble\RealEstate\Enums\PropertyStatusEnum;
use Botble\RealEstate\Enums\PropertyTypeEnum;
use Botble\Location\Models\Country;
use Botble\RealEstate\Models\Account;
use Botble\RealEstate\Models\Category;
use Botble\RealEstate\Models\City;
use Botble\RealEstate\Models\Consult;
use Botble\RealEstate\Models\Property;
use Botble\RealEstate\Models\SpokenLanguage;
use App\Models\Rating;
use Botble\RealEstate\Repositories\Interfaces\AccountInterface;
use Botble\RealEstate\Repositories\Interfaces\CategoryInterface;
use Botble\RealEstate\Repositories\Interfaces\FavouritePropertyInterface;
use Botble\RealEstate\Repositories\Interfaces\ProjectInterface;
use Botble\RealEstate\Repositories\Interfaces\PropertyInterface;
use Botble\Location\Repositories\Interfaces\CityAreaInterface;
use Botble\Theme\Http\Controllers\PublicController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use SeoHelper;
use Theme;
use Theme\FlexHome\Http\Resources\AgentSearchResource;
use Theme\FlexHome\Http\Resources\PostResource;
use Theme\FlexHome\Http\Resources\PropertyResource;
use Theme\FlexHome\Http\Resources\PropertyPinResource;
use App\Models\area;
use DB;
use Theme\FlexHome\Http\Resources\ProjectResource;

class FlexHomeController extends PublicController
{

    /**
     * @param string $slug
     * @param Request $request
     * @param ProjectInterface $projectRepository
     * @param CategoryInterface $categoryRepository
     * @return \Response
     */
    public function getProjectsByCity(
        string $slug,
        Request $request,
        ProjectInterface $projectRepository,
        CategoryInterface $categoryRepository
    ) {
        SeoHelper::setTitle(__('Projects'));

        $filters = [
            'city' => $slug,
        ];

        $params = [
            'paginate' => [
                'per_page' => (int) theme_option('number_of_projects_per_page', 12),
                'current_paged' => (int) $request->input('page', 1),
            ],
            'order_by' => ['re_projects.created_at' => 'DESC'],
        ];

        $projects = $projectRepository->getProjects($filters, $params);

        $categories = $categoryRepository->pluck('re_categories.name', 're_categories.id');

        return Theme::scope('real-estate.projects', compact('projects', 'categories'))
            ->render();
    }

    /**
     * @param string $slug
     * @param Request $request
     * @param PropertyInterface $propertyRepository
     * @param CategoryInterface $categoryRepository
     * @return \Response
     */
    public function getPropertiesByCity(
        string $slug,
        Request $request,
        PropertyInterface $propertyRepository,
        CategoryInterface $categoryRepository
    ) {
        SeoHelper::setTitle(__('Properties'));

        $filters = [
            'city' => $slug,
        ];

        $params = [
            'paginate' => [
                'per_page' => (int) theme_option('number_of_properties_per_page', 12),
                'current_paged' => (int) $request->input('page', 1),
            ],
            'order_by' => ['re_properties.created_at' => 'DESC'],
        ];

        $chosenArr = [];
        $chosenFullArr = array();

        $cities = City::select('id', 'name')->where('status', 'published')->get();
        $parent_id = 0;

        if (!isset($chosenArr))
            $chosenArr = array();
        else {
            $chosenFullArr = $chosenArr;
            foreach ($chosenArr as $key => $val) {
                $chosenArr[$key] = substr($val, 0, 15);
            }

        }
        $properties = $propertyRepository->getProperties($filters, $params);

        $categories = $categoryRepository->pluck('re_categories.name', 're_categories.id');

        return Theme::scope('real-estate.properties', compact('properties', 'categories', 'chosenArr', 'parent_id', 'chosenFullArr', 'cities'))
            ->render();
    }

    /**
     * Featured/for-sale/for-rent carousels, scoped to the visitor's resolved
     * location: city first, falling back to country-wide, falling back to
     * the unscoped global list when neither has any matching properties.
     *
     * @param string $type
     * @param int $limit
     * @return \Illuminate\Support\Collection
     */
    private function getLocationScopedFeaturedProperties(string $type, int $limit)
    {
        $baseConditions = [
            're_properties.is_featured' => true,
            're_properties.type' => $type,
            ['re_properties.status', 'NOT_IN', [PropertyStatusEnum::UNPUBLISHED]],
            're_properties.moderation_status' => ModerationStatusEnum::APPROVED,
            ['re_properties.date_published', '>=', Property::publishWindowCutoff()],
        ];

        // 'default' means nothing was actually resolved (no IP match, no
        // browser grant) - session('visitor_location.country_id') still
        // carries the site's bare fallback (166) in that case, which isn't
        // a real signal and would otherwise scope this to "the whole
        // country" for every visitor everywhere nothing was detected.
        $location = session('visitor_location', []);
        $isResolved = ($location['source'] ?? 'default') !== 'default';
        $cityId = $isResolved ? ($location['city_id'] ?? null) : null;
        $countryId = $isResolved ? ($location['country_id'] ?? null) : null;

        if ($cityId) {
            $properties = app(PropertyInterface::class)->getPropertiesByConditions(
                array_merge($baseConditions, ['re_properties.city_id' => $cityId]),
                $limit,
                ['currency']
            );

            if ($properties->isNotEmpty()) {
                return $properties;
            }
        }

        if ($countryId) {
            $properties = app(PropertyInterface::class)->getPropertiesByConditions(
                array_merge($baseConditions, ['re_properties.country_id' => $countryId]),
                $limit,
                ['currency']
            );

            if ($properties->isNotEmpty()) {
                return $properties;
            }
        }

        return app(PropertyInterface::class)->getPropertiesByConditions($baseConditions, $limit, ['currency']);
    }

    /**
     * The properties search/map page's default (no explicit search yet)
     * results, scoped to the visitor's resolved location: city first,
     * falling back to country-wide, falling back to the full unscoped
     * result set when neither scope has anything. If the visitor has
     * already searched by city/location themselves (via the search bar),
     * that explicit choice always takes precedence and this default never
     * runs - it only fills in what an untouched search bar leaves blank.
     *
     * @param array $filters
     * @param array $params
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    private function getMapSearchPropertiesWithLocationDefault(array $filters, array $params)
    {
        // The /properties page shows the visitor's city in its location box
        // instead (see properties/search-section.blade.php), so its requests
        // opt out of this hidden scoping: an empty box means everywhere.
        $skipDefault = !empty($filters['no_location_default']);
        unset($filters['no_location_default']);

        $userSuppliedLocation = !empty($filters['city_id']) || !empty($filters['location']) || !empty($filters['boundary']);

        if ($userSuppliedLocation || $skipDefault) {
            return app(PropertyInterface::class)->getPropertiesByMap($filters, $params);
        }

        // 'default' means nothing was actually resolved (no IP match, no
        // browser grant) - see the identical guard/comment in
        // getLocationScopedFeaturedProperties() above.
        $location = session('visitor_location', []);
        $isResolved = ($location['source'] ?? 'default') !== 'default';
        $cityId = $isResolved ? ($location['city_id'] ?? null) : null;
        $countryId = $isResolved ? ($location['country_id'] ?? null) : null;

        if ($cityId) {
            $properties = app(PropertyInterface::class)->getPropertiesByMap(
                array_merge($filters, ['city_id' => $cityId]),
                $params
            );

            if ($properties->total() > 0) {
                return $properties;
            }
        }

        if ($countryId) {
            $properties = app(PropertyInterface::class)->getPropertiesByMap(
                array_merge($filters, ['country_id' => $countryId]),
                $params
            );

            if ($properties->total() > 0) {
                return $properties;
            }
        }

        return app(PropertyInterface::class)->getPropertiesByMap($filters, $params);
    }

    /**
     * Used only when a /properties search comes back with zero results.
     * Progressively drops filters and retries, so "You might also be
     * interested in" can offer the closest non-empty result set instead of
     * ever being left empty itself - area -> city -> country for location,
     * then (since price/floor/etc can just as easily be what's
     * filtering everything out, even once location is as broad as it gets)
     * price range -> floor -> area/unit -> category
     * -> buy/rent, each step reusing whatever the previous step already
     * dropped. The last step drops everything, which can only still be
     * empty if there are literally zero published properties on the site.
     *
     * @param array $filters
     * @return array{scope: string, text: string, data: \Illuminate\Support\Collection}|null
     */
    private function buildEmptyResultSuggestions(array $filters)
    {
        $suggestionParams = [
            'paginate' => [
                'per_page' => 6,
                'current_paged' => 1,
            ],
            'order_by' => ['re_properties.created_at' => 'DESC'],
        ];

        // A boundary drawn on the map came back empty: show what's outside it
        // (same other filters) before relaxing anything else.
        if (!empty($filters['boundary'])) {
            $filters['boundary'] = null;

            $properties = app(PropertyInterface::class)->getPropertiesByMap($filters, $suggestionParams);

            if ($properties->total() > 0) {
                return [
                    'scope' => 'boundary',
                    'text' => __('Properties outside your boundary.'),
                    'data' => PropertyResource::collection($properties),
                ];
            }
        }

        if (!empty($filters['keyword'])) {
            $withoutArea = $filters;
            $withoutArea['keyword'] = null;

            $properties = app(PropertyInterface::class)->getPropertiesByMap($withoutArea, $suggestionParams);

            if ($properties->total() > 0) {
                $city = !empty($filters['city_id']) ? City::find($filters['city_id']) : null;
                $cityName = $city ? $city->name : __('this city');

                return [
                    'scope' => 'city',
                    'text' => __('Properties in :city.', ['city' => $cityName]),
                    'data' => PropertyResource::collection($properties),
                ];
            }

            $filters = $withoutArea;
        }

        if (!empty($filters['city_id'])) {
            $city = City::find($filters['city_id']);
            $countryId = $city ? $city->country_id : null;

            $withoutCity = $filters;
            $withoutCity['city_id'] = null;
            $withoutCity['country_id'] = $countryId;

            $properties = app(PropertyInterface::class)->getPropertiesByMap($withoutCity, $suggestionParams);

            if ($properties->total() > 0) {
                $country = $countryId ? Country::find($countryId) : null;
                $countryName = $country ? $country->name : __('this country');

                return [
                    'scope' => 'country',
                    'text' => __('Properties in :country.', ['country' => $countryName]),
                    'data' => PropertyResource::collection($properties),
                ];
            }

            $filters = $withoutCity;
        }

        // Location is now as broad as it gets (country-wide, or unrestricted
        // if there was no location filter to begin with) - if it's still
        // empty, one of the non-location filters is what's actually
        // filtering everything out. Drop them one group at a time, most
        // specific first, re-testing after each so the result stays as
        // close to the original search as the data allows.
        $relaxGroups = [
            ['min_price', 'max_price'],
            ['floor'],
            ['min_square', 'max_square', 'unit'],
            ['category_id'],
            // Last resort: buy vs rent is the only filter left - dropping it
            // means "no filters at all", so this can only still be empty if
            // the site has no published properties whatsoever.
            ['type'],
        ];

        foreach ($relaxGroups as $group) {
            $hasValue = false;

            foreach ($group as $key) {
                if (!empty($filters[$key])) {
                    $hasValue = true;
                }

                $filters[$key] = null;
            }

            if (!$hasValue) {
                continue;
            }

            $properties = app(PropertyInterface::class)->getPropertiesByMap($filters, $suggestionParams);

            if ($properties->total() > 0) {
                return [
                    'scope' => 'relaxed',
                    'text' => __('Similar properties you might like.'),
                    'data' => PropertyResource::collection($properties),
                ];
            }
        }

        return null;
    }

    /**
     * @param Request $request
     * @param BaseHttpResponse $response
     * @return BaseHttpResponse
     */
    public function ajaxGetProperties(Request $request, BaseHttpResponse $response)
    {
        //This is the flex controller
        $properties = [];
        $links = [];
        $suggestions = null;
        $favouriteIds = [];
        switch ($request->input('type')) {
            case 'related':
                $properties = app(PropertyInterface::class)
                    ->getRelatedProperties(
                        $request,
                        (int) theme_option('number_of_related_properties', 8)
                    );
                break;
            case 'rent':
                $properties = $this->getLocationScopedFeaturedProperties(
                    PropertyTypeEnum::RENT,
                    (int) theme_option('number_of_properties_for_sale', 8)
                );
                break;
            case 'sale':
                $properties = $this->getLocationScopedFeaturedProperties(
                    PropertyTypeEnum::SALE,
                    (int) theme_option('number_of_properties_for_sale', 8)
                );
                break;
            case 'project-properties-for-sell':
                $properties = app(PropertyInterface::class)->getPropertiesByConditions(
                    [
                        're_properties.project_id' => $request->input('project_id'),
                        're_properties.type' => PropertyTypeEnum::SALE,
                        ['re_properties.status', 'NOT_IN', [PropertyStatusEnum::UNPUBLISHED]],
                        're_properties.moderation_status' => ModerationStatusEnum::APPROVED,
                        ['re_properties.date_published', '>=', Property::publishWindowCutoff()],
                    ],
                    (int) theme_option('number_of_properties_for_sale', 8),
                    ['currency']
                );
                break;
            case 'project-properties-for-rent':
                $properties = app(PropertyInterface::class)->getPropertiesByConditions(
                    [
                        're_properties.project_id' => $request->input('project_id'),
                        're_properties.type' => PropertyTypeEnum::RENT,
                        ['re_properties.status', 'NOT_IN', [PropertyStatusEnum::UNPUBLISHED]],
                        're_properties.moderation_status' => ModerationStatusEnum::APPROVED,
                        ['re_properties.date_published', '>=', Property::publishWindowCutoff()],
                    ],
                    (int) theme_option('number_of_properties_for_sale', 8),
                    ['currency']
                );
                break;
            case 'mapsearch':
                unset($request['type']);

                $request['type'] = $request['property_type'];
                unset($request['property_type']);
                $pinsOnly = $request->boolean('pins');
                unset($request['pins']);
                // SCRUM-128 - Beds / Baths left the search bar for the Filters
                // modal (f[number_bedroom] / f[number_bathroom], only for the
                // types that record them); an old ?bedroom= link mustn't filter
                // by a value the visitor can't see.
                unset($request['bedroom'], $request['bathroom']);

                // pins=1: the map's markers for the visible area - real pins,
                // or server-side clusters with true counts when there are too
                // many (PropertyRepository::getMapPinsOrClusters). Without
                // bounds (a new search) it also returns the search's total
                // and extent so the map can fit to it.
                if ($pinsOnly) {
                    $zoom = (int) $request->input('zoom', 6);
                    unset($request['zoom']);
                    $filters = $request->input();
                    unset($filters['no_location_default'], $filters['page'], $filters['per_page']);

                    return $response
                        ->setData(app(PropertyInterface::class)->getMapPinsOrClusters($filters, $zoom))
                        ->toApiResponse();
                }

                $filters = $request->input();

                // pins=1: every match, slim fields, for the /properties map.
                // Otherwise one page of full cards for the results list.
                $perPage = $pinsOnly
                    ? 5000
                    : max(1, min(50, (int) $request->input('per_page', theme_option('number_of_properties_per_page', 10)) ?: 10));

                $params = [
                    'paginate' => [
                        'per_page' => $perPage,
                        'current_paged' => $pinsOnly ? 1 : max(1, (int) $request->input('page', 1)),
                    ],
                    'order_by' => ['re_properties.created_at' => 'DESC'],
                ];

                if ($pinsOnly) {
                    // Pins need only their id and coordinates - no relations,
                    // no full rows. Popup details load per pin on click
                    // (type=map-pin below).
                    $params['select'] = ['re_properties.id', 're_properties.latitude', 're_properties.longitude'];
                    $params['with'] = [];
                }

                $properties = $this->getMapSearchPropertiesWithLocationDefault($filters, $params);

                if ($pinsOnly) {
                    return $response
                        ->setData(PropertyPinResource::collection($properties))
                        ->toApiResponse();
                }

                // Nothing in the visible map area isn't an empty search - the
                // page asks the visitor to zoom out instead of suggesting.
                if ($properties->total() === 0 && empty($filters['bounds'])) {
                    $suggestions = $this->buildEmptyResultSuggestions($filters);
                }

                // Which of these the signed-in member/agent has favourited,
                // so the /properties list can show filled hearts (one query).
                $favouriteIds = $this->getFavouriteIdsFor(collect($properties->items())->pluck('id')->all());
                break;

            case 'map-pin':
                // One property's popup details for a clicked /properties map
                // pin - same visibility rules as the map search itself.
                $property = Property::query()
                    ->notExpired()
                    ->notDisabled()
                    ->where('re_properties.id', (int) $request->input('id'))
                    ->where('re_properties.moderation_status', ModerationStatusEnum::APPROVED)
                    ->where('re_properties.status', '!=', PropertyStatusEnum::UNPUBLISHED)
                    ->where('re_properties.date_published', '>=', Property::publishWindowCutoff())
                    ->with(['currency', 'city.state', 'category'])
                    ->first();

                if (!$property) {
                    return $response->setError()->setCode(404)->setMessage(__('Property not found.'));
                }

                return $response->setData(new PropertyPinResource($property));
        }

        return $response
            ->setAdditional(['suggestions' => $suggestions, 'favourite_ids' => $favouriteIds])
            ->setData(PropertyResource::collection($properties))
            ->toApiResponse();
    }

    /**
     * Favourite property ids (out of $propertyIds) for the signed-in member,
     * or agent - same user/user_type pairing as
     * GeneralPropertyController::toggleFavouriteProperty(). Guests get [].
     */
    private function getFavouriteIdsFor(array $propertyIds): array
    {
        if (!$propertyIds) {
            return [];
        }

        if ($user = auth('member')->user()) {
            $userType = 'member';
        } elseif ($user = auth('account')->user()) {
            $userType = 'agent';
        } else {
            return [];
        }

        return array_map('intval', app(FavouritePropertyInterface::class)
            ->getFavouritePropertyIds($propertyIds, $user->getAuthIdentifier(), $userType));
    }

    /**
     * @param Request $request
     * @param BaseHttpResponse $response
     * @return BaseHttpResponse|\Illuminate\Http\RedirectResponse|\Illuminate\Http\Resources\Json\JsonResource
     */
    public function ajaxGetPosts(Request $request, BaseHttpResponse $response)
    {
        if (!$request->ajax() || !$request->wantsJson()) {
            abort(404);
        }

        $posts = app(PostInterface::class)->getFeatured(3);

        return $response
            ->setData(PostResource::collection($posts))
            ->toApiResponse();
    }

    /**
     * @param string $slug
     * @param Request $request
     * @param PropertyInterface $propertyRepository
     * @param CategoryInterface $categoryRepository
     * @return \Response
     */
    public function getAgent(
        string $username,
        Request $request,
        AccountInterface $accountRepository,
        PropertyInterface $propertyRepository,
        FavouritePropertyInterface $favouritePropertyRepository
    ) {
        $account = $accountRepository->getFirstBy(['username' => $username]);

        if (!$account) {
            abort(404);
        }

        SeoHelper::setTitle($account->getFullName());

        // Same Playfair Display/Poppins pairing and gold/navy palette as the
        // agent directory (/agents) and the new homepage sections, so this
        // profile page matches the rest of the already-modernized site.
        Theme::asset()->style(
            'google-fonts-playfair-poppins',
            'https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Poppins:wght@300;400;500;600&display=swap'
        );
        Theme::asset()->add('agent-detail-css', '/css/agent-detail.css');
        // Enqueued into the 'footer' asset container (not the default one,
        // which this theme's footer partial never echoes) and rendered
        // outside the layout's #app div, since real-estate.agent's markup
        // is inside #app and Vue strips any <script> tag found in its
        // mount's template during compilation (same "Vue mount wraps
        // everything" issue noted for the search UI elsewhere in this
        // theme).
        Theme::asset()->container('footer')->add('agent-detail-js', '/js/agent-detail.js');

        $properties = $propertyRepository->advancedGet([
            'condition' => [
                'author_id' => $account->id,
                'author_type' => Account::class,
                ['re_properties.status', 'NOT_IN', [PropertyStatusEnum::UNPUBLISHED]],
                're_properties.moderation_status' => ModerationStatusEnum::APPROVED,
                ['re_properties.date_published', '>=', Property::publishWindowCutoff()],
                're_properties.is_deleted' => 0,
            ],
            'paginate' => [
                'per_page' => 12,
                'current_paged' => (int) $request->input('page'),
            ],
        ]);

        // Same "status = 1" convention AccountRepository::searchAgents() uses
        // for the agent directory's per-agent rating average.
        $ratingsQuery = $account->ratings()->where('status', 1);
        $ratingAvg = (clone $ratingsQuery)->avg('rating');
        $ratingCount = (clone $ratingsQuery)->count();

        $propertiesSoldCount = $account->properties()
            ->whereIn('status', ['sold', 'rented', 'closed'])
            ->count();

        // Proxy for "happy clients": distinct people who have sent this
        // agent's listings a consult/inquiry.
        $happyClientsCount = Consult::join('re_properties', 're_consults.property_id', '=', 're_properties.id')
            ->where('re_properties.author_id', $account->id)
            ->where('re_properties.author_type', Account::class)
            ->distinct('re_consults.email')
            ->count('re_consults.email');

        $favouriteIds = [];
        if (auth('member')->check() || auth('account')->check()) {
            $favouriteUserType = auth('member')->check() ? 'member' : 'agent';
            $favouriteUser = auth('member')->check() ? auth('member')->user() : auth('account')->user();

            $favouriteIds = $favouritePropertyRepository->getFavouritePropertyIds(
                $properties->pluck('id')->all(),
                $favouriteUser->id,
                $favouriteUserType
            );
        }

        return Theme::scope('real-estate.agent', compact(
            'properties',
            'account',
            'ratingAvg',
            'ratingCount',
            'propertiesSoldCount',
            'happyClientsCount',
            'favouriteIds'
        ))->render();
    }
    /**
     * @param Request $request
     * @param CityInterface $cityRepository
     * @param BaseHttpResponse $response
     * @return mixed
     */
    public function ajaxGetCities(Request $request, CityInterface $cityRepository, BaseHttpResponse $response)
    {
        if (!$request->ajax()) {
            abort(404);
        }

        $keyword = $request->input('k');

        $cities = $cityRepository->getModel()
            ->join('states', 'states.id', '=', 'cities.state_id')
            ->join('countries', 'countries.id', '=', 'cities.country_id')
            ->where('cities.status', BaseStatusEnum::PUBLISHED)
            ->where('states.status', BaseStatusEnum::PUBLISHED)
            ->where('countries.status', BaseStatusEnum::PUBLISHED)
            ->where(function (Builder $query) use ($keyword) {
                return $query
                    ->where('cities.name', 'LIKE', '%' . $keyword . '%')
                    ->orWhere('states.name', 'LIKE', '%' . $keyword . '%');
            })
            ->get(['cities.*']);

        return $response->setData(Theme::partial('city-suggestion', ['items' => $cities]));
    }

    public function getHowItWorksBuyer()
    {
        SeoHelper::setTitle(__('How It Works for Buyers'))
            ->setDescription(__('Find your dream property in 4 simple steps with GREEN PROPERTIES.'));

        return Theme::scope('real-estate.how-it-works-buyer', [])->render();
    }

    public function getHowItWorksSeller()
    {
        SeoHelper::setTitle(__('How It Works for Sellers'))
            ->setDescription(__('List your property in 6 simple steps with GREEN PROPERTIES.'));

        return Theme::scope('real-estate.how-it-works-seller', [])->render();
    }

    /**
     * @param Request $request
     * @return \Botble\Theme\Facades\Response|Response|\Response
     */
    public function getWishlist(Request $request, PropertyInterface $propertyRepository)
    {
        SeoHelper::setTitle(__('Wishlist'))
            ->setDescription(__('Wishlist'));

        $cookieName = App::getLocale() . '_wishlist';
        $jsonWishlist = null;
        if (isset($_COOKIE[$cookieName])) {
            $jsonWishlist = $_COOKIE[$cookieName];
        }

        $properties = collect([]);

        if (!empty($jsonWishlist)) {
            $arrValue = collect(json_decode($jsonWishlist, true))->flatten()->all();
            $properties = $propertyRepository->advancedGet([
                'condition' => [
                    ['re_properties.id', 'IN', $arrValue],
                ],
                'order_by' => [
                    're_properties.id' => 'DESC',
                ],
                'paginate' => [
                    'per_page' => (int) theme_option('number_of_properties_per_page', 12),
                    'current_paged' => (int) $request->input('page', 1),
                ],
            ]);
        }

        Theme::breadcrumb()
            ->add(__('Home'), url('/'))
            ->add(__('Wishlist'));

        return Theme::scope('real-estate.wishlist', compact('properties'))->render();
    }
    public function Welcome()
    {
        return view('welcom');
    }
    /**
     * @param AccountInterface $accountRepository
     * @return \Response
     */
    public function getAgents()
    {
        SeoHelper::setTitle(__('Agents'));

        // Same Playfair Display/Poppins pairing as the new homepage design
        // (home-page-new/header.blade.php), so the agent directory matches
        // it visually. Theme::asset() (not the unrelated Assets facade,
        // which this theme's public layout never renders - only
        // Theme::asset()->styles() is echoed in packages/theme's own
        // partials.header) is the mechanism config.php itself uses for
        // page CSS. Google's font URL has no literal ".css" extension
        // (/css2?family=...), so AssetContainer::add()'s script-vs-style
        // auto-detection (by file extension) misfiles it as a script -
        // ->style() bypasses that and registers it correctly. A leading
        // slash on the local stylesheet keeps it root-relative instead of
        // theme-relative, matching config.php's own 'custom-app-js' =>
        // '/js/app.js' entry.
        Theme::asset()->style(
            'google-fonts-playfair-poppins',
            'https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Poppins:wght@300;400;500;600&display=swap'
        );
        Theme::asset()->add('agent-directory-css', '/css/agent-directory.css');

        // Directory-wide reference lists and stats - identical for every
        // visitor (unlike $cities/$defaultCountryId/$defaultCityId below,
        // which depend on the visitor's session location and must stay
        // live) - cached together so this screen doesn't run 8 queries on
        // every single load.
        $directoryData = Cache::remember('agent_directory_stats', now()->addMinutes(15), function () {
            return [
                'countries' => Country::where('status', BaseStatusEnum::PUBLISHED)->orderBy('name')->get(['id', 'name']),
                'languages' => SpokenLanguage::where('status', BaseStatusEnum::PUBLISHED)->orderBy('order')->get(['id', 'name']),
                // SCRUM-122 - specialties are the categories the site offers.
                'categories' => collect(\Botble\RealEstate\Supports\OfferedCategories::flat(false))->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
                // Pulled from real agent specialty assignments (not just any
                // top-level category) so every pill is guaranteed to return at
                // least one agent on its own - clicking one is never a dead end.
                'topCategories' => Category::query()
                    ->select('re_categories.id', 're_categories.name')
                    ->join('re_account_categories', 're_account_categories.category_id', '=', 're_categories.id')
                    ->join('re_accounts', 're_accounts.id', '=', 're_account_categories.account_id')
                    ->whereNotNull('re_accounts.confirmed_at')
                    ->where('re_categories.status', BaseStatusEnum::PUBLISHED)
                    ->whereIn('re_categories.id', \Botble\RealEstate\Supports\OfferedCategories::ids())
                    ->groupBy('re_categories.id', 're_categories.name')
                    ->orderByRaw('COUNT(*) DESC')
                    ->limit(6)
                    ->get(),
                'statVerifiedAgents' => Account::whereNotNull('confirmed_at')->count(),
                'statCities' => Account::whereNotNull('confirmed_at')
                    ->whereNotNull('city_id')
                    ->distinct('city_id')
                    ->count('city_id'),
                'statProperties' => Property::query()->published()->count(),
                'statRating' => round((float) (Rating::where('status', 1)->avg('rating') ?? 0), 1),
            ];
        });

        $countries = $directoryData['countries'];
        $languages = $directoryData['languages'];
        // Cached in English; names in the visitor's language.
        $categories = collect($directoryData['categories'])->map(fn ($c) => ['id' => $c['id'], 'name' => db_trans($c['name'])])->values();
        $topCategories = $directoryData['topCategories'];
        $statVerifiedAgents = $directoryData['statVerifiedAgents'];
        $statCities = $directoryData['statCities'];
        $statProperties = $directoryData['statProperties'];
        $statRating = $directoryData['statRating'];

        $cities = City::select('id', 'name')
            ->where('status', 'published')
            ->where('country_id', session('visitor_location.country_id', 166))
            ->get();
        $defaultCountryId = session('visitor_location.country_id', 166);
        $defaultCityId = session('visitor_location.city_id');

        return Theme::scope('real-estate.agents', compact(
            'countries',
            'cities',
            'languages',
            'categories',
            'topCategories',
            'defaultCountryId',
            'defaultCityId',
            'statVerifiedAgents',
            'statCities',
            'statProperties',
            'statRating'
        ))->render();
    }

    /**
     * @param Request $request
     * @param AccountInterface $accountRepository
     * @param BaseHttpResponse $response
     * @return BaseHttpResponse
     */
    public function ajaxGetAgents(Request $request, AccountInterface $accountRepository, BaseHttpResponse $response)
    {
        $agents = $accountRepository->searchAgents([
            'keyword' => $request->input('keyword'),
            'country_id' => $request->input('country_id'),
            'city_id' => $request->input('city_id'),
            'language_ids' => (array) $request->input('language_ids', []),
            'category_ids' => (array) $request->input('category_ids', []),
            'min_experience' => $request->input('min_experience'),
            'max_experience' => $request->input('max_experience'),
            'lat' => $request->input('lat'),
            'lng' => $request->input('lng'),
            'sort_by' => $request->input('sort_by'),
            'per_page' => (int) theme_option('number_of_agents_per_page', 6),
            'current_paged' => (int) $request->input('page', 1),
        ]);

        return $response->setData([
            'data' => AgentSearchResource::collection($agents)->resolve($request),
            'meta' => [
                'current_page' => $agents->currentPage(),
                'last_page' => $agents->lastPage(),
                'total' => $agents->total(),
                'per_page' => $agents->perPage(),
            ],
        ]);
    }

    /**
     * @param Request $request
     * @param BaseHttpResponse $response
     * @return BaseHttpResponse
     */
    public function ajaxGetCitiesByCountry(Request $request, BaseHttpResponse $response)
    {
        $cities = City::select('id', 'name')
            ->where('status', 'published')
            ->where('country_id', (int) $request->input('country_id'))
            ->orderBy('name')
            ->get();

        return $response->setData($cities);
    }
    public function excerpt($title, $cutOffLength)
    {

        $charAtPosition = "";
        $titleLength = mb_strlen($title);

        do {
            $cutOffLength++;
            $charAtPosition = mb_substr($title, $cutOffLength, 1);
        } while ($cutOffLength < $titleLength && $charAtPosition != " ");

        return mb_substr($title, 0, $cutOffLength) . '...';

    }

    public function getCityAreaListByCity(Request $request, CityAreaInterface $cityAreaRepository, BaseHttpResponse $response)
    {

        if (!$request->ajax()) {
            abort(404);
        }

        $city_id = $request->input('city_id');

        if ($city_id == 0) {
            $cityAreas = $cityAreaRepository->getModel()->get(['city_area.*']);
        } else {
            $cityAreas = $cityAreaRepository->getModel()
                ->where(function (Builder $query) use ($city_id) {
                    return $query
                        ->where('city_id', '=', $city_id);
                })
                ->get(['city_area.*']);
        }

        foreach ($cityAreas as $key => &$value) {
            $value->city_area_name = mb_strlen($value->city_area_name) > 25 ? mb_substr($value->city_area_name, 0, 25) . " ..." : $value->city_area_name;
        }

        return $response->setData($cityAreas);
    }
    public function getStateListByCountry(Request $request)
    {
        $states = \Botble\Location\Models\State::where('country_id', $request->country_id)
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json([
            'error' => false,
            'data' => $states,
        ]);
    }
    public function getCityListByState(Request $request)
    {
        $cities = \Botble\Location\Models\City::where('state_id', $request->state_id)
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json([
            'error' => false,
            'data' => $cities,
        ]);
    }
    /**
     * Properties the /properties search can show - the same conditions as
     * PropertyRepository::getPropertiesByMap(), so a suggestion never points
     * at a listing the search would hide.
     */
    private function visiblePropertiesQuery()
    {
        return Property::query()
            ->notExpired()
            ->notDisabled()
            ->whereNotIn('re_properties.status', [PropertyStatusEnum::UNPUBLISHED])
            ->where('re_properties.moderation_status', ModerationStatusEnum::APPROVED)
            ->where('re_properties.date_published', '>=', Property::publishWindowCutoff());
    }

    /**
     * Suggestions for the /properties location box while typing: cities,
     * neighbourhoods (city areas), addresses and - for digits - listing
     * numbers. Cities/areas filter the search; addresses/listings open the
     * property. Only places that currently have visible listings are offered.
     */
    public function ajaxLocationSuggestions(Request $request)
    {
        $term = trim(explode(',', (string) $request->input('q', ''))[0]);
        $empty = ['cities' => [], 'areas' => [], 'addresses' => [], 'listings' => []];

        $isNumber = $term !== '' && ctype_digit($term);
        if (mb_strlen($term) < 2) {
            return response()->json(['data' => $empty]);
        }

        $cacheKey = 'location-suggestions:' . app()->getLocale() . ':' . md5(mb_strtolower($term));

        $data = Cache::remember($cacheKey, 600, function () use ($term, $isNumber) {
            $like = '%' . addcslashes($term, '%_\\') . '%';
            $prefix = addcslashes($term, '%_\\') . '%';

            // Cities - with how many visible listings each has.
            $cities = DB::table('cities')
                ->leftJoin('states', 'states.id', '=', 'cities.state_id')
                ->where('cities.status', BaseStatusEnum::PUBLISHED)
                ->where('cities.name', 'LIKE', $like)
                ->limit(50)
                ->get(['cities.id', 'cities.name', 'states.name as state']);

            $cityCounts = $cities->isEmpty() ? collect() : $this->visiblePropertiesQuery()
                ->whereIn('re_properties.city_id', $cities->pluck('id'))
                ->groupBy('re_properties.city_id')
                ->selectRaw('re_properties.city_id, COUNT(*) as total')
                ->pluck('total', 'city_id');

            $lower = mb_strtolower($term);
            $cities = $cities
                ->map(function ($city) use ($cityCounts) {
                    $city->count = (int) ($cityCounts[$city->id] ?? 0);
                    return $city;
                })
                ->filter(function ($city) {
                    return $city->count > 0;
                })
                ->sortBy(function ($city) use ($lower) {
                    // Names starting with the term first, then the busiest.
                    return [str_starts_with(mb_strtolower($city->name), $lower) ? 0 : 1, -$city->count];
                })
                ->values();
            $matchedCityIds = $cities->pluck('id')->all();
            $cities = $cities->take(5)->values();

            // Neighbourhoods matching by name, or in a matching city. Counts
            // include sub-areas, as the area filter does.
            $areaRows = DB::table('city_area')
                ->join('cities', 'cities.id', '=', 'city_area.city_id')
                ->where(function ($query) use ($like, $matchedCityIds) {
                    $query->where('city_area.city_area_name', 'LIKE', $like);
                    if ($matchedCityIds) {
                        $query->orWhereIn('city_area.city_id', $matchedCityIds);
                    }
                })
                ->limit(200)
                ->get(['city_area.id', 'city_area.city_area_name as name', 'city_area.city_id', 'cities.name as city']);

            $areas = collect();
            if ($areaRows->isNotEmpty()) {
                $allAreas = DB::table('city_area')
                    ->whereIn('city_id', $areaRows->pluck('city_id')->unique())
                    ->get(['id', 'parent_id']);
                $children = [];
                foreach ($allAreas as $row) {
                    $children[$row->parent_id][] = $row->id;
                }
                $descendants = function ($id) use (&$descendants, $children) {
                    $ids = [$id];
                    foreach ($children[$id] ?? [] as $childId) {
                        $ids = array_merge($ids, $descendants($childId));
                    }
                    return $ids;
                };

                $areaCounts = $this->visiblePropertiesQuery()
                    ->whereIn('re_properties.city_id', $areaRows->pluck('city_id')->unique())
                    ->whereNotNull('re_properties.city_area_id')
                    ->groupBy('re_properties.city_area_id')
                    ->selectRaw('re_properties.city_area_id, COUNT(*) as total')
                    ->pluck('total', 'city_area_id');

                $areas = $areaRows
                    ->map(function ($area) use ($descendants, $areaCounts) {
                        $area->count = (int) collect($descendants($area->id))->sum(function ($id) use ($areaCounts) {
                            return $areaCounts[$id] ?? 0;
                        });
                        return $area;
                    })
                    ->filter(function ($area) {
                        return $area->count > 0;
                    })
                    ->sortBy(function ($area) use ($lower) {
                        return [str_contains(mb_strtolower($area->name), $lower) ? 0 : 1, -$area->count];
                    })
                    ->take(5)
                    ->values();
            }

            // Addresses - typed text in the address, or in a matching city.
            $addresses = $this->visiblePropertiesQuery()
                ->whereNotNull('re_properties.location')
                ->where('re_properties.location', '!=', '')
                ->where(function ($query) use ($like, $matchedCityIds) {
                    $query->where('re_properties.location', 'LIKE', $like);
                    if ($matchedCityIds) {
                        $query->orWhereIn('re_properties.city_id', $matchedCityIds);
                    }
                })
                ->orderByDesc('re_properties.created_at')
                ->orderByDesc('re_properties.id')
                ->limit(5)
                ->with('slugable')
                ->get(['re_properties.id', 're_properties.location', 're_properties.name'])
                ->map(function ($property) {
                    return ['id' => $property->id, 'address' => $property->location, 'url' => $property->url];
                })
                ->values();

            // Listing numbers (the id stands in until gem_listing_number is filled).
            $listings = collect();
            if ($isNumber) {
                $listings = $this->visiblePropertiesQuery()
                    ->where(function ($query) use ($term, $prefix) {
                        $query->where('re_properties.id', (int) $term)
                            ->orWhere('re_properties.gem_listing_number', 'LIKE', $prefix);
                    })
                    ->limit(3)
                    ->with('slugable')
                    ->get(['re_properties.id', 're_properties.location', 're_properties.name', 're_properties.gem_listing_number'])
                    ->map(function ($property) {
                        return [
                            'id' => $property->id,
                            'number' => (string) ($property->gem_listing_number ?: $property->id),
                            'address' => $property->location ?: $property->name,
                            'url' => $property->url,
                        ];
                    })
                    ->values();
            }

            return [
                'cities' => $cities->map(function ($city) {
                    return ['id' => $city->id, 'name' => $city->name, 'state' => $city->state, 'count' => $city->count];
                })->all(),
                'areas' => $areas->map(function ($area) {
                    return ['id' => $area->id, 'name' => $area->name, 'city_id' => $area->city_id, 'city' => $area->city, 'count' => $area->count];
                })->all(),
                'addresses' => $addresses->all(),
                'listings' => $listings->all(),
            ];
        });

        return response()->json(['data' => $data]);
    }

    public function getSearchAreaList(Request $request, PropertyInterface $propertyRepository, ProjectInterface $projectRepository, BaseHttpResponse $response)
    {
        if (!$request->ajax()) {
            abort(404);
        }

        $city_id = $request->input('city_id');
        $location = $request->input('location');
        $keyword = $request->input('query');
        $category_id = $request->input('category_id');
        $type = $request->input('type'); //project,sale,rent
        /*$list=area::join('cities', 'cities.id', '=', 'city_id')->where('cities.status', BaseStatusEnum::PUBLISHED);
        if ($city_id) {
            $list= $list->where('city_id',$city_id);
        } elseif ($location) {
            $locationData = explode(',',$location);
            if (count($locationData) > 1) {
                $list= $list->where('cities.name', 'LIKE', '%' . trim($locationData[0]) . '%');
            } else {
                $list= $list->where('cities.name', 'LIKE', '%' .$location . '%');
            }
        }


        $list= $list->where(function (Builder $query) use ($keyword) {
            return $query
                ->where('areas.name', 'LIKE', '%' . $keyword . '%');

        });
        $list_data= $list->get(['areas.name as area_name','cities.name as city_name'])->toArray();*/
        if ($type == "project") {
            $list = $projectRepository->getModel()
                ->join('cities', 'cities.id', '=', 'city_id')
                ->where('cities.status', BaseStatusEnum::PUBLISHED);

            if ($city_id) {
                $list = $list->where('city_id', $city_id);
            } elseif ($location) {
                $locationData = explode(',', $location);
                if (count($locationData) > 1) {
                    $list = $list->where('cities.name', 'LIKE', '%' . trim($locationData[0]) . '%');
                } else {
                    $list = $list->where('cities.name', 'LIKE', '%' . $location . '%');
                }
            }
            $list = $list->where(function (Builder $query) use ($keyword) {
                return $query
                    ->where('location', 'LIKE', '%' . $keyword . '%');

            });
            $list = $list->where(function (Builder $query) use ($keyword) {
                return $query
                    ->where('location', 'LIKE', '%' . $keyword . '%');

            });
            if ($category_id !== null) {
                $list = $list->where('re_projects.category_id', $category_id);
            }


            $list_data = $list->get(['location', 'cities.name'])->toArray();
            /*

                    $query = DB::getQueryLog();
                    dd($query);*/
            //  $data = array_column($list_data, 'area_name');
            echo json_encode($list_data);
        } else {
            $list = $propertyRepository->getModel()
                ->join('cities', 'cities.id', '=', 'city_id')
                ->where('cities.status', BaseStatusEnum::PUBLISHED);
            $list = $list->where('type', $type);
            $list = $list->where('expire_date', '>', date('Y-m-d'))->orwhere('never_expired', 1);

            if ($city_id) {
                $list = $list->where('city_id', $city_id);
            } elseif ($location) {
                $locationData = explode(',', $location);
                if (count($locationData) > 1) {
                    $list = $list->where('cities.name', 'LIKE', '%' . trim($locationData[0]) . '%');
                } else {
                    $list = $list->where('cities.name', 'LIKE', '%' . $location . '%');
                }
            }
            $list = $list->where(function (Builder $query) use ($keyword) {
                return $query
                    ->where('location', 'LIKE', '%' . $keyword . '%');

            });
            if ($category_id !== null) {
                $list = $list->where('re_properties.category_id', $category_id);
            }

            $list_data = $list->get(['location', 'cities.name'])->toArray();
            /*

                    $query = DB::getQueryLog();
                    dd($query);*/
            //$data = array_column($list_data, 'area_name');
            echo json_encode($list_data);
        }
    }
    public function ajaxGetProjects(Request $request, BaseHttpResponse $response)
    {
        $filters = $request->input();
        $params = [
            'paginate' => [
                'per_page' => $request->input('per_page') ? (int) $request->input('per_page') : (int) theme_option(
                    'number_of_projects_per_page',
                    12
                ),
                'current_paged' => $request->input('page', 1),
            ],
            'order_by' => ['re_projects.created_at' => 'DESC'],
        ];

        $project = $this->getMapSearchProjectsWithLocationDefault($filters, $params);
        return $response
            ->setData(ProjectResource::collection($project))
            ->toApiResponse();
    }

    /**
     * The projects search/map page's default (no explicit search yet)
     * results, scoped to the visitor's resolved location: city first,
     * falling back to country-wide, falling back to the full unscoped
     * result set when neither scope has anything. Mirrors
     * getMapSearchPropertiesWithLocationDefault() above - see its docblock
     * for the precedence/fallback rationale, identical here.
     *
     * @param array $filters
     * @param array $params
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    private function getMapSearchProjectsWithLocationDefault(array $filters, array $params)
    {
        $userSuppliedLocation = !empty($filters['city_id']) || !empty($filters['location']);

        if ($userSuppliedLocation) {
            return app(ProjectInterface::class)->getProjectsMaps($filters, $params);
        }

        $location = session('visitor_location', []);
        $isResolved = ($location['source'] ?? 'default') !== 'default';
        $cityId = $isResolved ? ($location['city_id'] ?? null) : null;
        $countryId = $isResolved ? ($location['country_id'] ?? null) : null;

        if ($cityId) {
            $projects = app(ProjectInterface::class)->getProjectsMaps(
                array_merge($filters, ['city_id' => $cityId]),
                $params
            );

            if ($projects->total() > 0) {
                return $projects;
            }
        }

        if ($countryId) {
            $projects = app(ProjectInterface::class)->getProjectsMaps(
                array_merge($filters, ['country_id' => $countryId]),
                $params
            );

            if ($projects->total() > 0) {
                return $projects;
            }
        }

        return app(ProjectInterface::class)->getProjectsMaps($filters, $params);
    }

    public function ajaxGetParentCategories(Request $request, BaseHttpResponse $response)
    {
        // SCRUM-122 - only the categories the site offers.
        return collect(\Botble\RealEstate\Supports\OfferedCategories::tree())->pluck('name', 'id');
    }

    public function ajaxGetChildCategories(Request $request, BaseHttpResponse $response)
    {
        $id = (int) $request->get('id');
        $group = collect(\Botble\RealEstate\Supports\OfferedCategories::tree())->firstWhere('id', $id);

        return collect($group ? $group->children : [])->pluck('name', 'id');
    }

    /**
     * Typeahead for the "Search By Property Type" home page section. Matches
     * both parent categories (e.g. "COMMERCIAL") and subcategories (e.g.
     * "Office") by name, and includes each result's parent name (if any) so
     * the suggestion list can show it the same way the cards below do.
     */
    public function ajaxSearchCategories(Request $request, BaseHttpResponse $response)
    {
        $keyword = trim((string) $request->input('q'));

        $categories = Category::query()
            ->where('status', BaseStatusEnum::PUBLISHED)
            // SCRUM-122 - only the categories the site offers.
            ->whereIn('id', \Botble\RealEstate\Supports\OfferedCategories::ids())
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->where('name', 'LIKE', '%' . $keyword . '%');
            })
            ->select('id', 'name', 'parent_id')
            ->orderBy('name')
            ->limit(10)
            ->get();

        $parentNames = Category::query()
            ->whereIn('id', $categories->pluck('parent_id')->filter()->unique())
            ->pluck('name', 'id');

        $results = $categories->map(function ($category) use ($parentNames) {
            return [
                'id' => $category->id,
                'name' => $category->name,
                'parent_name' => $parentNames->get($category->parent_id),
            ];
        });

        return $response->setData($results);
    }

}
