<?php

namespace Botble\RealEstate\Supports\PropertyAttributes;

/**
 * SCRUM-116 - which detail sections/attributes each property type collects,
 * keyed by re_categories.code. Mirrors the ticket's "Property Details Master
 * List" section by section.
 *
 * A field entry is either an AttributeRegistry key, or `key => 'Label'` to
 * relabel a shared attribute for this type only (e.g. square => 'Shop Area').
 *
 * "Title / Listing Type / Price / Description" from every "Property
 * Information" block are collected in wizard Step 1 and shown in the detail
 * page header, so they are deliberately not repeated here. "Availability"
 * (Available / Sold / Rented) is the existing re_properties.status.
 */
class TypeSchemas
{
    /** Category codes, grouped under their parent category code. */
    public const GROUPS = [
        'COMMERCIAL' => ['COMMERCIAL_BUILDING', 'FACTORY', 'INDUSTRIAL', 'OFFICE', 'SHOP'],
        'HOME' => ['FLAT', 'HOUSE'],
        'PLOTS' => [
            'RESIDENTIAL_PLOT', 'COMMERCIAL_PLOT', 'APARTMENT_PLOT',
            'INDUSTRIAL_PLOT', 'AGRICULTURAL_PLOT', 'MIXED_USE_PLOT',
        ],
    ];

    /**
     * SCRUM-119 - top-level categories the wizard offers for new listings.
     * A listing already in another group still sees its own group.
     */
    public const WIZARD_GROUPS = ['PLOTS'];

    /** Plot types that also collect CAA / FAR / Ground Coverage. */
    public const COMMERCIAL_PLOT_CODES = ['COMMERCIAL_PLOT', 'APARTMENT_PLOT'];

    /**
     * Free-text location every type collects first (SCRUM-119 - replaces the
     * country/state/city/area dropdowns). Rendered above the type's own
     * sections and drives the map.
     */
    public const LOCATION = [
        'location' => [
            'label' => 'Location',
            'slot' => 'location',
            'fields' => [
                'loc_country', 'loc_province', 'loc_district', 'loc_city',
                'loc_project', 'loc_sector', 'loc_sub_sector', 'loc_street',
            ],
        ],
    ];

    /** Sections every type gets, after its own (merged by slug if a type also defines one). */
    public const COMMON = [
        'location_details' => [
            'label' => 'Location Details',
            'fields' => ['postal_code'],
        ],
        'highlights_media' => [
            'label' => 'Highlights & Media',
            'fields' => ['highlights', 'video_url', 'virtual_tour_url'],
        ],
        'availability_viewing' => [
            'label' => 'Availability & Viewing',
            'fields' => ['available_from', 'viewing_options', 'viewing_schedule'],
        ],
    ];

    public static function isPlot(?string $code): bool
    {
        return $code !== null && in_array($code, self::GROUPS['PLOTS'], true);
    }

    /** Whether the COMMON sections (highlights, availability...) apply - not to the Plot forms. */
    public static function usesCommon(?string $code): bool
    {
        return ! self::isPlot($code);
    }

    /** Whether the Nearby Facilities repeater applies - not to the Plot forms. */
    public static function usesFacilities(?string $code): bool
    {
        return ! self::isPlot($code);
    }

    public static function codes(): array
    {
        return array_merge(...array_values(self::GROUPS));
    }

    public static function for(?string $code): array
    {
        return $code ? (self::all()[$code] ?? []) : [];
    }

