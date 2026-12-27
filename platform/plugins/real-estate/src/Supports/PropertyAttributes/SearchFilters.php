<?php

namespace Botble\RealEstate\Supports\PropertyAttributes;

/**
 * /properties advanced search filters ("Advanced Search Filters" spec):
 * common filters for every search plus each subcategory's own filters,
 * keyed by re_categories.code.
 *
 * Single source for both the Filters modal (what to render) and
 * PropertyRepository::getPropertiesByMap() (which `f[...]` inputs are
 * allowed and how to query them) - anything not listed here is ignored.
 *
 * Entry: key => [control, label?]
 *  - key      an AttributeRegistry key (stored in re_properties.details), or
 *             one of the real columns in COLUMNS below.
 *  - control  range  -> f[key_min] / f[key_max]
 *             min    -> f[key_min] ("at least")
 *             select -> f[key]  (options from AttributeRegistry)
 *             bool   -> f[key]=1 (only listings with the feature)
 *             text   -> f[key]  ("contains")
 *             rooms  -> f[key]  1-4 exactly, 5 = "5+" (Bedrooms / Bathrooms)
 *  - label    optional per-type label (defaults to the registry label).
 *
 * A `|` key ("glass_front|display_window") is one checkbox matching
 * listings that have either feature.
 */
class SearchFilters
{
    /** Filters that query a real re_properties column instead of `details`. */
    public const COLUMNS = [
        'square' => ['column' => 're_properties.square', 'type' => 'area', 'label' => 'Area'],
        'number_floor' => ['column' => 're_properties.number_floor', 'type' => 'int', 'label' => 'Floors'],
        'built_in' => ['column' => 're_properties.built_in', 'type' => 'year', 'label' => 'Construction Year'],
        // SCRUM-128 - moved here from the search bar, for the types that record them.
        'number_bedroom' => ['column' => 're_properties.number_bedroom', 'type' => 'int', 'label' => 'Bedrooms'],
        'number_bathroom' => ['column' => 're_properties.number_bathroom', 'type' => 'int', 'label' => 'Bathrooms'],
    ];

    /** Shown for every search, whatever the category. */
    public const COMMON = [
        'listed_since' => ['listed_since', 'Listed Since'],
        'construction_status' => ['select', 'Property Status'],
        'keywords' => ['keywords', 'Keywords'],
    ];

    /** "Listed Since" choices: value => days. */
    public const LISTED_SINCE = [
        '1' => 'Last 24 hours',
        '7' => 'Last 7 days',
        '30' => 'Last 30 days',
        '90' => 'Last 90 days',
    ];

    /**
     * Common filters that make sense for the given category codes: a
     * details-backed one (Property Status, Ownership) only shows when at
     * least one of those types records it - e.g. Plots have no Property Status.
     * No codes (no category picked) = all of them.
     */
    public static function commonFor(array $codes = []): array
    {
        if (! $codes) {
            return self::COMMON;
        }

        return array_filter(self::COMMON, function ($spec, $key) use ($codes) {
            if (! AttributeRegistry::get($key)) {
                return true; // listed_since, keywords - not details fields
            }

            foreach ($codes as $code) {
                if (isset(PropertySchema::inputFields($code)[$key])) {
                    return true;
                }
            }

            return false;
        }, ARRAY_FILTER_USE_BOTH);
    }

    public static function forCode(?string $code): array
    {
        return $code ? (self::byCode()[$code] ?? []) : [];
    }

