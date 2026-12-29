<?php

/*
 * The area unit is a per-visitor display preference, like the currency:
 * the "Change Area Unit" modal stores it in the visitor's own
 * `app_area_unit` cookie (GeneralPropertyController::area_unit_update()).
 * The admin's `real_estate_square_unit` setting is only the default for
 * visitors who haven't picked one - it is never changed from the front end.
 * Stored `square` values are always sq ft; this only affects display.
 */

if (!defined('AREA_UNIT_COOKIE')) {
    define('AREA_UNIT_COOKIE', 'app_area_unit');
}

if (!function_exists('area_unit_labels')) {
    /**
     * The site's area units - ascii code => label - in the one order every
     * unit list shows them: Sq.ft, Sq.yards, Sq.meters, Marla (Kanal was
     * dropped). Stored areas are always sq ft.
     *
     * @return array<string, string>
     */
    function area_unit_labels(): array
    {
        return [
            'ft2' => 'Sq.ft',
            'yards' => 'Sq.yards',
            'm2' => 'Sq.meters',
            'marla' => 'Marla',
        ];
    }
}

if (!function_exists('area_unit_choices')) {
    /**
     * Display unit code (as stored in the cookie / setting) => label, in the
     * order of area_unit_labels().
     *
     * @return array<string, string>
     */
    function area_unit_choices(): array
    {
        return [
            'ft²' => 'Sq.ft',
            'yards' => 'Sq.yards',
            'm²' => 'Sq.meters',
            'marla' => 'Marla',
        ];
    }
}

if (!function_exists('default_area_unit')) {
    /**
     * The site-wide default unit set by the admin.
     */
    function default_area_unit(): string
    {
        $unit = (string) setting('real_estate_square_unit', 'm²') ?: 'm²';

        // A setting still on a retired unit (Kanal) falls back to Marla.
        return array_key_exists($unit, area_unit_choices()) ? $unit : 'marla';
    }
}

if (!function_exists('area_unit')) {
    /**
     * The unit the current visitor sees areas in: their cookie if it holds a
     * known unit, otherwise the admin default.
     */
    function area_unit(): string
    {
        if (!app()->runningInConsole() || app()->runningUnitTests()) {
            $unit = request()->cookie(AREA_UNIT_COOKIE);

            if (is_string($unit) && array_key_exists($unit, area_unit_choices())) {
                return $unit;
            }
        }

        return default_area_unit();
    }
}

if (!function_exists('area_unit_ascii')) {
    /**
     * SCRUM-129 - the visitor's unit as its URL-safe code (ft2, yards, m2,
     * marla - the keys of area_unit_labels()), for the top-bar switch links
     * and the /properties area filters. area_unit_choices() is in the same
     * order, so the two lists map one-to-one.
     */
    function area_unit_ascii(?string $unit = null): string
    {
        $map = array_combine(array_keys(area_unit_choices()), array_keys(area_unit_labels()));

        return $map[$unit ?? area_unit()] ?? 'ft2';
    }
}

if (!function_exists('area_unit_factors')) {
    /**
     * Sq ft per display unit - the same settings getDefaultAreaByUnit()
     * divides by, so the top-bar switch (js/site-header.js) converts areas
     * in the browser to exactly what a page load would print.
     *
     * @return array<string, float>
     */
    function area_unit_factors(): array
    {
        return [
            'ft²' => 1.0,
            'yards' => (float) setting('real_estate_yards_to_sq_ft', 9) ?: 9.0,
            'm²' => (float) setting('real_estate_sqaure_feet_unit_to_square_meter', 10.764) ?: 10.764,
            'marla' => (float) setting('real_estate_sqaure_feet_unit_to_marla', 225) ?: 225.0,
        ];
    }
}

if (!function_exists('area_unit_word')) {
    /**
     * The word printed after an area number ("1800 ft²", "200 sq. yards",
     * "5 marla") for a display unit code (a key of area_unit_choices()).
     * The codes double as words for every unit except square yards, whose
     * code is a bare "yards". Translated for the page language unless
     * $translate is false (the contract stays English).
     */
    function area_unit_word(string $unit, bool $translate = true): string
    {
        $word = [
            'ft²' => 'ft²',
            'yards' => 'sq. yards',
            'm²' => 'm²',
            'marla' => 'marla',
        ][$unit] ?? $unit;

        return $translate ? __($word) : $word;
    }
}

if (!function_exists('area_html')) {
    /**
     * An area (stored sq ft) in the visitor's unit, tagged with its sq ft
     * value so the top-bar unit switch can rewrite it in place without a
     * reload. Returns an HtmlString, so `{{ area_html(...) }}` prints the
     * tag; the text is escaped here.
     */
    function area_html($sqFt, ?string $text = null): \Illuminate\Support\HtmlString
    {
        $sqFt = (float) $sqFt;

        if ($text === null) {
            $unit = area_unit();
            $text = (function_exists('getDefaultAreaByUnit') ? getDefaultAreaByUnit($sqFt, $unit) : $sqFt) . ' ' . area_unit_word($unit);
        }

        return new \Illuminate\Support\HtmlString(
            '<span class="gp-area" data-area-sqft="' . e((string) $sqFt) . '">' . e($text) . '</span>'
        );
    }
}
