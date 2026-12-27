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
        // SCRUM-123 - the first four have wizard forms; Factory / Industrial /
        // Shop are legacy types with no category any more.
        'COMMERCIAL' => ['COMMERCIAL_BUILDING', 'COMMERCIAL_UNIT', 'OFFICE', 'APARTMENT', 'FACTORY', 'INDUSTRIAL', 'SHOP'],
        'HOME' => ['FLAT', 'HOUSE'],
        'PLOTS' => [
            'RESIDENTIAL_PLOT', 'COMMERCIAL_PLOT', 'APARTMENT_PLOT',
            'INDUSTRIAL_PLOT', 'AGRICULTURAL_PLOT',
        ],
        // SCRUM-124 (APARTMENT is Commercial's "Apartment Unit").
        'APARTMENTS' => ['APARTMENT_BUILDING', 'APARTMENT_BUILDING_UNIT'],
    ];

    /**
     * SCRUM-119 - top-level categories the wizard offers for new listings.
     * A listing already in another group still sees its own group.
     */
    public const WIZARD_GROUPS = ['PLOTS', 'HOME', 'COMMERCIAL', 'APARTMENTS'];

    /**
     * SCRUM-122 - sub-categories the wizard offers for new listings (Flat has
     * no mockup form yet). A listing already in another one keeps seeing it.
     */
    public const WIZARD_CODES = [
        'RESIDENTIAL_PLOT', 'COMMERCIAL_PLOT', 'APARTMENT_PLOT', 'INDUSTRIAL_PLOT', 'AGRICULTURAL_PLOT',
        'HOUSE',
        'COMMERCIAL_BUILDING', 'COMMERCIAL_UNIT', 'OFFICE', 'APARTMENT',
        'APARTMENT_BUILDING', 'APARTMENT_BUILDING_UNIT',
    ];

    /**
     * Mockup-driven forms (SCRUM-119 plots, SCRUM-122 house): they skip the
     * COMMON sections and the Nearby Facilities repeater.
     */
    public const FORM_CODES = [
        'RESIDENTIAL_PLOT', 'COMMERCIAL_PLOT', 'APARTMENT_PLOT', 'INDUSTRIAL_PLOT', 'AGRICULTURAL_PLOT',
        'HOUSE',
        'COMMERCIAL_BUILDING', 'COMMERCIAL_UNIT', 'OFFICE', 'APARTMENT',
        'APARTMENT_BUILDING', 'APARTMENT_BUILDING_UNIT',
    ];

    /**
     * SCRUM-123 - Commercial types that are part of a building: their form is
     * the whole Commercial Building form (less its Price Details) followed by
     * their own sections.
     */
    public const COMMERCIAL_SUB_CODES = ['COMMERCIAL_UNIT', 'OFFICE', 'APARTMENT'];

    /**
     * The required number that leads each type's listing title
     * (PropertySubmissionService::composeTitle): the plot number for plots
     * and houses, the building's name / plot no for buildings, the unit's
     * own name / no for units inside a building.
     */
    public const TITLE_NUMBER_FIELDS = [
        'RESIDENTIAL_PLOT' => 'plot_number', 'COMMERCIAL_PLOT' => 'plot_number', 'APARTMENT_PLOT' => 'plot_number',
        'INDUSTRIAL_PLOT' => 'plot_number', 'AGRICULTURAL_PLOT' => 'plot_number', 'HOUSE' => 'plot_number',
        'COMMERCIAL_BUILDING' => 'building_plot_no', 'APARTMENT_BUILDING' => 'building_plot_no',
        'COMMERCIAL_UNIT' => 'unit_name', 'OFFICE' => 'unit_name', 'APARTMENT' => 'unit_name',
        'APARTMENT_BUILDING_UNIT' => 'unit_name',
    ];

    public static function titleNumberField(?string $code): ?string
    {
        return $code ? (self::TITLE_NUMBER_FIELDS[$code] ?? null) : null;
    }

    /** SCRUM-122 - types whose Documents & Media step has a Property Video upload. */
    public const VIDEO_CODES = ['HOUSE'];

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

    /** Whether the COMMON sections (highlights, availability...) apply - not to the mockup forms. */
    public static function usesCommon(?string $code): bool
    {
        return ! in_array($code, self::FORM_CODES, true);
    }

    /** Whether the Nearby Facilities repeater applies - not to the mockup forms. */
    public static function usesFacilities(?string $code): bool
    {
        return ! in_array($code, self::FORM_CODES, true);
    }

    public static function usesVideos(?string $code): bool
    {
        return in_array($code, self::VIDEO_CODES, true);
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
        $plots['HOUSE'] = self::houseSchema();
        $plots['COMMERCIAL_BUILDING'] = self::commercialBuildingSchema(false);
        $plots['COMMERCIAL_UNIT'] = self::commercialBuildingSchema(true) + self::unitSchema();
        $plots['OFFICE'] = self::commercialBuildingSchema(true) + self::officeSchema();
        $plots['APARTMENT'] = self::commercialBuildingSchema(true) + self::apartmentSchema();
        $plots['APARTMENT_BUILDING'] = self::apartmentBuildingSchema(false);
        $plots['APARTMENT_BUILDING_UNIT'] = self::apartmentBuildingSchema(true) + self::apartmentUnitSchema();

        return $plots + [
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

        ];
    }

    /**
     * SCRUM-122 - the Residential House form, from the mockup. Array entries
     * override the shared definition for this type (label, options, display,
     * choices, none_option, placeholder; `input` makes a column a real input;
     * `bare` hides the field label where the section title already says it).
     */
    protected static function houseSchema(): array
    {
        $count = fn (string $label, string $placeholder) => ['label' => $label, 'none_option' => true, 'placeholder' => $placeholder];
        $rooms = [1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5+'];

        return [
            'basic' => ['label' => 'Basic Details', 'slot' => 'basic', 'fields' => [
                'construction_status' => ['label' => 'Property Status', 'options' => 'house_construction', 'display' => 'pills'],
            ]],
            'specifications' => ['label' => 'Property Specifications', 'slot' => 'specs', 'fields' => [
                'street_width',
                'plot_number' => ['label' => 'Plot/ House No', 'placeholder' => 'Enter Plot/ House No'],
                'square' => 'Plot Area',
                'plot_dimensions',
            ]],
            'house_details' => [
                'label' => 'House Details',
                'subheadings' => ['front_lawn_area' => 'Lawn Area', 'garage_parkings' => 'Parking'],
                'fields' => [
                    'covered_area' => ['label' => 'House Covered Area', 'placeholder' => 'Enter House Covered Area'],
                    'house_floors',
                    'number_bedroom' => ['input' => true, 'choices' => $rooms],
                    'number_bathroom' => ['input' => true, 'choices' => $rooms],
                    'powder_rooms',
                    'drawing_rooms' => $count('Drawing Room', 'No of Drawing Room'),
                    'dining_rooms' => $count('Dining Room', 'No of Dining Room'),
                    'tv_lounges' => $count('TV Lounge', 'No of TV Lounge'),
                    'laundry_areas',
                    'kitchens' => ['label' => 'Kitchen', 'choices' => [1 => '1', 2 => '2', 3 => '3+']],
                    'store_rooms' => $count('Store Room', 'No of Store Rooms'),
                    'servant_quarters' => $count('Servant Quarter', 'No of Servant Quarters'),
                    'lift' => ['label' => 'Lift', 'display' => 'yes_no'],
                    'front_lawn_area',
                    'back_lawn_area',
                    'garage_parkings',
                    'driveway_parkings',
                    'underground_parkings',
                    'street_parking',
                ],
            ],
            'features_amenities' => ['label' => 'Property Features & Amenities', 'fields' => [
                'house_features' => ['bare' => true],
            ]],
            'utilities_facilities' => ['label' => 'Utilities & Facilities', 'fields' => [
                'house_utilities' => ['bare' => true],
            ]],
            'interior_features' => ['label' => 'Interior Features', 'fields' => [
                'appliances', 'house_flooring',
            ]],
            'building_structures' => ['label' => 'Building Structures', 'fields' => [
                'foundation_type', 'construction_type', 'house_style',
            ]],
            'heating_cooling' => ['label' => 'Heating & Cooling', 'fields' => [
                'cooling', 'fireplace', 'heating_type',
            ]],
            'neighbourhood_features' => ['label' => 'Neighbourhood Features', 'fields' => [
                'community_features',
            ]],
            'price_details' => ['label' => 'Price Details', 'fields' => [
                'price' => ['currency_label' => 'Select Unit'],
                'maintenance_charges' => ['label' => 'Maintenance Charges', 'placeholder' => 'Enter Maintenance Charges'],
                'annual_property_tax' => ['label' => 'Taxes', 'placeholder' => 'Enter Taxes'],
                'transfer_charges',
            ]],
        ];
    }

    /**
     * SCRUM-123 - the Commercial Building form, from the mockup. A Unit /
     * Office / Apartment ($sub) shows it too, under a "Commercial Building
     * Information" heading (section key `group`), without its Price Details
     * (the ad's price is the unit's) and with Plot Area as a detail - the
     * headline area (`square`) is then the unit's own Covered Area.
     */
    protected static function commercialBuildingSchema(bool $sub): array
    {
        $sections = [
            'basic' => ['label' => 'Basic Details', 'slot' => 'basic', 'fields' => [
                'construction_status' => ['label' => 'Property Status', 'options' => 'commercial_construction', 'display' => 'pills'],
            ]],
            // array_merge, not +: the lists mix plain keys and key => override.
            'specifications' => ['label' => 'Property Specifications', 'slot' => 'specs', 'fields' => array_merge([
                'front_street_width',
                'back_street_width',
                'building_plot_no',
                'building_height' => ['label' => 'Building Height', 'placeholder' => 'Enter Building Height'],
                'covered_area' => ['label' => 'Covered Area', 'placeholder' => 'Enter Covered Area'],
            ], $sub
                ? ['plot_area' => ['label' => 'Plot Area', 'placeholder' => 'Enter Plot Area']]
                : ['square' => 'Plot Area'], [
                'plot_dimensions' => ['label' => 'Plot Dimensions (Feet)', 'addon' => null],
            ])],
            'floors_parking_access' => ['label' => 'Floors, Parking and Access', 'fields' => [
                'total_floors', 'commercial_floors', 'office_floors', 'apartment_floors', 'parking_floors',
                'surface_parking', 'visitor_parking', 'lifts', 'elevators', 'staircases', 'emergency_staircases',
            ]],
            'building_features' => ['label' => 'Features', 'fields' => [
                'building_amenities', 'building_utilities', 'building_flooring', 'foundation_type',
                'construction_type', 'building_style', 'cooling', 'building_heating', 'community_features',
            ]],
        ];

        if ($sub) {
            foreach ($sections as $slug => $section) {
                $sections[$slug]['group'] = 'Commercial Building Information';
            }

            return $sections;
        }

        return $sections + [
            'price_details' => ['label' => 'Price Details', 'fields' => array_merge(['price' => ['currency_label' => 'Currency']], self::commercialCharges(false))],
            'building_bylaws' => self::buildingBylaws(),
        ];
    }

    /** SCRUM-123 - a Commercial Unit's own sections. */
    protected static function unitSchema(): array
    {
        return [
            'unit_details' => ['label' => 'Unit Details', 'group' => 'Commercial Unit Information', 'fields' => array_merge([
                'unit_use',
                'unit_name',
                'square' => ['label' => 'Covered Area', 'input' => true],
                'unit_dimensions',
            ], self::commercialSpace(), [
                'separate_entrance',
                'reserved_parking',
                'shutter_front',
            ])],
            'unit_features' => ['label' => 'Features', 'group' => 'Commercial Unit Information', 'fields' => self::commercialUnitFeatures()],
            'unit_price' => ['label' => 'Price Details', 'group' => 'Commercial Unit Information', 'fields' => array_merge(['price' => ['currency_label' => 'Currency']], self::commercialCharges(true))],
        ];
    }

    /** SCRUM-123 - an Office's own sections. */
    protected static function officeSchema(): array
    {
        $count = fn (string $placeholder) => ['placeholder' => $placeholder];

        return [
            'office_details' => ['label' => 'Office Details', 'group' => 'Office Information', 'fields' => array_merge([
                'unit_use' => ['label' => 'Use of Office', 'placeholder' => 'Enter Use of Office'],
                'unit_name' => ['label' => 'Office Name / No', 'placeholder' => 'Enter Office Name / No'],
                'square' => ['label' => 'Covered Area', 'input' => true],
                'unit_dimensions' => ['label' => 'Office Dimensions (Feet)'],
            ], self::commercialSpace(), [
                'total_rooms',
                'washrooms',
                'cabins' => $count('No of Cabins'),
                'meeting_rooms' => $count('No of Meeting Rooms'),
                'reception_areas',
                'office_kitchen',
                'furnishing_status',
                'reserved_parking',
                'separate_entrance',
            ])],
            'office_features' => ['label' => 'Features', 'group' => 'Office Information', 'fields' => self::commercialUnitFeatures()],
            'office_price' => ['label' => 'Price Details', 'group' => 'Office Information', 'fields' => array_merge(['price' => ['currency_label' => 'Currency']], self::commercialCharges(true))],
        ];
    }

    /** SCRUM-123 - an Apartment's own sections. */
    protected static function apartmentSchema(): array
    {
        $count = fn (string $label, string $placeholder) => ['label' => $label, 'placeholder' => $placeholder, 'none_option' => false];

        return [
            'apartment_details' => ['label' => 'Apartment Details', 'group' => 'Apartment Information', 'fields' => array_merge([
                'unit_name' => ['label' => 'Apartment Name / No', 'placeholder' => 'Enter Apartment Name / No'],
                'square' => ['label' => 'Covered Area', 'input' => true],
                'unit_dimensions' => ['label' => 'Apartment Dimensions (Feet)'],
            ], self::commercialSpace(), [
                'corner_apartment',
                'reserved_parking',
                'furnishing_status',
            ])],
            'apartment_rooms' => ['label' => 'Layout and Rooms', 'group' => 'Apartment Information', 'fields' => [
                'number_bedroom' => ['input' => true, 'placeholder' => 'No of Bedrooms'],
                'number_bathroom' => ['input' => true, 'placeholder' => 'No of Bathrooms'],
                'living_rooms' => $count('Living Rooms', 'No of Living Rooms'),
                'dining_rooms' => $count('Dining Areas', 'No of Dining Areas'),
                'kitchens' => $count('Kitchens', 'No of Kitchens'),
                'dressing_rooms',
                'balconies',
                'study_rooms',
                'guest_rooms',
                'servant_quarters' => $count('Servant Rooms', 'No of Servant Rooms'),
                'store_rooms' => $count('Store Rooms', 'No of Store Rooms'),
                'laundry_areas' => $count('Laundry Areas', 'No of Laundry Areas'),
            ]],
            'apartment_features' => ['label' => 'Features', 'group' => 'Apartment Information', 'fields' => [
                'unit_amenities' => ['options' => 'apartment_amenities'],
                'unit_utilities' => ['options' => 'apartment_utilities'],
                'unit_flooring',
                'unit_cooling',
                'unit_heating',
                'fireplace' => ['choices' => [0 => 'None', 1 => '1', 2 => '2', 3 => '3', 4 => '4+']],
            ]],
            'apartment_price' => ['label' => 'Price Details', 'group' => 'Apartment Information', 'fields' => array_merge(['price' => ['currency_label' => 'Currency']], self::commercialCharges(false), [
                'lease_duration',
                'lease_period',
            ])],
        ];
    }

    /**
     * SCRUM-124 - the Apartment Building form, from the mockup: up to its
     * Price Details for a Building ad. An "Apartment Unit in Apartment
     * Building" ($unit) shows it without the Price Details (the ad's price is
     * the unit's) and with Plot Area as a detail - `square` is then the
     * unit's Covered Area.
     */
    protected static function apartmentBuildingSchema(bool $unit): array
    {
        $group = 'Apartment Building Information';

        $sections = [
            'basic' => ['label' => 'Basic Details', 'slot' => 'basic', 'group' => $group, 'fields' => [
                'construction_status' => ['label' => 'Property Status', 'options' => 'commercial_construction', 'display' => 'pills'],
            ]],
            // The mockup runs all of these on under Location, so they are the
            // specs: Description / map follow, before Building Facilities.
            'specifications' => ['label' => 'Property Specifications', 'slot' => 'specs', 'group' => $group, 'fields' => array_merge([
                'front_street_width',
                'back_street_width',
                'building_plot_no',
                'building_height' => ['label' => 'Building Height', 'placeholder' => 'Enter Building Height'],
                'covered_area' => ['label' => 'Covered Area (Sq. Ft.)', 'placeholder' => 'Enter Covered Area'],
            ], $unit
                ? ['plot_area' => ['label' => 'Plot Area', 'placeholder' => 'Enter Plot Area']]
                : ['square' => 'Plot Area'], [
                'plot_dimensions' => ['label' => 'Plot Dimensions (Feet)', 'addon' => null],
                'number_of_apartments',
                'total_floors' => ['label' => 'Total Floors (e.g. B+G+1)'],
                'apartment_floors',
                'parking_floors',
                'surface_parking',
                'visitor_parking',
                'passenger_lifts',
                'service_lifts',
                'elevators',
                'staircases',
                'emergency_staircases',
            ])],
            'building_facilities' => ['label' => 'Building Facilities & Features', 'group' => $group, 'fields' => [
                'building_utilities' => ['options' => 'apartment_building_utilities'],
                'building_flooring',
                'foundation_type',
                'construction_type',
                'building_style',
                'cooling',
                'building_heating',
                'water_facilities',
                'apartment_other_facilities',
            ]],
        ];

        if ($unit) {
            return $sections;
        }

        return $sections + [
            'price_details' => ['label' => 'Price Details', 'group' => $group, 'fields' => array_merge(['price' => ['currency_label' => 'Currency']], self::commercialCharges(true))],
            'building_bylaws' => self::buildingBylaws() + ['group' => $group],
        ];
    }

    /**
     * SCRUM-130 - the Plot forms' Building By-laws for a Commercial Building /
     * Apartment Building ad (not the unit forms that show the building's
     * sections): set-backs, ground coverage and floors allowed. Building
     * Height is already in the building's specifications.
     */
    protected static function buildingBylaws(): array
    {
        return [
            'label' => 'Building By-laws',
            'subheadings' => ['setback_front' => 'Set-backs'],
            'fields' => [
                'setback_front', 'setback_back', 'setback_side_1', 'setback_side_2',
                'ground_coverage' => ['placeholder' => 'Enter Ground Coverage'],
                'floors_allowed',
            ],
        ];
    }

    /** SCRUM-124 - an Apartment Unit's own sections, under "Units Information". */
    protected static function apartmentUnitSchema(): array
    {
        $group = 'Units Information';

        return [
            'apt_unit_details' => ['label' => 'Unit Details', 'group' => $group, 'fields' => [
                'unit_name',
                'square' => ['label' => 'Covered Area', 'input' => true],
                'ceiling_height' => ['addon' => 'Feet', 'placeholder' => 'Enter Ceiling Height'],
                'unit_floor_level',
                'unit_position',
                'reserved_parking',
                'furnishing_status',
            ]],
            'apt_unit_rooms' => ['label' => 'Layout and Rooms', 'group' => $group, 'fields' => [
                'number_bedroom' => ['input' => true, 'placeholder' => 'No of Bedrooms'],
                'number_bathroom' => ['input' => true, 'placeholder' => 'No of Bathrooms'],
                'apt_living_room',
                'apt_dining_area',
                'apt_kitchen',
                'apt_dressing_room',
                'apt_study_room',
                'apt_servant_room',
                'apt_store_room',
                'apt_laundry_area',
            ]],
            'apt_unit_features' => ['label' => 'Features', 'group' => $group, 'fields' => [
                'unit_amenities' => ['options' => 'apartment_unit_amenities'],
                'unit_utilities',
                'unit_flooring',
                'unit_cooling',
                'unit_heating',
                'fireplace' => ['choices' => [0 => 'None', 1 => '1', 2 => '2', 3 => '3', 4 => '4+']],
            ]],
            'apt_unit_price' => ['label' => 'Price Details', 'group' => $group, 'fields' => array_merge(['price' => ['currency_label' => 'Currency']], self::commercialCharges(false))],
        ];
    }

    /** SCRUM-123 - the size / placement fields a Unit, Office and Apartment share. */
    protected static function commercialSpace(): array
    {
        return [
            'front_width' => ['addon' => 'Feet', 'placeholder' => 'Enter Front Width'],
            'unit_depth',
            'ceiling_height' => ['addon' => 'Feet', 'placeholder' => 'Enter Ceiling Height'],
            'unit_floor_level',
            'unit_position',
        ];
    }

    /** SCRUM-123 - the Features a Unit / Office has (an Apartment swaps two option sets). */
    protected static function commercialUnitFeatures(): array
    {
        return ['unit_amenities', 'unit_utilities', 'unit_flooring', 'unit_cooling', 'unit_heating'];
    }

    /** SCRUM-123 - the charges under the Demand Price; a Unit / Office adds Service Charges. */
    protected static function commercialCharges(bool $service): array
    {
        return ['maintenance_charges' => ['label' => 'Maintenance Charges', 'placeholder' => 'Enter Maintenance Charges']]
            + ($service ? ['service_charges' => []] : [])
            + [
                'annual_property_tax' => ['label' => 'Taxes', 'placeholder' => 'Enter Taxes'],
                'transfer_charges' => [],
            ];
    }

    /**
     * SCRUM-119 - one form for every Plot type, from the mockups: Residential,
     * Industrial and Agricultural Land share it; Commercial/Mixed-Use and
     * Apartment add CAA, FAR and Ground Coverage.
     *
     * Section keys beyond label/fields:
     *  - slot         'specs' renders right after the location inputs (before
     *                 Description and the map); column fields (square) are
     *                 inputs there. 'basic' renders before the location inputs
     *                 (House / Commercial: Property Status).
     *  - lead         true = rendered with the specs, before Description / map.
     *  - group        heading shown before the first section of a run.
     *  'price' (Demand Price + currency) sits where each mockup puts it.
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
                'plot_dimensions', 'plot_direction', 'price',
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