    public static function byCode(): array
    {
        // SCRUM-119 - every Plot type shares one form, so one filter set.
        $plot = [
            'square' => ['range', 'Plot Area'],
            'loc_project' => ['text', 'Project Name / Location'],
            'loc_sector' => ['text', 'Sector / Block / Phase'],
            'street_width' => ['min'],
            'plot_direction' => ['select'],
            'development_status' => ['select'],
            'possession_status' => ['select'],
        ];

        // SCRUM-123 - the Commercial Property forms: every Unit / Office /
        // Apartment is in a building, so they share its location filters.
        // SCRUM-128 - Bedrooms / Bathrooms, for the forms that collect them.
        $rooms = [
            'number_bedroom' => ['rooms'],
            'number_bathroom' => ['rooms'],
        ];

        $inBuilding = [
            'square' => ['range', 'Covered Area'],
            'loc_project' => ['text', 'Project Name / Location'],
            'loc_sector' => ['text', 'Sector / Block / Phase'],
            'unit_floor_level' => ['text', 'Floor Level'],
            'unit_position' => ['select'],
        ];

        return array_fill_keys(TypeSchemas::GROUPS['PLOTS'], $plot) + [
            'COMMERCIAL_BUILDING' => [
                'square' => ['range', 'Plot Area'],
                'covered_area' => ['range', 'Covered Area'],
                'loc_project' => ['text', 'Project Name / Location'],
                'loc_sector' => ['text', 'Sector / Block / Phase'],
                'front_street_width' => ['min'],
                'lifts' => ['min'],
                'parking_floors' => ['min'],
            ],
            'COMMERCIAL_UNIT' => $inBuilding + [
                'separate_entrance' => ['bool'],
                'shutter_front' => ['select'],
            ],
            'OFFICE' => $inBuilding + [
                'total_rooms' => ['min'],
                'washrooms' => ['min'],
                'furnishing_status' => ['select'],
                'separate_entrance' => ['bool'],
            ],
            'APARTMENT' => $rooms + $inBuilding + [
                'furnishing_status' => ['select'],
                'corner_apartment' => ['bool'],
                'balconies' => ['min'],
            ],
            // SCRUM-124 - the Apartment forms.
            'APARTMENT_BUILDING' => [
                'square' => ['range', 'Plot Area'],
                'covered_area' => ['range', 'Covered Area'],
                'loc_project' => ['text', 'Project Name / Location'],
                'loc_sector' => ['text', 'Sector / Block / Phase'],
                'number_of_apartments' => ['min'],
                'passenger_lifts' => ['min'],
            ],
            'APARTMENT_BUILDING_UNIT' => $rooms + $inBuilding + [
                'furnishing_status' => ['select'],
            ],
            // SCRUM-122 - the Residential House form's fields.
            'HOUSE' => $rooms + [
                'square' => ['range', 'Plot Area'],
                'covered_area' => ['range', 'House Covered Area'],
                'loc_project' => ['text', 'Project Name / Location'],
                'loc_sector' => ['text', 'Sector / Block / Phase'],
                'kitchens' => ['min', 'Kitchen'],
                'garage_parkings' => ['min', 'Garage Parkings'],
                'lift' => ['bool', 'Lift'],
                'street_parking' => ['bool'],
            ],
        ];
    }

    /**
     * Storage type of a filter key ('area', 'int', 'money', 'bool', ...),
     * from COLUMNS or the AttributeRegistry. For "a|b" keys, the first part.
     */
    public static function typeOf(string $key): ?string
    {
        $first = explode('|', $key)[0];

        if (isset(self::COLUMNS[$first])) {
            return self::COLUMNS[$first]['type'];
        }

        return AttributeRegistry::get($first)['type'] ?? null;
    }

    /** Display label: the per-type override, else the registry/column label. */
    public static function labelOf(string $key, array $spec): string
    {
        if (! empty($spec[1])) {
            return $spec[1];
        }

        $first = explode('|', $key)[0];

        return self::COLUMNS[$first]['label'] ?? (AttributeRegistry::get($first)['label'] ?? $key);
    }

    /** Select options (value => label) for a filter key. */
    public static function optionsOf(string $key): array
    {
        $definition = AttributeRegistry::get(explode('|', $key)[0]) ?? [];

        return AttributeRegistry::OPTIONS[$definition['options'] ?? ''] ?? [];
    }
}
