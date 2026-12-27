<?php

namespace Botble\RealEstate\Http\Controllers;

use Botble\Base\Http\Responses\BaseHttpResponse;
use Botble\RealEstate\Enums\PropertyStatusEnum;
use Botble\RealEstate\Http\Requests\SendConsultRequest;
use Botble\RealEstate\Models\Category;
use Botble\RealEstate\Models\City;
use Botble\RealEstate\Models\Consult;
use Botble\RealEstate\Models\Project;
use Botble\RealEstate\Models\Property;
use Botble\RealEstate\Repositories\Interfaces\CategoryInterface;
use Botble\RealEstate\Repositories\Interfaces\ConsultInterface;
use Botble\RealEstate\Repositories\Interfaces\CurrencyInterface;
use Botble\RealEstate\Repositories\Interfaces\ProjectInterface;
use Botble\RealEstate\Repositories\Interfaces\PropertyInterface;
use Botble\RealEstate\Repositories\Interfaces\FavouritePropertyInterface;
use Botble\SeoHelper\SeoOpenGraph;
use Botble\Setting\Repositories\Interfaces\SettingInterface;
use Botble\Slug\Repositories\Interfaces\SlugInterface;
use EmailHandler;
use Exception;
use File;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Mimey\MimeTypes;
use RssFeed;
use RvMedia;
use SeoHelper;
use SlugHelper;
use Spatie\Feed\Feed;
use Spatie\Feed\FeedItem;
use Theme;
use Throwable;

class PublicController extends Controller
{

    /**
     * @param SendConsultRequest $request
     * @param BaseHttpResponse $response
     * @param ConsultInterface $consultRepository
     * @param PropertyInterface $propertyRepository
     * @param ProjectInterface $projectRepository
     * @return BaseHttpResponse
     * @throws Throwable
     */
    public function postSendConsult(
        SendConsultRequest $request,
        BaseHttpResponse $response,
        ConsultInterface $consultRepository,
        PropertyInterface $propertyRepository,
        ProjectInterface $projectRepository
    ) {
        try {
            $sendTo = null;
            $link = null;
            $subject = null;

            $sendTo = setting('theme-real-scout-email');

            if ($request->input('type') == 'project') {
                $request->merge(['project_id' => $request->input('data_id')]);
                $project = $projectRepository->findById($request->input('data_id'));
                if ($project) {
                    $link = $project->url;
                    $subject = $project->name;
                }
            } elseif ($request->input('type') == 'agent') {
                $account = \Botble\RealEstate\Models\Account::find($request->input('data_id'));
                if ($account) {
                    if ($account->email) {
                        $sendTo = $account->email;
                    }

                    $link = route('public.agent', $account->username);
                    $subject = $account->getFullName();
                }
            } else {
                $request->merge(['property_id' => $request->input('data_id')]);
                $property = $propertyRepository->findById($request->input('data_id'), ['author']);
                if ($property && $property->author->email) {
                    $sendTo = $property->author->email;
                }

                $link = $property->url;
                $subject = $property->name;
            }

            $consultEntry = new Consult();
            $consultEntry->name = $request->input('name');
            if ($request->input('type') == 'project') {
                $consultEntry->project_id = $request->input('data_id');
            } elseif ($request->input('type') != 'agent') {
                $consultEntry->property_id = $request->input('data_id');
            }

            $consultEntry->phone = $request->input('phone');
            $consultEntry->email = $request->input('email');
            $consultEntry->content = $request->input('content');
            $consultEntry->interest = $request->input('interest');
            $consultEntry->preferred_visit_date = $request->input('preferred_visit_date');
            $consultEntry->preferred_visit_time = $request->input('preferred_visit_time');
            $consultEntry->save();


            EmailHandler::setModule(REAL_ESTATE_MODULE_SCREEN_NAME)
                ->setVariableValues([
                    'consult_name' => $consultEntry->name ?? 'N/A',
                    'consult_email' => $consultEntry->email ?? 'N/A',
                    'consult_phone' => $consultEntry->phone ?? 'N/A',
                    'consult_content' => $consultEntry->content ?? 'N/A',
                    'consult_link' => $link ?? 'N/A',
                    'consult_subject' => $subject ?? 'N/A',
                    'consult_interest' => $consultEntry->interest ?? 'N/A',
                    'consult_preferred_date' => $consultEntry->preferred_visit_date ?? 'N/A',
                    'consult_preferred_time' => $consultEntry->preferred_visit_time ?? 'N/A',
                ])
                ->sendUsingTemplate('notice', $sendTo);

            return $response->setMessage(trans('plugins/real-estate::consult.email.success'));
        } catch (Exception $exception) {
            info($exception->getMessage());
            return $response
                ->setError()
                ->setMessage(trans('plugins/real-estate::consult.email.failed'));
        }
    }

