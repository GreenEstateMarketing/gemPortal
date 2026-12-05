<?php

/*
 * Automatic machine translation of database content (English -> Urdu).
 *
 * Text is translated by a scheduled command (translations:process) and
 * stored in db_translations, keyed by a hash of the English text. Models
 * using App\Support\DbTranslation\TranslatesDbContent return the stored
 * translation when the visitor's locale is one of `locales`; until a
 * translation exists, the English text is shown.
 *
 * Provider credentials live in config/services.php ('translator').
 */
return [

    'enabled' => env('DB_TRANSLATION_ENABLED', true),

    'source_locale' => 'en',

    // Locales that get machine-translated content.
    'locales' => ['ur'],

    // HTML up to this many characters is sent whole (keeps sentence context
    // across inline tags like <strong>). Longer HTML is translated text node
    // by text node so markup is never sent, which keeps big pages (e.g. the
    // Terms page, mostly inline styles) cheap and within request limits.
    'whole_html_limit' => 15000,

    // Rows picked up per translations:process run.
    'batch_rows' => 200,

    // Max characters sent per run. The processor runs once a minute and the
    // Azure free tier is throttled to ~33,300 characters a minute, so a big
    // backlog is spread over several minutes instead of being rejected.
    'max_chars_per_run' => 30000,

    // A row is marked "failed" after this many failed provider calls; failed
    // rows are reset and retried once a day.
    'max_attempts' => 5,

    // Free monthly allowance per driver, used when
    // services.translator.monthly_char_budget isn't set (95% of the limit).
    'default_budgets' => [
        'azure' => 1900000,
        'google' => 475000,
        'null' => 0,
    ],

    // Controller actions (Str::is patterns on Class@method) where database
    // text is shown untranslated because it is being edited there, so a
    // machine translation in a form field is never saved back as the English
    // source. Admin and non-GET requests are always untranslated. For other
    // routes, the db-translation.off middleware does the same.
    'untranslated_actions' => [
        'Botble\\RealEstate\\Http\\Controllers\\PropertyWizardController@*',
        'Botble\\RealEstate\\Http\\Controllers\\PublicAccountController@getSettings',
        'Botble\\RealEstate\\Http\\Controllers\\GeneralPropertyController@getSettings',
    ],

    // Theme options (theme_option('<key>')) holding visitor-facing text.
    // Str::is() patterns.
    'theme_option_keys' => [
        'home_banner_description',
        'home_description_for_*',
        'home_project_description',
        'properties_description',
        'site_title',
        'seo_title',
        'seo_description',
        'copyright',
        'about-us',
        'cookie_consent_message',
        'cookie_consent_button_text',
        'cookie_consent_learn_more_text',
    ],

    // Models whose text is translated. Each uses the TranslatesDbContent
    // trait and lists its fields in $dbTranslatable. Used by
    // translations:backfill and translations:prune.
    'models' => [
        Botble\RealEstate\Models\Property::class,
        Botble\RealEstate\Models\Project::class,
        Botble\RealEstate\Models\Category::class,
        Botble\RealEstate\Models\Feature::class,
        Botble\RealEstate\Models\Facility::class,
        Botble\RealEstate\Models\Investor::class,
        Botble\RealEstate\Models\Package::class,
        Botble\RealEstate\Models\SpokenLanguage::class,
        Botble\RealEstate\Models\Account::class,
        Botble\RealEstate\Models\Document::class,
        Botble\RealEstate\Models\City::class,
        Botble\Location\Models\Country::class,
        Botble\Location\Models\State::class,
        Botble\Location\Models\City::class,
        Botble\Location\Models\CityArea::class,
        Botble\Blog\Models\Post::class,
        Botble\Blog\Models\Category::class,
        Botble\Blog\Models\Tag::class,
        Botble\Page\Models\Page::class,
        Botble\Career\Models\Career::class,
        App\Models\Rating::class,
        App\Models\area::class,
    ],
];
