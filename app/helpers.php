<?php

if (!function_exists('current_site_direction')) {
    /**
     * Text direction ("ltr"/"rtl") for the active front-end locale. Only
     * "en"/"ur" are supported today, so this is a plain two-way check
     * rather than a lookup against Botble's locale table (which keys
     * locales like "en_US", not the plain "en"/"ur" app()->getLocale()
     * actually returns).
     */
    function current_site_direction(): string
    {
        return app()->getLocale() === 'ur' ? 'rtl' : 'ltr';
    }
}

if (!function_exists('db_trans')) {
    /**
     * Machine translation of a database text for the current locale (see
     * App\Support\DbTranslation\DbTranslator). For text that doesn't come
     * through a model using TranslatesDbContent: pluck() results, raw
     * DB::table() rows, theme options. Returns the text unchanged for
     * English, in admin, or while the translation is still queued.
     */
    function db_trans(mixed $text): mixed
    {
        return app(\App\Support\DbTranslation\DbTranslator::class)->translate($text);
    }
}

if (!function_exists('db_trans_list')) {
    /**
     * db_trans() over every value of an array/collection (keys kept), e.g.
     * Category::pluck('name', 'id').
     */
    function db_trans_list(mixed $items): mixed
    {
        return app(\App\Support\DbTranslation\DbTranslator::class)->translateList($items);
    }
}

if (!function_exists('db_untranslated')) {
    /**
     * Run a callback with database translation switched off. Use it for the
     * closure of any Cache::remember() that stores plain strings, so the
     * cache always holds English (shared by every locale), and translate the
     * cached result afterwards with db_trans()/db_trans_list().
     */
    function db_untranslated(callable $callback): mixed
    {
        return app(\App\Support\DbTranslation\DbTranslator::class)->untranslated($callback);
    }
}