    public static function all(): array
    {
        $plots = [];
        foreach (self::GROUPS['PLOTS'] as $code) {
            $plots[$code] = self::plotSchema(in_array($code, self::COMMERCIAL_PLOT_CODES, true));
        }

        return $plots + [
            'COMMERCIAL_BUILDING' => [
                'property_information' => ['label' => 'Property Information', 'fields' => [
                    'building_name', 'building_type', 'construction_status',
                ]],
                'building_details' => ['label' => 'Building Details', 'fields' => [
                    'square' => 'Total Building Area', 'total_land_area', 'number_floor' => 'Total Floors',
                    'total_units', 'available_units', 'built_in', 'condition' => 'Building Condition',
                    'structure_type', 'ceiling_height', 'floor_number',
                ]],
                'building_features' => ['label' => 'Building Features', 'fields' => [
                    'lift', 'reception_area', 'lobby', 'fire_safety', 'cctv', 'security_guards',
                    'generator', 'solar_system', 'air_conditioning', 'heating_system',
                    'internet' => 'Internet Availability',
                ]],
                'facilities' => ['label' => 'Facilities', 'fields' => [
                    'parking_spaces' => 'Total Parking Spaces', 'number_bathroom' => 'Washrooms',
                    'water_supply', 'electricity', 'gas', 'sewerage', 'maintenance_facilities', 'loading_area',
                ]],
                'financial_details' => ['label' => 'Financial Details', 'fields' => [
                    'annual_property_tax', 'maintenance_charges', 'rental_income', 'security_deposit',
                ]],
                'location_details' => ['label' => 'Location Details', 'fields' => ['road_width']],
            ],

            'FACTORY' => [
                'property_information' => ['label' => 'Property Information', 'fields' => [
                    'factory_name', 'factory_type', 'construction_status',
                ]],
                'factory_details' => ['label' => 'Factory Details', 'fields' => [
                    'square' => 'Total Factory Area', 'covered_area', 'land_area', 'production_area',
                    'office_area', 'number_floor' => 'Number of Floors', 'built_in',
                    'condition' => 'Factory Condition', 'ceiling_height',
                ]],
                'industrial_features' => ['label' => 'Industrial Features', 'fields' => [
                    'production_capacity', 'machinery_available', 'number_of_machines', 'power_load',
                    'three_phase_electricity', 'gas' => 'Gas Connection', 'water_supply',
                    'ventilation_system', 'exhaust_system', 'crane_hoist', 'loading_docks', 'truck_access', 'storage_area',
                ]],
                'building_features' => ['label' => 'Building Features', 'fields' => [
                    'office_rooms', 'staff_rooms', 'number_bathroom' => 'Washrooms', 'fire_safety', 'cctv',
                    'security_system' => 'Security', 'generator', 'parking_spaces',
                ]],
                'environmental_details' => ['label' => 'Environmental Details', 'fields' => [
                    'waste_management', 'drainage_system', 'wastewater_treatment', 'industrial_safety_system',
                ]],
            ],

            'INDUSTRIAL' => [
                'property_information' => ['label' => 'Property Information', 'fields' => [
                    'property_name', 'industrial_property_type', 'industry_type', 'construction_status',
                ]],
                'property_details' => ['label' => 'Property Details', 'fields' => [
                    'square' => 'Total Area', 'covered_area', 'land_area', 'number_floor' => 'Total Floors',
                    'built_in', 'condition' => 'Building Condition', 'industrial_zone', 'industrial_estate',
                    'ceiling_height', 'floor_load_capacity',
                ]],
                'industrial_features' => ['label' => 'Industrial Features', 'fields' => [
                    'power_load' => 'Electricity Load', 'three_phase_electricity', 'gas' => 'Gas Availability',
                    'water_supply' => 'Water Availability', 'production_area', 'storage_area', 'loading_area',
                    'truck_access', 'crane_hoist', 'machinery_available' => 'Machinery Availability',
                    'ventilation_system',
                ]],
                'building_facilities' => ['label' => 'Building Facilities', 'fields' => [
                    'office_area', 'number_bathroom' => 'Washrooms', 'parking_spaces', 'generator',
                    'fire_safety', 'security_system', 'cctv',
                ]],
                'legal_details' => ['label' => 'Legal Details', 'fields' => [
                    'industrial_zoning', 'approved_industrial_use', 'noc_status', 'environmental_approval',
                ]],
            ],

            'OFFICE' => [
                'property_information' => ['label' => 'Property Information', 'fields' => [
                    'office_type', 'construction_status',
                ]],
                'office_details' => ['label' => 'Office Details', 'fields' => [
                    'square' => 'Total Office Area', 'floor_number', 'building_name', 'total_building_floors',
                    'cabins' => 'Number of Cabins', 'rooms' => 'Number of Rooms', 'meeting_rooms',
                    'conference_rooms', 'workstations', 'reception_area', 'waiting_area',
                ]],
                'office_features' => ['label' => 'Office Features', 'fields' => [
                    'furnishing', 'air_conditioning', 'heating_system', 'internet' => 'Internet Availability',
                    'server_room', 'kitchen_pantry', 'attached_washrooms', 'lighting_system',
                ]],
                'building_facilities' => ['label' => 'Building Facilities', 'fields' => [
                    'lift', 'generator', 'cctv', 'security_guards', 'fire_safety', 'parking_spaces',
                    'maintenance_charges',
                ]],
            ],

            'SHOP' => [
                'property_information' => ['label' => 'Property Information', 'fields' => [
                    'shop_type', 'construction_status',
                ]],
                'shop_details' => ['label' => 'Shop Details', 'fields' => [
                    'square' => 'Shop Area', 'front_width', 'shop_depth', 'floor_number', 'building_name',
                    'shop_number', 'ceiling_height', 'mezzanine_area', 'storage_area',
                ]],
                'shop_features' => ['label' => 'Shop Features', 'fields' => [
                    'glass_front', 'shutter', 'display_window', 'signboard',
                    'attached_washrooms' => 'Attached Washroom', 'power_load' => 'Electricity Load',
                    'water_supply', 'air_conditioning', 'lighting_system' => 'Lighting',
                ]],
                'facilities' => ['label' => 'Facilities', 'fields' => [
                    'parking_spaces', 'security_guards' => 'Security', 'cctv', 'fire_safety', 'generator',
                    'main_road_facing', 'mall_facing',
                ]],
            ],

            'FLAT' => [
                'property_information' => ['label' => 'Property Information', 'fields' => [
                    'flat_type', 'construction_status',
                ]],
                'flat_details' => ['label' => 'Flat Details', 'fields' => [
                    'number_bedroom', 'number_bathroom', 'kitchens', 'living_rooms', 'dining_rooms',
                    'drawing_rooms', 'store_rooms', 'square' => 'Total Covered Area', 'number_floor',
                    'floor_number', 'total_building_floors', 'flat_number', 'building_name', 'built_in',
                    'condition' => 'Flat Condition',
                ]],
                'interior_features' => ['label' => 'Interior Features', 'fields' => [
                    'furnishing', 'built_in_wardrobes', 'air_conditioning', 'heating_system', 'flooring_type',
                    'ceiling_type', 'windows_type', 'balcony', 'terrace', 'laundry_area',
                ]],
                'building_features' => ['label' => 'Building Features', 'fields' => [
                    'lift', 'generator', 'solar_system', 'cctv', 'security_guards', 'fire_safety',
                    'reception_area' => 'Reception', 'lobby',
                ]],
                'facilities' => ['label' => 'Facilities', 'fields' => [
                    'parking_spaces', 'water_supply', 'electricity', 'gas', 'sewerage', 'internet', 'gym',
                    'swimming_pool', 'community_hall', 'play_area', 'maintenance_charges',
                ]],
            ],

            'HOUSE' => [
                'property_information' => ['label' => 'Property Information', 'fields' => [
                    'house_type', 'construction_status',
                ]],
                'house_details' => ['label' => 'House Details', 'fields' => [
                    'number_bedroom', 'number_bathroom', 'kitchens', 'tv_lounges', 'drawing_rooms',
                    'dining_rooms', 'living_rooms', 'store_rooms', 'servant_quarters',
                    'square' => 'Total Covered Area', 'plot_area', 'number_floor' => 'Number of Floors',
                    'basement', 'built_in', 'renovation_year', 'condition' => 'House Condition',
                ]],
                'interior_features' => ['label' => 'Interior Features', 'fields' => [
                    'furnishing', 'built_in_wardrobes', 'flooring_type', 'ceiling_type', 'air_conditioning',
                    'heating_system', 'windows_type', 'kitchen_type', 'laundry_area',
                ]],
                'exterior_features' => ['label' => 'Exterior Features', 'fields' => [
                    'front_lawn', 'back_lawn', 'garden', 'garage', 'car_porch', 'terrace', 'roof_access',
                    'boundary_wall', 'main_gate', 'facing_direction',
                ]],
                'utilities' => ['label' => 'Utilities', 'fields' => [
                    'electricity', 'gas', 'water_supply', 'sewerage', 'internet', 'solar_system', 'generator',
                ]],
                'security_facilities' => ['label' => 'Security & Facilities', 'fields' => [
                    'cctv', 'security_system', 'security_guards', 'fire_safety', 'parking_spaces',
                    'servant_entrance',
                ]],
            ],

        ];
    }

