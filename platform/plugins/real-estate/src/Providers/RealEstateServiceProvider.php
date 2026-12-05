<?php

namespace Botble\RealEstate\Providers;

use Botble\RealEstate\Supports\FeatureFlag;
use App\Models\MemberActivityLog;
use Botble\Base\Supports\Helper;
use Botble\Base\Traits\LoadAndPublishDataTrait;
use Botble\RealEstate\Commands\RenewPropertiesCommand;
use Botble\RealEstate\Http\Middleware\RedirectIfAccount;
use Botble\RealEstate\Http\Middleware\RedirectIfMember;
use Botble\RealEstate\Http\Middleware\RedirectIfNotAccount;
use Botble\RealEstate\Models\Account;
use Botble\RealEstate\Models\AccountActivityLog;
use Botble\RealEstate\Models\Category;
use Botble\RealEstate\Models\CategoryDocument;
use Botble\RealEstate\Models\Consult;
use Botble\RealEstate\Models\Currency;
use Botble\RealEstate\Models\Document;
use Botble\RealEstate\Models\Facility;
use Botble\RealEstate\Models\Feature;
use Botble\RealEstate\Models\Investor;
use Botble\RealEstate\Models\Member;
use Botble\RealEstate\Models\Package;
use Botble\RealEstate\Models\SpokenLanguage;
use BeyondCode\Vouchers\Models\Voucher;
use Botble\RealEstate\Models\Project;
use Botble\RealEstate\Models\Property;
use Botble\RealEstate\Models\FavouriteProperty;
use Botble\RealEstate\Models\Template;
use Botble\RealEstate\Models\Transaction;
use Botble\RealEstate\Models\Wanted;
use Botble\RealEstate\Repositories\Caches\AccountActivityLogCacheDecorator;
use Botble\RealEstate\Repositories\Caches\AccountCacheDecorator;
use Botble\RealEstate\Repositories\Caches\CategoryCacheDecorator;
use Botble\RealEstate\Repositories\Caches\CategoryDocumentCacheDecorator;
use Botble\RealEstate\Repositories\Caches\DocumentCacheDecorator;
use Botble\RealEstate\Repositories\Caches\MemberActivityLogCacheDecorator;
use Botble\RealEstate\Repositories\Caches\MemberCacheDecorator;
use Botble\RealEstate\Repositories\Caches\TemplateCacheDecorator;
use Botble\RealEstate\Repositories\Caches\VoucherCacheDecorator;
use Botble\RealEstate\Repositories\Caches\WantedCacheDecorator;
use Botble\RealEstate\Repositories\Caches\ConsultCacheDecorator;
use Botble\RealEstate\Repositories\Caches\CurrencyCacheDecorator;
use Botble\RealEstate\Repositories\Caches\FacilityCacheDecorator;
use Botble\RealEstate\Repositories\Caches\FeatureCacheDecorator;
use Botble\RealEstate\Repositories\Caches\InvestorCacheDecorator;
use Botble\RealEstate\Repositories\Caches\PackageCacheDecorator;
use Botble\RealEstate\Repositories\Caches\SpokenLanguageCacheDecorator;
use Botble\RealEstate\Repositories\Caches\ProjectCacheDecorator;
use Botble\RealEstate\Repositories\Caches\PropertyCacheDecorator;
use Botble\RealEstate\Repositories\Caches\FavouritePropertyCacheDecorator;
use Botble\RealEstate\Repositories\Caches\TransactionCacheDecorator;
use Botble\RealEstate\Repositories\Eloquent\AccountActivityLogRepository;
use Botble\RealEstate\Repositories\Eloquent\AccountRepository;
use Botble\RealEstate\Repositories\Eloquent\CategoryDocumentRepository;
use Botble\RealEstate\Repositories\Eloquent\CategoryRepository;
use Botble\RealEstate\Repositories\Eloquent\ConsultRepository;
use Botble\RealEstate\Repositories\Eloquent\CurrencyRepository;
use Botble\RealEstate\Repositories\Eloquent\DocumentRepository;
use Botble\RealEstate\Repositories\Eloquent\FacilityRepository;
use Botble\RealEstate\Repositories\Eloquent\FeatureRepository;
use Botble\RealEstate\Repositories\Eloquent\InvestorRepository;
use Botble\RealEstate\Repositories\Eloquent\MemberActivityLogRepository;
use Botble\RealEstate\Repositories\Eloquent\MemberRepository;
use Botble\RealEstate\Repositories\Eloquent\PackageRepository;
use Botble\RealEstate\Repositories\Eloquent\SpokenLanguageRepository;
use Botble\RealEstate\Repositories\Eloquent\ProjectRepository;
use Botble\RealEstate\Repositories\Eloquent\PropertyRepository;
use Botble\RealEstate\Repositories\Eloquent\FavouritePropertyRepository;
use Botble\RealEstate\Repositories\Eloquent\TemplateRepository;
use Botble\RealEstate\Repositories\Eloquent\TransactionRepository;
use Botble\RealEstate\Repositories\Eloquent\VoucherRepository;
use Botble\RealEstate\Repositories\Eloquent\WantedRepository;
use Botble\RealEstate\Repositories\Interfaces\AccountActivityLogInterface;
use Botble\RealEstate\Repositories\Interfaces\AccountInterface;
use Botble\RealEstate\Repositories\Interfaces\CategoryDocumentInterface;
use Botble\RealEstate\Repositories\Interfaces\CategoryInterface;
use Botble\RealEstate\Repositories\Interfaces\ConsultInterface;
use Botble\RealEstate\Repositories\Interfaces\CurrencyInterface;
use Botble\RealEstate\Repositories\Interfaces\DocumentInterface;
use Botble\RealEstate\Repositories\Interfaces\FacilityInterface;
use Botble\RealEstate\Repositories\Interfaces\FeatureInterface;
use Botble\RealEstate\Repositories\Interfaces\InvestorInterface;
use Botble\RealEstate\Repositories\Interfaces\MemberActivityLogInterface;
use Botble\RealEstate\Repositories\Interfaces\MemberInterface;
use Botble\RealEstate\Repositories\Interfaces\PackageInterface;
use Botble\RealEstate\Repositories\Interfaces\SpokenLanguageInterface;
use Botble\RealEstate\Repositories\Interfaces\ProjectInterface;
use Botble\RealEstate\Repositories\Interfaces\PropertyInterface;
use Botble\RealEstate\Repositories\Interfaces\FavouritePropertyInterface;
use Botble\RealEstate\Repositories\Interfaces\TemplateInterface;
use Botble\RealEstate\Repositories\Interfaces\TransactionInterface;
use Botble\RealEstate\Repositories\Interfaces\VoucherInterface;
use Botble\RealEstate\Repositories\Interfaces\WantedInterface;
use Botble\Support\Repositories\Caches\CacheAbstractDecorator;
use Botble\Support\Repositories\Eloquent\RepositoriesAbstract;
use EmailHandler;
use Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\ServiceProvider;
use Language;
use SeoHelper;
use SlugHelper;