    /**
     * @param string $key
     * @param SlugInterface $slugRepository
     * @param ProjectInterface $projectRepository
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\Http\Response|\Response
     * @throws \Illuminate\Contracts\Filesystem\FileNotFoundException
     */
    public function getProject(string $key, SlugInterface $slugRepository, ProjectInterface $projectRepository)
    {
        $slug = $slugRepository->getFirstBy([
            'slugs.key' => $key,
            'reference_type' => Project::class,
            'prefix' => SlugHelper::getPrefix(Project::class),
        ]);

        if (!$slug) {
            // Renamed since this link was shared/indexed - send it on to the new URL.
            $redirectUrl = \Botble\Slug\Models\SlugRedirect::targetUrl($key, Project::class, SlugHelper::getPrefix(Project::class));
            if ($redirectUrl) {
                return redirect()->to($redirectUrl, 301);
            }

            abort(404);
        }

        $project = $projectRepository->getFirstBy(
            ['id' => $slug->reference_id],
            ['*'],
            ['slugable', 'features', 'currency', 'category', 'facilities', 'investor']
        );

        if (!$project) {
            abort(404);
        }

        if ($project->slugable->key !== $key) {
            return redirect()->to($project->url);
        }

        SeoHelper::setTitle($project->name)->setDescription(Str::words($project->description, 120));

        $meta = new SeoOpenGraph;
        if ($project->image) {
            $meta->setImage(RvMedia::getImageUrl($project->image));
        }
        $meta->setDescription($project->description);
        $meta->setUrl($project->url);
        $meta->setTitle($project->name);
        $meta->setType('article');

        SeoHelper::setSeoOpenGraph($meta);

        Theme::breadcrumb()
            ->add(__('Home'), url('/'))
            ->add($project->name, $project->url);

        $relatedProjects = $projectRepository->getRelatedProjects(
            $project->id,
            theme_option('number_of_related_projects', 8)
        );

        Theme::asset()->usePath()->add(
            'validation-jquery-css',
            'libraries/jquery-validation/validationEngine.jquery.css'
        );
        Theme::asset()->add(
            'images-grid-css',
            'https://cdn.jsdelivr.net/gh/taras-d/images-grid/src/images-grid.min.css'
        );
        Theme::asset()->container('header')->add(
            'images-grid-js',
            'https://cdn.jsdelivr.net/gh/taras-d/images-grid/src/images-grid.min.js',
            ['jquery']
        );
        Theme::asset()->container('header')->usePath()->add(
            'jquery-validationEngine-vi-js',
            'libraries/jquery-validation/jquery.validationEngine-vi.js',
            ['jquery']
        );
        Theme::asset()->container('header')->usePath()->add(
            'jquery-validationEngine-js',
            'libraries/jquery-validation/jquery.validationEngine.js',
            ['jquery']
        );

        // Theme::asset()->add() sniffs style vs script from the URL's file
        // extension (via File::extension()), which is empty for a
        // query-string URL with no literal ".css" — it would silently
        // register this as a script and drop it. ->style() always
        // registers it as a stylesheet, matching the property detail page's
        // own registration of the same font pairing.
        Theme::asset()->style(
            'google-fonts-playfair-poppins',
            'https://fonts.googleapis.com/css2?family=Source+Sans+Pro:wght@400;500;600;700&display=swap'
        );
        // Dependency on 'style-css' (the theme's legacy stylesheet,
        // registered in config.php) forces Theme::asset()'s dependency sort
        // to render this AFTER it - without it, this would load BEFORE
        // style.css despite being registered later, and any override here
        // that ties in specificity with an equivalent legacy selector would
        // silently lose to the legacy rule instead of winning.
        Theme::asset()->add('project-detail-css', '/css/project-detail.css', ['style-css']);

        if (function_exists('admin_bar')) {
            admin_bar()->registerLink(__('Edit this project'), route('project.edit', $project->id));
        }

        do_action(BASE_ACTION_PUBLIC_RENDER_SINGLE, PROJECT_MODULE_SCREEN_NAME, $project);

        $images = [];
        foreach ($project->images as $image) {
            $images[] = RvMedia::getImageUrl($image, null, false, RvMedia::getDefaultImage());
        }

        return Theme::scope('real-estate.project', compact('project', 'images', 'relatedProjects'))->render();
    }

