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