class RealEstateServiceProvider extends ServiceProvider
{
    use LoadAndPublishDataTrait;

    public function register()
    {
        $this->app->singleton(PropertyInterface::class, function () {
            return new PropertyCacheDecorator(
                new PropertyRepository(new Property)
            );
        });

        $this->app->singleton(FavouritePropertyInterface::class, function () {
            return new FavouritePropertyCacheDecorator(
                new FavouritePropertyRepository(new FavouriteProperty)
            );
        });

        $this->app->singleton(ProjectInterface::class, function () {
            return new ProjectCacheDecorator(
                new ProjectRepository(new Project)
            );
        });

        $this->app->singleton(FeatureInterface::class, function () {
            return new FeatureCacheDecorator(
                new FeatureRepository(new Feature)
            );
        });

        $this->app->singleton(SpokenLanguageInterface::class, function () {
            return new SpokenLanguageCacheDecorator(
                new SpokenLanguageRepository(new SpokenLanguage)
            );
        });

        $this->app->bind(InvestorInterface::class, function () {
            return new InvestorCacheDecorator(new InvestorRepository(new Investor));
        });

        $this->app->bind(CurrencyInterface::class, function () {
            return new CurrencyCacheDecorator(
                new CurrencyRepository(new Currency)
            );
        });

        $this->app->bind(ConsultInterface::class, function () {
            return new ConsultCacheDecorator(
                new ConsultRepository(new Consult)
            );
        });

        $this->app->bind(CategoryInterface::class, function () {
            return new CategoryCacheDecorator(
                new CategoryRepository(new Category)
            );
        });
        $this->app->bind(WantedInterface::class, function () {
            return new WantedCacheDecorator(
                new WantedRepository(new Wanted)
            );
        });
        $this->app->bind(MemberInterface::class, function () {
            return new MemberCacheDecorator(
                new MemberRepository(new Member)
            );
        });
        $this->app->bind(FacilityInterface::class, function () {
            return new FacilityCacheDecorator(
                new FacilityRepository(new Facility)
            );
        });

        config([
            'auth.guards.account' => [
                'driver' => 'session',
                'provider' => 'accounts',
            ],
            'auth.providers.accounts' => [
                'driver' => 'eloquent',
                'model' => Account::class,
            ],
            'auth.passwords.accounts' => [
                'provider' => 'accounts',
                'table' => 're_account_password_resets',
                'expire' => 60,
            ],
            'auth.guards.account-api' => [
                'driver' => 'passport',
                'provider' => 'accounts',
            ]/*,
            'auth.guards.member'     => [
                'driver'   => 'session',
                'provider' => 'members',
            ],
            'auth.providers.members' => [
                'driver' => 'eloquent',
                'model'  => Member::class,
            ],*/
        ]);

        $router = $this->app->make('router');

        $router->aliasMiddleware('account', RedirectIfNotAccount::class);
        $router->aliasMiddleware('account.guest', RedirectIfAccount::class);
        $router->aliasMiddleware('re.feature-flag', \Botble\RealEstate\Http\Middleware\EnsureFeatureFlag::class);
        //   $router->aliasMiddleware('member.guest', RedirectIfMember::class);

        $this->app->bind(AccountInterface::class, function () {
            return new AccountCacheDecorator(new AccountRepository(new Account));
        });

        $this->app->bind(AccountActivityLogInterface::class, function () {
            return new AccountActivityLogCacheDecorator(new AccountActivityLogRepository(new AccountActivityLog));
        });
        $this->app->bind(MemberActivityLogInterface::class, function () {
            return new MemberActivityLogCacheDecorator(new MemberActivityLogRepository(new MemberActivityLog()));
        });

        $this->app->bind(PackageInterface::class, function () {
            return new PackageCacheDecorator(
                new PackageRepository(new Package)
            );
        });

        $this->app->bind(DocumentInterface::class, function () {
            return new DocumentCacheDecorator(
                new DocumentRepository(new Document())
            );
        });

        $this->app->bind(CategoryDocumentInterface::class, function () {
            return new CategoryDocumentCacheDecorator(
                new CategoryDocumentRepository(new CategoryDocument())
            );
        });

        $this->app->bind(TemplateInterface::class, function () {
            return new TemplateCacheDecorator(
                new TemplateRepository(new Template())
            );
        });

        $this->app->bind(VoucherInterface::class, function () {
            return new VoucherCacheDecorator(
                new VoucherRepository(new Voucher)
            );
        });

        $this->app->singleton(TransactionInterface::class, function () {
            return new TransactionCacheDecorator(new TransactionRepository(new Transaction));
        });

        Helper::autoload(__DIR__ . '/../../helpers');
    }