    /**
     * @param string $key
     * @param SlugInterface $slugRepository
     * @param PropertyInterface $propertyRepository
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\Http\Response|\Response
     * @throws \Illuminate\Contracts\Filesystem\FileNotFoundException
     */
    public function getProperty(
        string $key,
        SlugInterface $slugRepository,
        PropertyInterface $propertyRepository,
        FavouritePropertyInterface $favouritePropertyRepository
    ) {
        $slug = $slugRepository->getFirstBy([
            'slugs.key' => $key,
            'reference_type' => Property::class,
            'prefix' => SlugHelper::getPrefix(Property::class),
        ]);

        if (!$slug) {
            // Renamed since this link was shared/indexed - send it on to the new URL.
            $redirectUrl = \Botble\Slug\Models\SlugRedirect::targetUrl($key, Property::class, SlugHelper::getPrefix(Property::class));
            if ($redirectUrl) {
                return redirect()->to($redirectUrl, 301);
            }

            abort(404);
        }

        $property = $propertyRepository->getProperty(
            $slug->reference_id,
            ['slugable', 'project', 'currency', 'author', 'category', 'facilities']
        );

        $isFavourite = false;
        $userType = 'member';
        $user = auth('member')->user();

        if (!$user) {
            $user = auth('account')->user();
            $userType = 'agent';
        }

        if (!$user) {
            $isFavourite = false;
        }

        if ($user && $property) {
            $isFavourite = $favouritePropertyRepository->isFavourite($user->id, $property->id, $userType);
        }

        if (!$property) {
            abort(404);
        }

        if ($property->slugable->key !== $key) {
            return redirect()->to($property->url);
        }

        SeoHelper::setTitle($property->name)->setDescription(Str::words($property->description, 120));

        $meta = new SeoOpenGraph;
        if ($property->image) {
            $meta->setImage(RvMedia::getImageUrl($property->image));
        }
        $meta->setDescription($property->description);
        $meta->setUrl($property->url);
        $meta->setTitle($property->name);
        $meta->setType('article');

        SeoHelper::setSeoOpenGraph($meta);

        Theme::breadcrumb()
            ->add(__('Home'), url('/'))
            ->add($property->name, $property->url);

        Theme::asset()->usePath()->add(
            'validation-jquery-css',
            'libraries/jquery-validation/validationEngine.jquery.css'
        );
        Theme::asset()->add(
            'images-grid-css',
            'https://cdn.jsdelivr.net/gh/taras-d/images-grid/src/images-grid.min.css'
        );
        Theme::asset()->container('header')->add(
            'images-grid-js',
            'https://cdn.jsdelivr.net/gh/taras-d/images-grid/src/images-grid.min.js',
            ['jquery']
        );
        Theme::asset()->container('header')->usePath()->add(
            'jquery-validationEngine-vi-js',
            'libraries/jquery-validation/jquery.validationEngine-vi.js',
            ['jquery']
        );
        Theme::asset()->container('header')->usePath()->add(
            'jquery-validationEngine-js',
            'libraries/jquery-validation/jquery.validationEngine.js',
            ['jquery']
        );

        do_action(BASE_ACTION_PUBLIC_RENDER_SINGLE, PROPERTY_MODULE_SCREEN_NAME, $property);

        if (function_exists('admin_bar')) {
            admin_bar()->registerLink(__('Edit this property'), route('property.edit', $property->id));
        }

        $images = [];
        foreach ($property->images as $image) {
            $images[] = RvMedia::getImageUrl($image, null, false, RvMedia::getDefaultImage());
        }

        // Theme::asset()->add() sniffs style vs script from the URL's file
        // extension (via File::extension()), which is empty for a
        // query-string URL with no literal ".css" — it would silently
        // register this as a script and drop it. ->style() always
        // registers it as a stylesheet, matching FlexHomeController's
        // agent-detail-page registration of the same font pairing.
        Theme::asset()->style(
            'google-fonts-playfair-poppins',
            'https://fonts.googleapis.com/css2?family=Source+Sans+Pro:wght@400;500;600;700&display=swap'
        );
        // Dependency on 'style-css' (the theme's legacy stylesheet,
        // registered in config.php) forces Theme::asset()'s dependency sort
        // to render this AFTER it - without it, this was loading BEFORE
        // style.css despite being registered later, so every override here
        // that ties in specificity with an equivalent legacy selector (e.g.
        // two single-class selectors, neither !important) was silently
        // losing to the legacy rule instead of winning.
        // ?v=filemtime so browsers pick up CSS changes instead of a cached copy.
        // ->style(), not ->add(): add() sniffs the type from the URL extension
        // and silently drops a query-string CSS URL.
        Theme::asset()->style(
            'property-detail-css',
            asset('css/property-detail.css') . '?v=' . @filemtime(public_path('css/property-detail.css')),
            ['style-css']
        );

        $propertyRatings = $property->ratings()->where('status', 1);
        $propertyRatingAvg = (clone $propertyRatings)->avg('rating');
        $propertyRatingCount = (clone $propertyRatings)->count();

        // Similar Listings carousel - rendered server-side (not via the
        // <related> Vue component) so it doesn't depend on the theme's Vue
        // bundle. Same query the old ajax "related" type used.
        $similarProperties = collect();
        if ($property->category_id && $property->city_id) {
            $similarProperties = app(PropertyInterface::class)->getRelatedProperties([
                'property_id' => $property->id,
                'category_id' => $property->category_id,
                'city_id' => $property->city_id,
            ], (int) theme_option('number_of_related_properties', 8));
            $similarProperties->loadMissing(['author', 'currency', 'category', 'slugable']);
        }

        $favouriteIds = [];
        if ($user && $similarProperties->isNotEmpty()) {
            foreach ($similarProperties as $similarProperty) {
                if ($favouritePropertyRepository->isFavourite($user->id, $similarProperty->id, $userType)) {
                    $favouriteIds[] = $similarProperty->id;
                }
            }
        }

        // The visitor's own note on this property (members and agents).
        $propertyNote = null;
        if ($user) {
            $propertyNote = \Botble\RealEstate\Models\PropertyNote::query()
                ->forUser($user->getAuthIdentifier(), $userType)
                ->where('property_id', $property->id)
                ->first();
        }

        $listedAt = $property->date_published ?: $property->created_at;
        $daysListed = $listedAt ? (int) $listedAt->diffInDays(now()) : null;

        return Theme::scope(
            'real-estate.property',
            compact(
                'property',
                'images',
                'isFavourite',
                'propertyRatingAvg',
                'propertyRatingCount',
                'similarProperties',
                'favouriteIds',
                'daysListed',
                'propertyNote'
            )
        )->render();
    }