    /**
     * SCRUM-119 - one form for every Plot type, from the mockups: Residential,
     * Industrial, Agricultural and Mixed-Use share it; Commercial and
     * Apartment add CAA, FAR and Ground Coverage.
     *
     * Section keys beyond label/fields:
     *  - slot         'specs' renders right after the location inputs (before
     *                 price and the map); column fields (square) are inputs there.
     *  - step         'documents' = collected on the Documents & Media step.
     *  - subheadings  field key => sub-header shown before that field.
     */
    protected static function plotSchema(bool $commercial): array
    {
        $bylaws = ['setback_front', 'setback_back', 'setback_side_1', 'setback_side_2', 'building_height'];
        $bylaws = array_merge($bylaws, $commercial
            ? ['caa_required', 'far', 'floors_allowed', 'ground_coverage']
            : ['floors_allowed']);

        return [
            'specifications' => ['label' => 'Property Specifications', 'slot' => 'specs', 'fields' => [
                'street_width', 'plot_number' => 'Plot No', 'square' => 'Plot Area',
                'plot_dimensions', 'plot_direction',
            ]],
            'additional_details' => ['label' => 'Additional Details', 'fields' => [
                'plot_position', 'development_status', 'possession_status', 'plot_utilities',
            ]],
            'building_bylaws' => [
                'label' => 'Building By-laws',
                'subheadings' => ['setback_front' => 'Set-backs'],
                'fields' => $bylaws,
            ],
            'plot_approval' => ['label' => 'Plot Approval Status', 'step' => 'documents', 'fields' => [
                'plot_approval', 'govt_department',
            ]],
        ];
    }
}