    public function boot()
    {
        SlugHelper::registerModule(Property::class, 'Real Estate Properties');
        SlugHelper::registerModule(Category::class, 'Real Estate Property Categories');
        SlugHelper::registerModule(Project::class, 'Real Estate Projects');
        SlugHelper::setPrefix(Project::class, 'projects');
        SlugHelper::setPrefix(Property::class, 'properties');
        SlugHelper::setPrefix(Category::class, 'property-category');

        $this->setNamespace('plugins/real-estate')
            ->loadAndPublishConfigurations(['permissions', 'email', 'wizard-email', 'real-estate', 'assets'])
            ->loadMigrations()
            ->loadAndPublishViews()
            ->loadAndPublishTranslations()
            ->loadRoutes(['api', 'web'])
            ->publishAssets();

        $this->registerPublicCacheInvalidation();

        Event::listen(RouteMatched::class, function () {
            dashboard_menu()
                ->registerItem([
                    'id' => 'cms-plugins-real-estate',
                    'priority' => 5,
                    'parent_id' => null,
                    'name' => 'plugins/real-estate::real-estate.name',
                    'icon' => 'fa fa-bed',
                    'permissions' => ['projects.index'],
                ])
                ->registerItem([
                    'id' => 'cms-plugins-property',
                    'priority' => 0,
                    'parent_id' => 'cms-plugins-real-estate',
                    'name' => 'plugins/real-estate::property.name',
                    'icon' => null,
                    'url' => route('property.index'),
                    'permissions' => ['property.index'],
                ])
                ->registerItem([
                    'id' => 'cms-plugins-project',
                    'priority' => 1,
                    'parent_id' => 'cms-plugins-real-estate',
                    'name' => 'plugins/real-estate::project.name',
                    'icon' => null,
                    'url' => route('project.index'),
                    'permissions' => ['project.index'],
                ])
                ->registerItem([
                    'id' => 'cms-plugins-re-feature',
                    'priority' => 2,
                    'parent_id' => 'cms-plugins-real-estate',
                    'name' => 'plugins/real-estate::feature.name',
                    'icon' => null,
                    'url' => route('property_feature.index'),
                    'permissions' => ['property_feature.index'],
                ])
                ->registerItem([
                    'id' => 'cms-plugins-facility',
                    'priority' => 3,
                    'parent_id' => 'cms-plugins-real-estate',
                    'name' => 'plugins/real-estate::facility.name',
                    'icon' => null,
                    'url' => route('facility.index'),
                    'permissions' => ['facility.index'],
                ])
                ->registerItem([
                    'id' => 'cms-plugins-agent-spoken-language',
                    'priority' => 4,
                    'parent_id' => 'cms-plugins-real-estate',
                    'name' => 'plugins/real-estate::spoken-language.name',
                    'icon' => null,
                    'url' => route('agent_spoken_language.index'),
                    'permissions' => ['agent_spoken_language.index'],
                ])
                ->registerItem([
                    'id' => 'cms-plugins-investor',
                    'priority' => 3,
                    'parent_id' => 'cms-plugins-real-estate',
                    'name' => 'plugins/real-estate::investor.name',
                    'icon' => null,
                    'url' => route('investor.index'),
                    'permissions' => ['investor.index'],
                ])
                ->registerItem([
                    'id' => 'cms-plugins-real-estate-settings',
                    'priority' => 999,
                    'parent_id' => 'cms-plugins-real-estate',
                    'name' => 'plugins/real-estate::real-estate.settings',
                    'icon' => null,
                    'url' => route('real-estate.settings'),
                    'permissions' => ['real-estate.settings'],
                ])
                ->registerItem([
                    'id' => 'cms-plugins-real-estate-feature-flags',
                    'priority' => 5,
                    'parent_id' => null,
                    'name' => 'Feature Flags',
                    'icon' => 'fas fa-flag',
                    'url' => route('real-estate.feature-flags'),
                    'permissions' => ['real-estate.feature-flags'],
                ])
                ->registerItem([
                    'id' => 'cms-plugins-consult',
                    'priority' => 6,
                    'parent_id' => null,
                    'name' => 'plugins/real-estate::consult.name',
                    'icon' => 'fas fa-headset',
                    'url' => route('consult.index'),
                    'permissions' => ['consult.index'],
                ])
                ->registerItem([
                    'id' => 'cms-plugins-agent-application',
                    'priority' => 7,
                    'parent_id' => null,
                    'name' => 'plugins/real-estate::agent-application.name',
                    'icon' => 'fas fa-user-tie',
                    'url' => route('agent-application.index'),
                    'permissions' => ['agent-application.index'],
                ])
                ->registerItem([
                    'id' => 'cms-plugins-real-estate-category',
                    'priority' => 4,
                    'parent_id' => 'cms-plugins-real-estate',
                    'name' => 'plugins/real-estate::category.name',
                    'icon' => null,
                    'url' => route('property_category.index'),
                    'permissions' => ['property_category.index'],
                ])
                ->registerItem([
                    'id' => 'cms-plugins-real-estate-account',
                    'priority' => 22,
                    'parent_id' => null,
                    'name' => 'plugins/real-estate::account.name',
                    'icon' => 'fa fa-users',
                    'url' => route('account.index'),
                    'permissions' => ['account.index'],
                ])
                ->registerItem([
                    'id' => 'cms-plugins-real-estate-member',
                    'priority' => 22,
                    'parent_id' => null,
                    'name' => 'Members',
                    'icon' => 'fa fa-users',
                    'url' => route('member.index'),
                    'permissions' => ['member.index'],
                ])
                ->registerItem([
                    'id' => 'cms-plugins-package',
                    'priority' => 23,
                    'parent_id' => null,
                    'name' => 'plugins/real-estate::package.name',
                    'icon' => 'fas fa-money-check-alt',
                    'url' => route('package.index'),
                    'permissions' => ['package.index'],
                ])
                ->registerItem([
                    'id' => 'cms-plugins-property-documents',
                    'priority' => 24,
                    'parent_id' => null,
                    'name' => 'Property Documents',
                    'icon' => 'fas fa-file',
                    'url' => route('document.index'),
                    'permissions' => ['document.index'],
                ])
                ->registerItem([
                    'id' => 'cms-plugins-documents',
                    'priority' => 25,
                    'parent_id' => 'cms-plugins-property-documents',
                    'name' => 'Documents',
                    'url' => route('document.index'),
                    'permissions' => ['document.index'],
                ])
                ->registerItem([
                    'id' => 'cms-plugins-category-documents',
                    'priority' => 26,
                    'parent_id' => 'cms-plugins-property-documents',
                    'name' => 'Category Documents',
                    'url' => route('category-document.index'),
                    'permissions' => ['category-document.index'],
                ])
                ->registerItem([
                    'id' => 'cms-plugins-description-templates',
                    'priority' => 27,
                    'parent_id' => null,
                    'name' => 'Description Templates',
                    'icon' => 'fas fa-file-alt',
                    'url' => route('template.index'),
                    'permissions' => ['template.index'],
                ])
                ->registerItem([
                    'id' => 'cms-plugins-wanted',
                    'priority' => 28,
                    'parent_id' => null,
                    'name' => 'Leads',
                    'icon' => 'fas fa-file-alt',
                    'url' => route('wanted.index'),
                    'permissions' => ['wanted.index'],
                ])
                ->registerItem([
                    'id' => 'cms-plugins-currencies',
                    'priority' => 29,
                    'parent_id' => null,
                    'name' => 'Currencies',
                    'icon' => 'fab fa-gg',
                    'url' => route('currencies.index'),
                    'permissions' => ['currencies.index'],
                ]);

            // SCRUM-116: categories and amenities are code-defined now; the old
            // admin screens stay in the codebase but are hidden behind flags.
            if (! FeatureFlag::enabled(FeatureFlag::PROPERTY_FEATURES_ADMIN)) {
                dashboard_menu()->removeItem('cms-plugins-re-feature', 'cms-plugins-real-estate');
            }

            if (! FeatureFlag::enabled(FeatureFlag::PROPERTY_CATEGORIES_ADMIN)) {
                dashboard_menu()->removeItem('cms-plugins-real-estate-category', 'cms-plugins-real-estate');
            }

        });

        $this->app->register(CommandServiceProvider::class);

        $this->app->booted(function () {
            $modules = [
                Property::class,
                Project::class,
            ];

            if (defined('LANGUAGE_MODULE_SCREEN_NAME')) {
                Language::registerModule($modules);
                Language::registerModule([
                    Feature::class,
                    Investor::class,
                    Category::class,
                    Facility::class,
                ]);
            }

            SeoHelper::registerModule($modules);

            $this->app->make(Schedule::class)->command(RenewPropertiesCommand::class)->dailyAt('23:30');

            EmailHandler::addTemplateSettings(REAL_ESTATE_MODULE_SCREEN_NAME, config('plugins.real-estate.email', []));

            // Registered under the plugin's own folder name ('real-estate'),
            // matching every EmailHandler::setModule('real-estate') call site
            // in this plugin (PropertyWizardController etc.) - unlike the
            // 'GEM' module above, this makes the shipped .tpl files the
            // actual default content admins see/edit, not an empty template.
            EmailHandler::addTemplateSettings('real-estate', config('plugins.real-estate.wizard-email', []));

            $this->app->register(HookServiceProvider::class);
        });

        $this->app->register(EventServiceProvider::class);

        if (is_plugin_active('rss-feed') && \Route::has('feeds.properties')) {
    \RssFeed::addFeedLink(route('feeds.properties'), 'Properties feed');
}
    }