    /**
     * Printable sheet for a listing (/properties/{slug}/print). Same
     * visibility as the public page - the same repository lookup - so only
     * listings visitors can already see are printable; everything else 404s.
     * Rendered as a standalone view (no theme header/footer/assets).
     */
    public function getPropertyPrint(string $key, SlugInterface $slugRepository, PropertyInterface $propertyRepository)
    {
        $slug = $slugRepository->getFirstBy([
            'slugs.key' => $key,
            'reference_type' => Property::class,
            'prefix' => SlugHelper::getPrefix(Property::class),
        ]);
        abort_unless($slug, 404);

        $property = $propertyRepository->getProperty(
            $slug->reference_id,
            ['slugable', 'currency', 'author', 'category', 'city']
        );
        abort_unless($property, 404);

        $detailSections = \Botble\RealEstate\Supports\PropertyAttributes\PropertySchema::displaySections($property);

        return response()
            ->view(Theme::getThemeNamespace() . '::views.real-estate.property-print', compact('property', 'detailSections'))
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /**
     * @param Request $request
     * @param ProjectInterface $projectRepository
     * @param CategoryInterface $categoryRepository
     * @param BaseHttpResponse $response
     * @return BaseHttpResponse|\Response
     */
    public function getProjects(
        Request $request,
        ProjectInterface $projectRepository,
        CategoryInterface $categoryRepository,
        BaseHttpResponse $response
    ) {

        SeoHelper::setTitle(__('Projects'));

        $name = $request->input('name');
        $cityId = $request->input('city_id');
        $categoryId = $request->input('category_id');
        $hasFilters = (bool) ($name || $cityId || $categoryId);

        // Fixed at 6 to match the design's 2x3 grid, regardless of the
        // admin-configurable theme_option (which already defaults to 12 for
        // flex-home's own paginated grid) - only an explicit ?per_page=
        // overrides it.
        $perPage = (int) ($request->input('per_page') ?: 6);

        $projects = Project::query()
            ->with(['currency', 'city', 'category', 'investor'])
            ->when($name, fn ($query) => $query->where('name', 'LIKE', '%' . $name . '%'))
            ->when($cityId, fn ($query) => $query->where('city_id', $cityId))
            ->when($categoryId, fn ($query) => $query->where('category_id', $categoryId))
            ->orderByDesc('created_at')
            ->paginate($perPage);

        $spotlightProject = Project::query()
            ->with(['currency', 'city', 'features'])
            ->where('is_featured', true)
            ->inRandomOrder()
            ->first();

        if (!$spotlightProject) {
            $spotlightProject = Project::query()
                ->with(['currency', 'city', 'features'])
                ->orderByDesc('created_at')
                ->first();
        }

        $categories = $categoryRepository->pluck('re_categories.name', 're_categories.id');
        $cities = City::select('id', 'name')
            ->where('status', 'published')
            ->where('country_id', session('visitor_location.country_id', 166))
            ->get();

        // Both the bottom CTA and the spotlight's "Contact Us" button link
        // to the Contact CMS page - resolved via its Slug row the same way
        // partials/home-page-new/cta-move.blade.php already does (the Page
        // model has no "url" accessor).
        $contactUrl = '#';
        $contactPage = app(\Botble\Page\Repositories\Interfaces\PageInterface::class)->getFirstBy(['name' => 'Contact']);
        if ($contactPage) {
            $contactSlug = app(SlugInterface::class)->getFirstBy([
                'reference_id' => $contactPage->id,
                'reference_type' => \Botble\Page\Models\Page::class,
            ]);
            if ($contactSlug) {
                $contactUrl = url($contactSlug->key);
            }
        }

        Theme::breadcrumb()
            ->add(__('Home'), url('/'))
            ->add(__('Projects'), route('public.projects'));

        return Theme::scope(
            'real-estate.projects',
            compact('categories', 'cities', 'projects', 'spotlightProject', 'hasFilters', 'name', 'cityId', 'categoryId', 'contactUrl')
        )->render();
    }

    /**
     * @param Request $request
     * @param PropertyInterface $propertyRepository
     * @param BaseHttpResponse $response
     * @return BaseHttpResponse|\Response
     */
    public function getProperties(
        Request $request,
        PropertyInterface $propertyRepository,
        CategoryInterface $categoryRepository,
        BaseHttpResponse $response
    ) {
        SeoHelper::setTitle(__('Properties'));
        /*
                $filters = [
                    'keyword'     => $request->input('k'),
                    'type'        => $request->input('type'),
                    'bedroom'     => $request->input('bedroom'),
                    'bathroom'    => $request->input('bathroom'),
                    'floor'       => $request->input('floor'),
                    'min_price'   => $request->input('min_price'),
                    'max_price'   => $request->input('max_price'),
                    'min_square'  => $request->input('min_square'),
                    'max_square'  => $request->input('max_square'),
                    'project'     => $request->input('project'),
                    'category_id' => $request->input('category_id'),
                    'city'        => $request->input('city'),
                    'city_id'     => $request->input('city_id'),
                    'location'    => $request->input('location'),
                    'sort_by'     => $request->input('sort_by'),
                    'latitude'    => $request->input('latitude'),
                    'longitude'   => $request->input('longitude'),
                    'latLngs-1'   => $request->input('latLngs-1'),
                    'latLngs-2'   => $request->input('latLngs-2'),
                    'latLngs-3'   => $request->input('latLngs-3'),
                    'latLngs-4'   => $request->input('latLngs-4')
                ];*/
        $chosenArr = $request->get('k');
        $chosenFullArr = array();
        $cities = City::select('id', 'name')
            ->where('status', 'published')
            ->where('country_id', session('visitor_location.country_id', 166))
            ->get();
        // $cities = [];
        // echo '<pre>';
        // print_r($cities);
        // exit();
        if (!isset($chosenArr))
            $chosenArr = array();
        else {
            $chosenFullArr = $chosenArr;
            foreach ($chosenArr as $key => $val) {
                $chosenArr[$key] = substr($val, 0, 15);
            }

        }

        $category_id = $request->get('category_id');
        $parent_id = 0;
        if ($category_id != "")
            $parent_id = getParentCategory($category_id);
        /*   $params = [
               'paginate' => [
                   'per_page'      => $request->input('per_page') ? (int)$request->input('per_page') : (int)theme_option('number_of_properties_per_page',
                       12),
                   'current_paged' => $request->input('page', 1),
               ],
               'order_by' => ['re_properties.created_at' => 'DESC'],
           ];

           $properties = $propertyRepository->getProperties($filters, $params);
           Theme::breadcrumb()
               ->add(__('Home'), url('/'))
               ->add(__('Properties'), route('public.properties'));

           if ($request->ajax()) {
               return $response->setData(Theme::partial('search-suggestion', ['items' => $properties]));
           }*/

        $categories = $categoryRepository->pluck('re_categories.name', 're_categories.id');

        // 3 random live listings for the highlights strip. ORDER BY RAND()
        // made MySQL read and sort every matching row on each page view;
        // instead, the matching ids are cached for 10 minutes, a few are
        // picked at random in PHP, and those are loaded with the SAME
        // filters re-applied - so a listing that expired/was unpublished
        // since the id list was cached is simply skipped, never shown.
        $liveProperties = function () {
            return Property::query()
                ->notExpired()
                ->whereNotIn('status', [PropertyStatusEnum::UNPUBLISHED])
                ->published();
        };

        $randomPoolIds = \Illuminate\Support\Facades\Cache::remember(
            'properties_page_random_pool_v1',
            now()->addMinutes(10),
            fn () => $liveProperties()->pluck('re_properties.id')->all()
        );

        $randomProperties = $liveProperties()
            ->with(['currency', 'city.state', 'category'])
            ->whereIn('re_properties.id', collect($randomPoolIds)->shuffle()->take(6)->all())
            ->get()
            ->shuffle()
            ->take(3)
            ->values();

        return Theme::scope('real-estate.properties', compact('categories', 'chosenArr', 'category_id', 'parent_id', 'chosenFullArr', 'cities', 'randomProperties'))->render();
    }

    /**
     * @param Request $request
     * @param PropertyInterface $propertyRepository
     * @param BaseHttpResponse $response
     * @return BaseHttpResponse|\Response
     */
    public function getPropertyCategory(
        $key,
        Request $request,
        SlugInterface $slugRepository,
        PropertyInterface $propertyRepository,
        CategoryInterface $categoryRepository
    ) {
        $slug = $slugRepository->getFirstBy([
            'slugs.key' => $key,
            'reference_type' => Category::class,
            'prefix' => SlugHelper::getPrefix(Category::class),
        ]);

        if (!$slug) {
            // Renamed since this link was shared/indexed - send it on to the new URL.
            $redirectUrl = \Botble\Slug\Models\SlugRedirect::targetUrl($key, Category::class, SlugHelper::getPrefix(Category::class));
            if ($redirectUrl) {
                return redirect()->to($redirectUrl, 301);
            }

            abort(404);
        }

        $category = $categoryRepository->getFirstBy(
            ['id' => $slug->reference_id],
            ['*'],
            ['slugable']
        );

        if (!$category) {
            abort(404);
        }

        SeoHelper::setTitle($category->name)->setDescription(Str::words($category->description, 120));

        $meta = new SeoOpenGraph;
        $meta->setDescription($category->description);
        $meta->setUrl($category->url);
        $meta->setTitle($category->name);
        $meta->setType('article');

        SeoHelper::setSeoOpenGraph($meta);

        Theme::breadcrumb()
            ->add(__('Home'), url('/'))
            ->add($category->name, $category->url);

        $filters = [
            'category_id' => $category->id,
        ];

        $params = [
            'paginate' => [
                'per_page' => theme_option('number_of_properties_per_page', 12),
                'current_paged' => $request->input('page', 1),
            ],
            'order_by' => ['re_properties.created_at' => 'DESC'],
        ];

        $properties = $propertyRepository->getProperties($filters, $params);

        return Theme::scope('real-estate.property-category', compact('category', 'properties'))->render();
    }

    /**
     * Switch the visitor's display currency. Stored only in the visitor's
     * own `app_currency` cookie (1 year) - never in the database, so it
     * can't affect anyone else. Rendering reads it via CurrencySupport.
     *
     * @param Request $request
     * @param BaseHttpResponse $response
     * @param string|null $code ISO code, i.e. the currency title
     * @return BaseHttpResponse|\Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */
    public function changeCurrency(Request $request, BaseHttpResponse $response, $code = null)
    {
        $code = $code ?: $request->input('currency');
        $currency = is_string($code) ? cms_currency()->findByCode($code) : null;

        if (! $currency) {
            return $request->expectsJson()
                ? $response->setError()->setCode(404)->setMessage(__('Currency not found.'))
                : redirect($this->safePreviousUrl());
        }

        $cookie = cookie(\Botble\RealEstate\Supports\CurrencySupport::COOKIE, $currency->title, 60 * 24 * 365);

        if ($request->expectsJson()) {
            return response()->json(['error' => false, 'data' => ['currency' => $currency->title]])->withCookie($cookie);
        }

        return redirect($this->safePreviousUrl())->withCookie($cookie);
    }

    /**
     * SCRUM-129 - the top bar's area unit picker: saves the visitor's unit in
     * their own cookie (never the admin default) and goes back, the same way
     * changeCurrency() does. {unit} is the URL-safe code (ft2, yards, m2,
     * marla); the cookie holds the display code (ft², yards, m², marla).
     */
    public function changeAreaUnit(Request $request, BaseHttpResponse $response, $unit)
    {
        $codes = array_combine(array_keys(area_unit_labels()), array_keys(area_unit_choices()));
        $areaUnit = is_string($unit) ? ($codes[$unit] ?? null) : null;

        if (! $areaUnit) {
            return $request->expectsJson()
                ? $response->setError()->setCode(404)->setMessage(__('Unknown area unit.'))
                : redirect($this->safePreviousUrl());
        }

        $cookie = cookie(AREA_UNIT_COOKIE, $areaUnit, 60 * 24 * 365);

        if ($request->expectsJson()) {
            return response()->json(['error' => false, 'data' => ['area_unit' => $unit]])->withCookie($cookie);
        }

        return redirect($this->safePreviousUrl())->withCookie($cookie);
    }

    /**
     * The page the visitor came from, if it is on this site; home otherwise.
     */
    protected function safePreviousUrl(): string
    {
        $previous = url()->previous();

        return $previous && parse_url($previous, PHP_URL_HOST) === request()->getHost()
            ? $previous
            : url('/');
    }

    /**
     * @param PropertyInterface $propertyRepository
     * @return Feed
     */
    public function getPropertyFeeds(PropertyInterface $propertyRepository)
    {
        if (!is_plugin_active('rss-feed')) {
            abort(404);
        }

        $data = $propertyRepository->getProperties([], [
            'take' => 20,
            'with' => ['slugable', 'category', 'author']
        ]);

        $feedItems = collect([]);

        foreach ($data as $item) {
            $imageURL = RvMedia::getImageUrl($item->image, null, false, RvMedia::getDefaultImage());

            $feedItems[] = FeedItem::create()
                ->id($item->id)
                ->title(clean($item->name))
                ->summary(clean($item->description))
                ->updated($item->updated_at)
                ->enclosure($imageURL)
                ->enclosureType((new MimeTypes)->getMimeType(File::extension($imageURL)))
                ->enclosureLength(RssFeed::remoteFilesize($imageURL))
                ->category($item->category->name)
                ->link((string) $item->url)
                ->author($item->author_id ? $item->author->getFullName() : '');
        }

        return RssFeed::renderFeedItems($feedItems, 'Properties feed', 'Latest properties from ' . theme_option('site_title'));
    }
}
