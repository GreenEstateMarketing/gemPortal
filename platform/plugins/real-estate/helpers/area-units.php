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

if (!function_exists('area_unit_choices')) {
    /**
     * Unit code => label, in the order the unit pickers list them.
     *
     * @return array<string, string>
     */
    function area_unit_choices(): array
    {
        return [
            'm²' => 'Square Meter',
            'ft²' => 'Square Feet',
            'yards' => 'Yards',
            'marla' => 'Marla',
            'kanal' => 'Kanal',
        ];
    }
}

if (!function_exists('default_area_unit')) {
    /**
     * The site-wide default unit set by the admin.
     */
    function default_area_unit(): string
    {
        return (string) setting('real_estate_square_unit', 'm²') ?: 'm²';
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
