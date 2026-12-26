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
    ];

    /** Shown for every search, whatever the category. */
    public const COMMON = [
        'listed_since' => ['listed_since', 'Listed Since'],
        'construction_status' => ['select', 'Property Status'],
        'ownership_status' => ['select', 'Ownership / Title'],
        'keywords' => ['keywords', 'Keywords'],
        'open_house' => ['open_house', 'Open Houses Only'],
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
     * least one of those types records it - e.g. ownership is a plot field.
     * No codes (no category picked) = all of them.
     */
    public static function commonFor(array $codes = []): array
    {
        if (! $codes) {
            return self::COMMON;
        }

        return array_filter(self::COMMON, function ($spec, $key) use ($codes) {
            if (! AttributeRegistry::get($key)) {
                return true; // listed_since, keywords, open_house - not details fields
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
            'APARTMENT' => $inBuilding + [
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
            'APARTMENT_BUILDING_UNIT' => $inBuilding + [
                'furnishing_status' => ['select'],
            ],
            'FACTORY' => [
                'factory_type' => ['select'],
                'square' => ['range', 'Total Factory Area'],
                'covered_area' => ['range'],
                'land_area' => ['range'],
                'power_load' => ['range'],
                'machinery_available' => ['bool', 'Machinery Available'],
                'loading_docks' => ['bool'],
                'truck_access' => ['bool'],
                'built_in' => ['range'],
            ],
            'INDUSTRIAL' => [
                'industrial_property_type' => ['select'],
                'square' => ['range', 'Total Area'],
                'covered_area' => ['range'],
                'industrial_zone|industrial_estate' => ['text', 'Industrial Zone / Estate'],
                'power_load' => ['range'],
                'three_phase_electricity' => ['bool'],
                'gas' => ['bool', 'Gas Availability'],
                'machinery_available' => ['bool', 'Machinery Availability'],
                'truck_access' => ['bool'],
                'noc_status' => ['select', 'NOC / Approval Status'],
            ],
            'SHOP' => [
                'shop_type' => ['select'],
                'square' => ['range', 'Shop Area'],
                'front_width' => ['range'],
                'floor_number' => ['range'],
                'building_name' => ['text', 'Building / Mall Name'],
                'glass_front|display_window' => ['bool', 'Glass Front / Display Window'],
                'main_road_facing' => ['bool'],
                'mall_facing' => ['bool'],
                'parking_spaces' => ['min'],
            ],
            'FLAT' => [
                'flat_type' => ['select'],
                'square' => ['range', 'Total Covered Area'],
                'floor_number' => ['range'],
                'total_building_floors' => ['range'],
                'furnishing' => ['select', 'Furnishing Status'],
                'balcony|terrace' => ['bool', 'Balcony / Terrace'],
                'parking_spaces' => ['min'],
                'lift' => ['bool', 'Lift / Elevator'],
                'built_in' => ['range'],
            ],
            // SCRUM-122 - the Residential House form's fields.
            'HOUSE' => [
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