    /**
     * Clears the cached public lookups whenever their source rows change,
     * so admin edits show up immediately instead of after the cache TTL:
     * the search bar's category tree and city list
     * (theme_search_category_tree() / theme_search_cities() in the theme's
     * functions.php), the header's category/city caches and the wizard's
     * category list.
     */
    protected function registerPublicCacheInvalidation(): void
    {
        $forgetCategoryCaches = function () {
            foreach (['search_bar_category_tree_v1', 'public_category_tree', 'public_categories_flat', 'wizard_ref_categories_v3'] as $key) {
                \Illuminate\Support\Facades\Cache::forget($key);
            }
        };
        Category::saved($forgetCategoryCaches);
        Category::deleted($forgetCategoryCaches);

        // City lists are cached per country, so bump a version number that
        // is part of every city-list key instead of forgetting each one.
        $forgetCityCaches = function () {
            \Illuminate\Support\Facades\Cache::forever('search_bar_cities_version', (int) (microtime(true) * 1000));
            \Illuminate\Support\Facades\Cache::forget('public_cities_list');
        };
        foreach ([\Botble\Location\Models\City::class, \Botble\Location\Models\State::class] as $model) {
            if (class_exists($model)) {
                $model::saved($forgetCityCaches);
                $model::deleted($forgetCityCaches);
            }
        }
    }
}
