<?php

namespace Botble\RealEstate\Supports\PropertyAttributes;

/**
 * SCRUM-116 - every property detail attribute, defined exactly once.
 *
 * Type schemas (TypeSchemas) only reference these by key, so a field shared by
 * many property types (cctv, generator, parking_spaces...) has one definition,
 * one validation rule and one translation key.
 *
 * Attribute definition keys:
 *  - label    English label; always rendered through __() (add to ur.json).
 *  - type     bool | int | decimal | money | year | date | area | length |
 *             select | multiselect | text | textarea | url | column
 *  - options  option-set name from OPTIONS (select / multiselect).
 *  - suffix   display suffix for decimals (kW, kg/m², acres...).
 *  - max      upper bound for int/decimal/money/area/length; max length for text.
 *  - column   (type=column) an existing re_properties column, collected by an
 *             earlier wizard step. Display-only here - never written to `details`.
 *  - format   (type=column) how to format the column value: int | area | text.
 *  - display  (select / multiselect) 'pills' renders the options as bordered
 *             checkbox pills (SCRUM-119); a select stays single-choice.
 *  - addon    unit button shown after the input ("Feet", "%") - visual only.
 *  - placeholder  input placeholder text (English; rendered through __()).
 *  - inline   (bool) render next to the previous field's label (CAA next to
 *             Height of the Building).
 *
 * Storage conventions (values live in re_properties.details JSON):
 *  - area     sq ft (same as re_properties.square), shown in the visitor's unit.
 *  - length   feet.
 *  - money    the listing's own currency.
 *  - bool     only `true` is stored; unchecked = unknown = not stored, so
 *             the detail page never shows a misleading "No".
 *  - anything empty is not stored (null means "not provided", never 0).
 */
class AttributeRegistry
{
    public const OPTIONS = [
        'construction_status' => [
            'ready' => 'Ready',
            'under_construction' => 'Under Construction',
            'off_plan' => 'Off-Plan',
        ],
        'condition' => [
            'new' => 'New',
            'excellent' => 'Excellent',
            'good' => 'Good',
            'fair' => 'Fair',
            'needs_renovation' => 'Needs Renovation',
        ],
        'furnishing' => [
            'furnished' => 'Furnished',
            'semi_furnished' => 'Semi-Furnished',
            'unfurnished' => 'Unfurnished',
        ],
        'building_type' => [
            'commercial_plaza' => 'Commercial Plaza',
            'shopping_mall' => 'Shopping Mall',
            'office_building' => 'Office Building',
            'mixed_use' => 'Mixed Use',
            'hotel' => 'Hotel',
            'hospital' => 'Hospital',
            'school' => 'School',
            'warehouse' => 'Warehouse',
            'other' => 'Other',
        ],
        'structure_type' => [
            'rcc' => 'RCC (Reinforced Concrete)',
            'steel_frame' => 'Steel Frame',
            'load_bearing' => 'Load Bearing',
            'pre_engineered' => 'Pre-Engineered',
            'other' => 'Other',
        ],
        'factory_type' => [
            'textile' => 'Textile',
            'food_processing' => 'Food Processing',
            'pharmaceutical' => 'Pharmaceutical',
            'chemical' => 'Chemical',
            'steel_metal' => 'Steel & Metal',
            'plastic' => 'Plastic',
            'packaging' => 'Packaging',
            'electronics' => 'Electronics',
            'furniture' => 'Furniture',
            'other' => 'Other',
        ],
        'industrial_property_type' => [
            'warehouse' => 'Warehouse',
            'cold_storage' => 'Cold Storage',
            'workshop' => 'Workshop',
            'industrial_shed' => 'Industrial Shed',
            'logistics_center' => 'Logistics Center',
            'manufacturing_unit' => 'Manufacturing Unit',
            'other' => 'Other',
        ],
        'office_type' => [
            'standalone' => 'Standalone Office',
            'corporate_floor' => 'Corporate Floor',
            'co_working' => 'Co-Working Space',
            'executive_suite' => 'Executive Suite',
            'shared' => 'Shared Office',
            'other' => 'Other',
        ],
        'shop_type' => [
            'retail' => 'Retail Shop',
            'showroom' => 'Showroom',
            'mall_shop' => 'Mall Shop',
            'market_shop' => 'Market Shop',
            'food_outlet' => 'Food Outlet',
            'kiosk' => 'Kiosk',
            'other' => 'Other',
        ],
        'flat_type' => [
            'studio' => 'Studio',
            'apartment' => 'Apartment',
            'penthouse' => 'Penthouse',
            'duplex' => 'Duplex',
            'serviced' => 'Serviced Apartment',
            'other' => 'Other',
        ],
        'house_type' => [
            'single_storey' => 'Single Storey',
            'double_storey' => 'Double Storey',
            'triple_storey' => 'Triple Storey',
            'bungalow' => 'Bungalow',
            'villa' => 'Villa',
            'farmhouse' => 'Farmhouse',
            'townhouse' => 'Townhouse',
            'other' => 'Other',
        ],
        'commercial_plot_type' => [
            'shop_plot' => 'Shop Plot',
            'office_plot' => 'Office Plot',
            'plaza_plot' => 'Plaza Plot',
            'mixed_use' => 'Mixed Use',
            'other' => 'Other',
        ],
        'agri_land_type' => [
            'irrigated' => 'Irrigated (Nehri)',
            'rain_fed' => 'Rain-Fed (Barani)',
            'orchard' => 'Orchard',
            'barren' => 'Barren',
            'mixed' => 'Mixed',
        ],
        'plot_shape' => [
            'rectangular' => 'Rectangular',
            'square' => 'Square',
            'irregular' => 'Irregular',
        ],
        'land_condition' => [
            'levelled' => 'Levelled',
            'unlevelled' => 'Unlevelled',
            'cleared' => 'Cleared',
            'needs_filling' => 'Needs Filling',
        ],
        'facing' => [
            'north' => 'North',
            'south' => 'South',
            'east' => 'East',
            'west' => 'West',
            'north_east' => 'North-East',
            'north_west' => 'North-West',
            'south_east' => 'South-East',
            'south_west' => 'South-West',
        ],
        'development_status' => [
            'developed' => 'Developed',
            'under_development' => 'Under Development',
            'undeveloped' => 'Non-Developed',
        ],
        'possession_status' => [
            'possessed' => 'Possessed',
            'ready' => 'Ready for Possession',
            'none' => 'No Possession',
        ],
        'plot_position' => [
            'corner' => 'Corner',
            'main_road' => 'Main Road',
            'main_road_corner' => 'Main Road Corner',
            'park_front' => 'Park Front',
            'front_back_road' => 'Front and Back Road',
            'regular' => 'Regular',
        ],
        'plot_utilities' => [
            'road' => 'Road',
            'electricity' => 'Electricity',
            'water_supply' => 'Water Supply',
            'sewerage' => 'Sewerage',
            'drainage' => 'Drainage',
            'gas' => 'Gas',
            'telephone' => 'Telephone',
        ],
        'plot_approval' => [
            'lop' => 'LOP',
            'noc' => 'NOC',
        ],
        'ownership_status' => [
            'freehold' => 'Freehold',
            'leasehold' => 'Leasehold',
            'joint' => 'Joint Ownership',
        ],
        'approval_status' => [
            'available' => 'Available',
            'in_process' => 'In Process',
            'not_available' => 'Not Available',
        ],
        'flooring' => [
            'marble' => 'Marble',
            'tiles' => 'Tiles',
            'porcelain' => 'Porcelain',
            'wooden' => 'Wooden',
            'laminate' => 'Laminate',
            'terrazzo' => 'Terrazzo',
            'concrete' => 'Concrete',
            'vinyl' => 'Vinyl',
            'carpet' => 'Carpet',
        ],
        'ceiling' => [
            'false_ceiling' => 'False Ceiling',
            'pop' => 'POP',
            'plaster' => 'Plaster',
            'wooden' => 'Wooden',
            'concrete' => 'Concrete',
        ],
        'windows' => [
            'aluminium' => 'Aluminium',
            'upvc' => 'uPVC',
            'wooden' => 'Wooden',
            'steel' => 'Steel',
        ],
        'kitchen_type' => [
            'open' => 'Open',
            'closed' => 'Closed',
            'modular' => 'Modular',
        ],
        'soil_type' => [
            'loam' => 'Loam',
            'clay' => 'Clay',
            'sandy' => 'Sandy',
            'silt' => 'Silt',
            'mixed' => 'Mixed',
        ],
        'quality' => [
            'excellent' => 'Excellent',
            'good' => 'Good',
            'average' => 'Average',
            'poor' => 'Poor',
        ],
        'irrigation' => [
            'canal' => 'Canal',
            'tube_well' => 'Tube Well',
            'drip' => 'Drip',
            'sprinkler' => 'Sprinkler',
            'rain_fed' => 'Rain-Fed',
            'none' => 'None',
        ],
        'water_source' => [
            'canal' => 'Canal',
            'tube_well' => 'Tube Well',
            'bore' => 'Bore',
            'river' => 'River',
            'rain' => 'Rain',
            'mixed' => 'Mixed',
        ],
        'viewing' => [
            'open_house' => 'Open House',
            'appointment' => 'By Appointment',
            'virtual' => 'Virtual Viewing',
        ],
        // SCRUM-122 - the Residential House form.
        'house_construction' => [
            'ready' => 'Constructed',
            'under_construction' => 'Under Construction',
            'pre_construction' => 'Pre-Construction',
        ],
        'house_features' => [
            'terrace' => 'Terrace',
            'guard_security' => 'Guard Security',
            'cctv' => 'CCTV',
            'solar_system' => 'Solar System',
            'fire_safety' => 'Fire Safety System',
        ],
        'house_utilities' => [
            'road' => 'Road',
            'electricity' => 'Electricity',
            'water_supply' => 'Water Supply',
            'gas' => 'Gas',
            'sewerage' => 'Sewerage',
            'internet' => 'Internet',
            'telephone' => 'Telephone',
        ],
        'appliances' => [
            'washing_machine' => 'Laundry Washing Machine',
            'refrigerator' => 'Refrigerator',
            'stove' => 'Stove',
            'dryer' => 'Dryer',
            'kitchen_hood' => 'Kitchen Hood',
            'curtains' => 'Roller Blinds/Fabric Curtain/Wood Curtain',
        ],
        'house_flooring' => [
            'carpeted' => 'Carpeted',
            'hardwood' => 'Hardwood',
            'ceramic_tile' => 'Ceramic Tile',
            'laminate' => 'Laminate',
            'marble' => 'Marble',
            'other' => 'Other',
        ],
        'foundation_type' => [
            'rcc' => 'RCC (Reinforced Concrete)',
            'concrete_block' => 'Concrete Block',
            'brick_masonry' => 'Brick Masonry',
            'stone_masonry' => 'Stone Masonry',
        ],
        'construction_type' => [
            'frame' => 'Frame',
            'steel' => 'Steel',
            'masonry' => 'Masonry',
            'dual' => 'Dual',
        ],
        'house_style' => [
            'detached' => 'Detached',
            'semi_detached' => 'Semi-Detached',
            'attached' => 'Attached',
            'duplex' => 'Duplex',
            'townhouse' => 'Townhouse',
        ],
        'cooling' => [
            'central_ac' => 'Central Air Conditioning',
            'vrf_ac' => 'VRF Air Conditioning',
            'split_ac' => 'Split Air Conditioning',
        ],
        'heating_type' => [
            'insulation' => 'Building Insulation',
            'hydronic' => 'Hydronic (Floor) Heating',
            'geothermal' => 'Geothermal Heating',
            'natural_gas' => 'Natural Gas',
            'hot_water' => 'Hot Water',
        ],
        'community_features' => [
            'school' => 'School',
            'shopping' => 'Shopping',
            'hospital' => 'Hospital',
            'park' => 'Park',
            'worship' => 'Mosques/ Churches/ Imam Bargah',
            'playground' => 'Playground',
            'lake' => 'Lake',
            'golf_course' => 'Golf Course',
        ],
        // SCRUM-123 - the Commercial Property forms.
        'commercial_construction' => [
            'ready' => 'Constructed',
            'under_construction' => 'Under Construction',
            'pre_construction' => 'Pre-Construction',
        ],
        // The Commercial mockups' Utilities order (House has its own).
        'commercial_utilities' => [
            'road' => 'Road',
            'sewerage' => 'Sewerage',
            'electricity' => 'Electricity',
            'water_supply' => 'Water Supply',
            'gas' => 'Gas',
            'internet' => 'Internet',
            'telephone' => 'Telephone',
        ],
        'building_style' => [
            'detached' => 'Detached',
            'semi_detached' => 'Semi-Detached',
            'attached' => 'Attached',
        ],
        'commercial_heating' => [
            'insulation' => 'Building Insulation',
            'natural_gas' => 'Natural Gas',
            'hot_water' => 'Hot Water',
            'radiant_heater' => 'Radiant Heater',
            'hydronic' => 'Hydronic (Floor) Heating',
            'geothermal' => 'Geothermal Heating',
        ],
        'unit_amenities' => [
            'guard_security' => 'Guard Security',
            'cctv' => 'CCTV',
            'solar_system' => 'Solar System',
            'fire_safety' => 'Fire Safety System',
        ],
        'apartment_amenities' => [
            'guard_security' => 'Security',
            'cctv' => 'CCTV',
            'solar_system' => 'Solar System',
            'fire_safety' => 'Fire Safety System',
        ],
        'unit_utilities' => [
            'electricity' => 'Electricity',
            'water_supply' => 'Water Supply',
            'gas' => 'Gas',
            'internet' => 'Internet',
            'telephone' => 'Telephone',
        ],
        'apartment_utilities' => [
            'sewerage' => 'Sewerage',
            'electricity' => 'Electricity',
            'water_supply' => 'Water Supply',
            'gas' => 'Gas',
            'internet' => 'Internet',
            'telephone' => 'Telephone',
        ],
        'unit_position' => [
            'front' => 'Front / Main Road Facing',
            'corner' => 'Corner',
            'back' => 'Back Side',
            'inner' => 'Inner / Middle',
        ],
        'shutter_front' => [
            'rolling_shutter' => 'Rolling Shutter',
            'glass_front' => 'Glass Front',
            'glass_shutter' => 'Glass + Shutter',
            'grill' => 'Grill',
            'none' => 'None',
        ],
        'reserved_parking' => [
            'reserved' => 'Reserved / Owned Parking',
        ],
        // SCRUM-124 - the Apartment forms, in mockup order.
        'apartment_building_utilities' => [
            'road' => 'Road',
            'sewerage' => 'Sewerage',
            'electricity' => 'Electricity',
            'water_supply' => 'Water Supply',
            'gas' => 'Gas',
            'internet' => 'Internet',
            'telephone' => 'Telephone',
            'rainwater_harvesting' => 'Rainwater Harvesting',
            'waste_management' => 'Waste Management',
            'cctv' => 'CCTV',
            'fire_alarm' => 'Fire Alarm',
            'fire_extinguishers' => 'Fire Extinguishers',
            'emergency_lighting' => 'Emergency Lighting',
            'emergency_exit' => 'Emergency Exit',
        ],
        'water_facilities' => [
            'underground_tank' => 'Underground Water Tank',
            'overhead_tank' => 'Overhead Water Tank',
        ],
        'apartment_other_facilities' => [
            'maintenance_office' => 'Maintenance Office',
            'laundry_facility' => 'Laundry Facility',
            'gym' => 'Gym',
            'swimming_pool' => 'Swimming Pool',
            'mosque' => 'Mosque',
            'visitor_lounge' => 'Visitor Lounge',
        ],
        'apartment_unit_amenities' => [
            'cctv' => 'CCTV',
            'solar_system' => 'Solar System',
            'fire_safety' => 'Fire Safety System',
        ],
        'furnishing_simple' => [
            'furnished' => 'Furnished',
            'unfurnished' => 'Unfurnished',
        ],
        'lease_period' => [
            'months' => 'Months',
            'years' => 'Years',
        ],
    ];

    public static function all(): array
    {
        static $all = null;

        return $all ??= array_merge(
            self::columns(),
            self::identity(),
            self::measurements(),
            self::rooms(),
            self::interior(),
            self::building(),
            self::industrial(),
            self::utilities(),
            self::plot(),
            self::plotForm(),
            self::houseForm(),
            self::commercialForm(),
            self::apartmentForm(),
            self::agricultural(),
            self::legal(),
            self::financial(),
            self::listing()
        );
    }

    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /** Existing re_properties columns, shown in detail sections but edited in Step 1. */
    protected static function columns(): array
    {
        return [
            'square' => ['label' => 'Area', 'type' => 'column', 'column' => 'square', 'format' => 'area'],
            'number_bedroom' => ['label' => 'Bedrooms', 'type' => 'column', 'column' => 'number_bedroom', 'format' => 'int'],
            'number_bathroom' => ['label' => 'Bathrooms', 'type' => 'column', 'column' => 'number_bathroom', 'format' => 'int'],
            'number_floor' => ['label' => 'Floors', 'type' => 'column', 'column' => 'number_floor', 'format' => 'int'],
            'built_in' => ['label' => 'Construction Year', 'type' => 'column', 'column' => 'built_in', 'format' => 'text'],
            'industry_type' => ['label' => 'Industry Type', 'type' => 'column', 'column' => 'industry_type', 'format' => 'text'],
            // Demand Price + Price Unit + currency, placed where each mockup
            // has it (wizard/partials/price-fields); never a detail row.
            'price' => ['label' => 'Demand Price', 'type' => 'column', 'column' => 'price', 'format' => 'money', 'display' => 'price', 'input' => true],
        ];
    }

    protected static function identity(): array
    {
        return [
            'property_name' => ['label' => 'Property Name', 'type' => 'text', 'max' => 150],
            'building_name' => ['label' => 'Building Name', 'type' => 'text', 'max' => 150],
            'factory_name' => ['label' => 'Factory Name', 'type' => 'text', 'max' => 150],
            'society_name' => ['label' => 'Society Name', 'type' => 'text', 'max' => 150],
            'construction_status' => ['label' => 'Property Status', 'type' => 'select', 'options' => 'construction_status'],
            'building_type' => ['label' => 'Building Type', 'type' => 'select', 'options' => 'building_type'],
            'factory_type' => ['label' => 'Factory Type', 'type' => 'select', 'options' => 'factory_type'],
            'industrial_property_type' => ['label' => 'Industrial Property Type', 'type' => 'select', 'options' => 'industrial_property_type'],
            'office_type' => ['label' => 'Office Type', 'type' => 'select', 'options' => 'office_type'],
            'shop_type' => ['label' => 'Shop Type', 'type' => 'select', 'options' => 'shop_type'],
            'flat_type' => ['label' => 'Flat Type', 'type' => 'select', 'options' => 'flat_type'],
            'house_type' => ['label' => 'House Type', 'type' => 'select', 'options' => 'house_type'],
            'plot_type' => ['label' => 'Plot Type', 'type' => 'select', 'options' => 'commercial_plot_type'],
            'agri_land_type' => ['label' => 'Land Type', 'type' => 'select', 'options' => 'agri_land_type'],
            'shop_number' => ['label' => 'Shop Number', 'type' => 'text', 'max' => 40],
            'flat_number' => ['label' => 'Flat Number', 'type' => 'text', 'max' => 40],
            'plot_number' => ['label' => 'Plot Number', 'type' => 'text', 'max' => 40, 'placeholder' => 'Enter Plot No'],
            'block_number' => ['label' => 'Block Number', 'type' => 'text', 'max' => 40],
            'floor_number' => ['label' => 'Floor Number', 'type' => 'int', 'max' => 300],
            'total_building_floors' => ['label' => 'Total Building Floors', 'type' => 'int', 'max' => 300],
            'renovation_year' => ['label' => 'Renovation Year', 'type' => 'year'],
            'condition' => ['label' => 'Condition', 'type' => 'select', 'options' => 'condition'],
            'structure_type' => ['label' => 'Building Structure', 'type' => 'select', 'options' => 'structure_type'],
        ];
    }

    protected static function measurements(): array
    {
        return [
            'total_land_area' => ['label' => 'Total Land Area', 'type' => 'area'],
            'covered_area' => ['label' => 'Covered Area', 'type' => 'area'],
            'land_area' => ['label' => 'Land Area', 'type' => 'area'],
            'plot_area' => ['label' => 'Total Plot Area', 'type' => 'area'],
            'production_area' => ['label' => 'Production Area', 'type' => 'area'],
            'office_area' => ['label' => 'Office Area', 'type' => 'area'],
            'storage_area' => ['label' => 'Storage Area', 'type' => 'area'],
            'mezzanine_area' => ['label' => 'Mezzanine Area', 'type' => 'area'],
            'ceiling_height' => ['label' => 'Ceiling Height', 'type' => 'length'],
            'front_width' => ['label' => 'Front Width', 'type' => 'length'],
            'shop_depth' => ['label' => 'Shop Depth', 'type' => 'length'],
            'plot_length' => ['label' => 'Length', 'type' => 'length'],
            'plot_width' => ['label' => 'Width', 'type' => 'length'],
            'road_width' => ['label' => 'Road Width', 'type' => 'length'],
            'total_acres' => ['label' => 'Total Acres', 'type' => 'decimal', 'suffix' => 'acres', 'max' => 1000000],
            'plot_shape' => ['label' => 'Plot Shape', 'type' => 'select', 'options' => 'plot_shape'],
            'floor_load_capacity' => ['label' => 'Floor Load Capacity', 'type' => 'decimal', 'suffix' => 'kg/m²', 'max' => 1000000],
            'total_units' => ['label' => 'Total Units', 'type' => 'int', 'max' => 100000],
            'available_units' => ['label' => 'Available Units', 'type' => 'int', 'max' => 100000],
        ];
    }

    protected static function rooms(): array
    {
        return [
            'kitchens' => ['label' => 'Kitchens', 'type' => 'int', 'max' => 50],
            'living_rooms' => ['label' => 'Living Rooms', 'type' => 'int', 'max' => 50],
            'dining_rooms' => ['label' => 'Dining Rooms', 'type' => 'int', 'max' => 50],
            'drawing_rooms' => ['label' => 'Drawing Rooms', 'type' => 'int', 'max' => 50],
            'tv_lounges' => ['label' => 'TV Lounges', 'type' => 'int', 'max' => 50],
            'store_rooms' => ['label' => 'Store Rooms', 'type' => 'int', 'max' => 50],
            'servant_quarters' => ['label' => 'Servant Quarters', 'type' => 'int', 'max' => 50],
            'office_rooms' => ['label' => 'Office Rooms', 'type' => 'int', 'max' => 1000],
            'staff_rooms' => ['label' => 'Staff Rooms', 'type' => 'int', 'max' => 1000],
            'cabins' => ['label' => 'Cabins', 'type' => 'int', 'max' => 1000],
            'rooms' => ['label' => 'Rooms', 'type' => 'int', 'max' => 1000],
            'meeting_rooms' => ['label' => 'Meeting Rooms', 'type' => 'int', 'max' => 1000],
            'conference_rooms' => ['label' => 'Conference Rooms', 'type' => 'int', 'max' => 1000],
            'workstations' => ['label' => 'Workstations', 'type' => 'int', 'max' => 100000],
            'parking_spaces' => ['label' => 'Parking Spaces', 'type' => 'int', 'max' => 100000],
            'basement' => ['label' => 'Basement', 'type' => 'bool'],
            'reception_area' => ['label' => 'Reception Area', 'type' => 'bool'],
            'waiting_area' => ['label' => 'Waiting Area', 'type' => 'bool'],
            'lobby' => ['label' => 'Lobby', 'type' => 'bool'],
            'server_room' => ['label' => 'Server Room', 'type' => 'bool'],
            'kitchen_pantry' => ['label' => 'Kitchen / Pantry', 'type' => 'bool'],
            'attached_washrooms' => ['label' => 'Attached Washrooms', 'type' => 'bool'],
            'laundry_area' => ['label' => 'Laundry Area', 'type' => 'bool'],
            'balcony' => ['label' => 'Balcony', 'type' => 'bool'],
            'terrace' => ['label' => 'Terrace', 'type' => 'bool'],
        ];
    }

    protected static function interior(): array
    {
        return [
            'furnishing' => ['label' => 'Furnishing Status', 'type' => 'select', 'options' => 'furnishing'],
            'flooring_type' => ['label' => 'Flooring Type', 'type' => 'select', 'options' => 'flooring'],
            'ceiling_type' => ['label' => 'Ceiling Type', 'type' => 'select', 'options' => 'ceiling'],
            'windows_type' => ['label' => 'Windows Type', 'type' => 'select', 'options' => 'windows'],
            'kitchen_type' => ['label' => 'Kitchen Type', 'type' => 'select', 'options' => 'kitchen_type'],
            'built_in_wardrobes' => ['label' => 'Built-in Wardrobes', 'type' => 'bool'],
            'air_conditioning' => ['label' => 'Air Conditioning', 'type' => 'bool'],
            'heating_system' => ['label' => 'Heating System', 'type' => 'bool'],
            'lighting_system' => ['label' => 'Lighting System', 'type' => 'bool'],
            'glass_front' => ['label' => 'Glass Front', 'type' => 'bool'],
            'shutter' => ['label' => 'Shutter', 'type' => 'bool'],
            'display_window' => ['label' => 'Display Window', 'type' => 'bool'],
            'signboard' => ['label' => 'Signboard Availability', 'type' => 'bool'],
            'front_lawn' => ['label' => 'Front Lawn', 'type' => 'bool'],
            'back_lawn' => ['label' => 'Back Lawn', 'type' => 'bool'],
            'garden' => ['label' => 'Garden', 'type' => 'bool'],
            'garage' => ['label' => 'Garage', 'type' => 'bool'],
            'car_porch' => ['label' => 'Car Porch', 'type' => 'bool'],
            'roof_access' => ['label' => 'Roof Access', 'type' => 'bool'],
            'main_gate' => ['label' => 'Main Gate', 'type' => 'bool'],
            'servant_entrance' => ['label' => 'Servant Entrance', 'type' => 'bool'],
            'facing_direction' => ['label' => 'Facing Direction', 'type' => 'select', 'options' => 'facing'],
        ];
    }

    protected static function building(): array
    {
        return [
            'lift' => ['label' => 'Lift / Elevator', 'type' => 'bool'],
            'fire_safety' => ['label' => 'Fire Safety System', 'type' => 'bool'],
            'cctv' => ['label' => 'CCTV Cameras', 'type' => 'bool'],
            'security_guards' => ['label' => 'Security Guards', 'type' => 'bool'],
            'security_system' => ['label' => 'Security System', 'type' => 'bool'],
            'generator' => ['label' => 'Generator', 'type' => 'bool'],
            'solar_system' => ['label' => 'Solar System', 'type' => 'bool'],
            'maintenance_facilities' => ['label' => 'Maintenance Facilities', 'type' => 'bool'],
            'loading_area' => ['label' => 'Loading / Unloading Area', 'type' => 'bool'],
            'gym' => ['label' => 'Gym', 'type' => 'bool'],
            'swimming_pool' => ['label' => 'Swimming Pool', 'type' => 'bool'],
            'community_hall' => ['label' => 'Community Hall', 'type' => 'bool'],
            'play_area' => ['label' => "Children's Play Area", 'type' => 'bool'],
            'main_road_facing' => ['label' => 'Main Road Facing', 'type' => 'bool'],
            'mall_facing' => ['label' => 'Mall Facing', 'type' => 'bool'],
        ];
    }

    protected static function industrial(): array
    {
        return [
            'production_capacity' => ['label' => 'Production Capacity', 'type' => 'text', 'max' => 120],
            'machinery_available' => ['label' => 'Machinery Available', 'type' => 'bool'],
            'number_of_machines' => ['label' => 'Number of Machines', 'type' => 'int', 'max' => 100000],
            'power_load' => ['label' => 'Power Load', 'type' => 'decimal', 'suffix' => 'kW', 'max' => 10000000],
            'three_phase_electricity' => ['label' => 'Three Phase Electricity', 'type' => 'bool'],
            'ventilation_system' => ['label' => 'Ventilation System', 'type' => 'bool'],
            'exhaust_system' => ['label' => 'Exhaust System', 'type' => 'bool'],
            'crane_hoist' => ['label' => 'Crane / Hoist', 'type' => 'bool'],
            'loading_docks' => ['label' => 'Loading Docks', 'type' => 'bool'],
            'truck_access' => ['label' => 'Truck Access', 'type' => 'bool'],
            'heavy_vehicle_access' => ['label' => 'Heavy Vehicle Access', 'type' => 'bool'],
            'waste_management' => ['label' => 'Waste Management', 'type' => 'bool'],
            'drainage_system' => ['label' => 'Drainage System', 'type' => 'bool'],
            'wastewater_treatment' => ['label' => 'Wastewater Treatment', 'type' => 'bool'],
            'industrial_safety_system' => ['label' => 'Industrial Safety System', 'type' => 'bool'],
            'industrial_zone' => ['label' => 'Industrial Zone', 'type' => 'text', 'max' => 150],
            'industrial_estate' => ['label' => 'Industrial Estate', 'type' => 'text', 'max' => 150],
            'industrial_category' => ['label' => 'Industrial Category', 'type' => 'text', 'max' => 150],
            'permitted_industrial_use' => ['label' => 'Permitted Industrial Use', 'type' => 'text', 'max' => 150],
        ];
    }

    protected static function utilities(): array
    {
        return [
            'electricity' => ['label' => 'Electricity', 'type' => 'bool'],
            'gas' => ['label' => 'Gas', 'type' => 'bool'],
            'water_supply' => ['label' => 'Water Supply', 'type' => 'bool'],
            'sewerage' => ['label' => 'Sewerage', 'type' => 'bool'],
            'internet' => ['label' => 'Internet', 'type' => 'bool'],
        ];
    }

    protected static function plot(): array
    {
        return [
            'corner_plot' => ['label' => 'Corner Plot', 'type' => 'bool'],
            'park_facing' => ['label' => 'Park Facing', 'type' => 'bool'],
            'boundary_wall' => ['label' => 'Boundary Wall', 'type' => 'bool'],
            'land_type' => ['label' => 'Land Type', 'type' => 'text', 'max' => 120],
            'land_condition' => ['label' => 'Land Condition', 'type' => 'select', 'options' => 'land_condition'],
            'commercial_zoning' => ['label' => 'Commercial Zoning', 'type' => 'text', 'max' => 150],
            'approved_usage' => ['label' => 'Approved Usage', 'type' => 'text', 'max' => 150],
            'development_status' => ['label' => 'Development Status', 'type' => 'select', 'options' => 'development_status', 'display' => 'pills'],
            'possession_status' => ['label' => 'Possession Status', 'type' => 'select', 'options' => 'possession_status', 'display' => 'pills'],
            'allowed_floors' => ['label' => 'Allowed Floors', 'type' => 'int', 'max' => 300],
            'covered_area_permission' => ['label' => 'Covered Area Permission', 'type' => 'area'],
            'construction_restrictions' => ['label' => 'Construction Restrictions', 'type' => 'textarea', 'max' => 1000],
            'access_road' => ['label' => 'Access Road', 'type' => 'bool'],
            'fencing' => ['label' => 'Fencing', 'type' => 'bool'],
        ];
    }

    /**
     * SCRUM-119 - the Plot forms: free-text location (replacing the old
     * country/state/city/area dropdowns), specifications, additional
     * details, building by-laws and plot approval status.
     */
    protected static function plotForm(): array
    {
        return [
            'loc_country' => ['label' => 'Country', 'type' => 'text', 'max' => 100, 'placeholder' => 'Enter Country'],
            'loc_province' => ['label' => 'Province/ State/ Capital', 'type' => 'text', 'max' => 100, 'placeholder' => 'Enter Province/ State/ Capital'],
            'loc_district' => ['label' => 'District', 'type' => 'text', 'max' => 100, 'placeholder' => 'Enter District'],
            'loc_city' => ['label' => 'City', 'type' => 'text', 'max' => 100, 'placeholder' => 'Enter City'],
            'loc_project' => ['label' => 'Project Name / Location', 'type' => 'text', 'max' => 150, 'placeholder' => 'Enter Project Name / Location'],
            'loc_sector' => ['label' => 'Sector / Block / Phase', 'type' => 'text', 'max' => 100, 'placeholder' => 'Enter Sector / Block / Phase'],
            'loc_sub_sector' => ['label' => 'Sub Sector / Block / Phase', 'type' => 'text', 'max' => 100, 'placeholder' => 'Enter Sub Sector / Block / Phase'],
            'loc_street' => ['label' => 'Street Name / No', 'type' => 'text', 'max' => 100, 'placeholder' => 'Enter Street Name / No'],
            'street_width' => ['label' => 'Street Width', 'type' => 'length', 'max' => 10000, 'addon' => 'Feet', 'placeholder' => 'Enter Street Width'],
            'plot_dimensions' => ['label' => 'Plot Dimensions', 'type' => 'text', 'max' => 60, 'addon' => 'Feet', 'placeholder' => 'Enter Plot Dimensions'],
            'plot_direction' => ['label' => 'Plot Direction', 'type' => 'select', 'options' => 'facing'],
            'plot_position' => ['label' => 'Plot Position', 'type' => 'multiselect', 'options' => 'plot_position', 'display' => 'pills'],
            'plot_utilities' => ['label' => 'Utilities Available', 'type' => 'multiselect', 'options' => 'plot_utilities', 'display' => 'pills'],
            'setback_front' => ['label' => 'Front', 'type' => 'length', 'max' => 10000, 'addon' => 'Feet', 'placeholder' => 'Enter Front'],
            'setback_back' => ['label' => 'Back', 'type' => 'length', 'max' => 10000, 'addon' => 'Feet', 'placeholder' => 'Enter Back'],
            'setback_side_1' => ['label' => 'Side-1', 'type' => 'length', 'max' => 10000, 'addon' => 'Feet', 'placeholder' => 'Enter Side-1'],
            'setback_side_2' => ['label' => 'Side-2', 'type' => 'length', 'max' => 10000, 'addon' => 'Feet', 'placeholder' => 'Enter Side-2'],
            'building_height' => ['label' => 'Height of the Building', 'type' => 'length', 'max' => 10000, 'addon' => 'Feet', 'placeholder' => 'Enter Height of the Building'],
            'caa_required' => ['label' => 'CAA', 'type' => 'bool', 'inline' => true, 'fills' => 'CAA (Civil Aviation Authority)', 'fills_key' => 'building_height'],
            'floors_allowed' => ['label' => 'No of Floors Allowed', 'type' => 'text', 'max' => 40, 'placeholder' => 'e.g. B+G+1'],
            'far' => ['label' => 'Floor Area Ratio (FAR)', 'type' => 'text', 'max' => 20, 'placeholder' => 'Enter ratio e.g. 1:4'],
            'ground_coverage' => ['label' => 'Ground Coverage', 'type' => 'decimal', 'max' => 100, 'addon' => '%', 'suffix' => '%', 'placeholder' => 'Enter percentage'],
            'plot_approval' => ['label' => 'Approval Options', 'type' => 'multiselect', 'options' => 'plot_approval', 'display' => 'pills'],
            'govt_department' => ['label' => 'Govt. Project Plot', 'type' => 'text', 'max' => 150, 'placeholder' => 'Enter department name'],
        ];
    }

    /**
     * SCRUM-122 - the Residential House form. Rooms are "a count, or No"
     * (none_option, No = 0); feature groups are checkbox pills.
     */
    protected static function houseForm(): array
    {
        $pills = fn (string $label, string $options) => ['label' => $label, 'type' => 'multiselect', 'options' => $options, 'display' => 'pills'];
        $count = fn (string $label, string $placeholder) => ['label' => $label, 'type' => 'int', 'max' => 50, 'none_option' => true, 'placeholder' => $placeholder];

        return [
            'house_floors' => ['label' => 'Number of Floors', 'type' => 'text', 'max' => 40, 'placeholder' => 'Enter B+G+1'],
            'powder_rooms' => $count('Powder Room', 'No of Powder Room'),
            'laundry_areas' => $count('Laundry Area', 'No of Laundry Area'),
            'front_lawn_area' => ['label' => 'Front Lawn Area', 'type' => 'area', 'placeholder' => 'Enter Front Lawn Area'],
            'back_lawn_area' => ['label' => 'Back Lawn Area', 'type' => 'area', 'placeholder' => 'Enter Back Lawn Area'],
            'garage_parkings' => ['label' => 'Garage Parkings', 'type' => 'int', 'max' => 100, 'placeholder' => 'No of Garage Parkings'],
            'driveway_parkings' => ['label' => 'Driveway Parkings', 'type' => 'int', 'max' => 100, 'placeholder' => 'No of Driveway Parkings'],
            'underground_parkings' => ['label' => 'Underground Parkings', 'type' => 'int', 'max' => 100, 'placeholder' => 'No of Underground Parkings'],
            'street_parking' => ['label' => 'Street Parking', 'type' => 'bool'],
            'house_features' => $pills('Features', 'house_features'),
            'house_utilities' => $pills('Utilities', 'house_utilities'),
            'appliances' => $pills('Appliances Included', 'appliances'),
            'house_flooring' => $pills('Flooring', 'house_flooring'),
            'foundation_type' => $pills('Foundation Type', 'foundation_type'),
            'construction_type' => $pills('Construction Type', 'construction_type'),
            'house_style' => $pills('House Style', 'house_style'),
            'cooling' => $pills('Cooling', 'cooling'),
            'fireplace' => ['label' => 'Fireplace', 'type' => 'int', 'max' => 50, 'choices' => [1 => '1', 2 => '2', 3 => '3', 4 => '4+', 0 => 'None']],
            'heating_type' => $pills('Heating Type', 'heating_type'),
            'community_features' => $pills('Community Features', 'community_features'),
            'transfer_charges' => ['label' => 'Transfer Charges', 'type' => 'money', 'placeholder' => 'Enter Transfer Charges'],
        ];
    }

    /**
     * SCRUM-123 - the Commercial Property forms. The building's own fields
     * are shared by all four types; a Unit / Office / Apartment's own fields
     * are prefixed (unit_*, office_*, apartment_*) where the building has a
     * field of the same name, so the two never overwrite each other in
     * `details`.
     */
    protected static function commercialForm(): array
    {
        $pills = fn (string $label, string $options) => ['label' => $label, 'type' => 'multiselect', 'options' => $options, 'display' => 'pills'];
        $count = fn (string $label, string $placeholder) => ['label' => $label, 'type' => 'int', 'max' => 1000, 'placeholder' => $placeholder];
        $feet = fn (string $label, string $placeholder) => ['label' => $label, 'type' => 'length', 'max' => 10000, 'addon' => 'Feet', 'placeholder' => $placeholder];
        $text = fn (string $label, string $placeholder, int $max = 100) => ['label' => $label, 'type' => 'text', 'max' => $max, 'placeholder' => $placeholder];
        $money = fn (string $label) => ['label' => $label, 'type' => 'money', 'placeholder' => 'Enter ' . $label];

        return [
            // Building - specifications
            'front_street_width' => $feet('Front Street Width', 'Enter Front Street Width'),
            'back_street_width' => $feet('Back Street Width', 'Enter Back Street Width'),
            'building_plot_no' => $text('Building Name / Plot No', 'Enter Building Name / Plot No', 150),
            // Building - floors, parking and access
            'total_floors' => $text('Total Floors', 'e.g. B+G+1', 40),
            'commercial_floors' => $count('Commercial Floors', 'No of Commercial Floors'),
            'office_floors' => $count('Office Floors', 'No of Office Floors'),
            'apartment_floors' => $count('Apartment Floors', 'No of Apartment Floors'),
            'parking_floors' => $count('Parking Floors', 'No of Parking Floors'),
            'surface_parking' => $count('Surface Parking', 'No of Surface Parkings'),
            'visitor_parking' => $count('Visitor Parking', 'No of Visitor Parkings'),
            'lifts' => $count('Lifts', 'No of Lifts'),
            'elevators' => $count('Elevators', 'No of Elevators'),
            'staircases' => $count('Staircases', 'No of Staircases'),
            'emergency_staircases' => $count('Emergency Staircases', 'No of Emergency Staircases'),
            // Building - features
            'building_amenities' => $pills('Amenities', 'house_features'),
            'building_utilities' => $pills('Utilities', 'commercial_utilities'),
            'building_flooring' => $pills('Flooring', 'house_flooring'),
            'building_style' => $pills('Building Style', 'building_style'),
            'building_heating' => $pills('Heating Type', 'commercial_heating'),

            // Unit / Office / Apartment - details
            'unit_use' => $text('Use of Unit', 'Enter Use of Unit', 150),
            'unit_name' => $text('Unit Name / No', 'Enter Unit Name / No', 100),
            'unit_dimensions' => $text('Unit Dimensions (Feet)', 'e.g. 20 x 40', 60),
            'unit_depth' => $feet('Depth', 'Enter Depth'),
            'unit_floor_level' => $text('Floor Level', 'e.g. Ground, 1st, Mezzanine', 40),
            'unit_position' => ['label' => 'Position', 'type' => 'select', 'options' => 'unit_position'],
            'separate_entrance' => ['label' => 'Separate Entrance', 'type' => 'bool', 'display' => 'yes_no'],
            'reserved_parking' => $pills('Parking', 'reserved_parking'),
            'shutter_front' => ['label' => 'Shutter Front Type', 'type' => 'select', 'options' => 'shutter_front'],
            'total_rooms' => $count('Total Rooms', 'No of Rooms'),
            'washrooms' => $count('Washrooms', 'No of Washrooms'),
            'reception_areas' => $count('Reception Area', 'No of Reception Areas'),
            'office_kitchen' => ['label' => 'Kitchen', 'type' => 'bool', 'display' => 'yes_no'],
            'furnishing_status' => ['label' => 'Furnishing Status', 'type' => 'select', 'options' => 'furnishing_simple', 'display' => 'pills'],
            'corner_apartment' => ['label' => 'Corner Apartment', 'type' => 'bool', 'display' => 'yes_no'],
            'dressing_rooms' => $count('Dressing Rooms', 'No of Dressing Rooms'),
            'balconies' => $count('Balconies', 'No of Balconies'),
            'study_rooms' => $count('Study Rooms', 'No of Study Rooms'),
            'guest_rooms' => $count('Guest Rooms', 'No of Guest Rooms'),
            // Unit / Office / Apartment - features
            'unit_amenities' => $pills('Amenities', 'unit_amenities'),
            'unit_utilities' => $pills('Utilities', 'unit_utilities'),
            'unit_flooring' => $pills('Flooring', 'house_flooring'),
            'unit_cooling' => $pills('Cooling', 'cooling'),
            'unit_heating' => $pills('Heating Type', 'commercial_heating'),
            // Unit / Office / Apartment - price
            'service_charges' => $money('Service Charges'),
            'lease_duration' => ['label' => 'Lease Duration', 'type' => 'int', 'max' => 1000, 'placeholder' => 'Enter Lease Duration'],
            'lease_period' => ['label' => 'Lease Period', 'type' => 'select', 'options' => 'lease_period', 'display' => 'pills'],
        ];
    }

    /** SCRUM-124 - keys only the Apartment forms add (the rest reuse the Commercial ones). */
    protected static function apartmentForm(): array
    {
        $count = fn (string $label, string $placeholder) => ['label' => $label, 'type' => 'int', 'max' => 10000, 'placeholder' => $placeholder];
        $pills = fn (string $label, string $options) => ['label' => $label, 'type' => 'multiselect', 'options' => $options, 'display' => 'pills'];
        $tick = fn (string $label) => ['label' => $label, 'type' => 'bool'];

        return [
            'number_of_apartments' => $count('Number of Apartments', 'No of Apartments'),
            'passenger_lifts' => $count('Passenger Lifts', 'No of Passenger Lifts'),
            'service_lifts' => $count('Service Lifts', 'No of Service Lifts'),
            'water_facilities' => $pills('Water Facilities', 'water_facilities'),
            'apartment_other_facilities' => $pills('Other Facilities', 'apartment_other_facilities'),
            // The unit's rooms, ticked rather than counted.
            'apt_living_room' => $tick('Living Room'),
            'apt_dining_area' => $tick('Dining Area'),
            'apt_kitchen' => $tick('Kitchen'),
            'apt_dressing_room' => $tick('Dressing Room'),
            'apt_study_room' => $tick('Study Room'),
            'apt_servant_room' => $tick('Servant Room'),
            'apt_store_room' => $tick('Store Room'),
            'apt_laundry_area' => $tick('Laundry Area'),
        ];
    }

    protected static function agricultural(): array
    {
        return [
            'soil_type' => ['label' => 'Soil Type', 'type' => 'select', 'options' => 'soil_type'],
            'soil_quality' => ['label' => 'Soil Quality', 'type' => 'select', 'options' => 'quality'],
            'land_fertility' => ['label' => 'Land Fertility', 'type' => 'select', 'options' => 'quality'],
            'current_crop' => ['label' => 'Current Crop Type', 'type' => 'text', 'max' => 120],
            'crop_production' => ['label' => 'Crop Production', 'type' => 'text', 'max' => 120],
            'orchard' => ['label' => 'Orchard Available', 'type' => 'bool'],
            'number_of_trees' => ['label' => 'Number of Trees', 'type' => 'int', 'max' => 10000000],
            'irrigation_system' => ['label' => 'Irrigation System', 'type' => 'select', 'options' => 'irrigation'],
            'tube_well' => ['label' => 'Tube Well', 'type' => 'bool'],
            'canal_water' => ['label' => 'Canal Water', 'type' => 'bool'],
            'bore_water' => ['label' => 'Bore Water', 'type' => 'bool'],
            'water_source' => ['label' => 'Water Source', 'type' => 'select', 'options' => 'water_source'],
            'farmhouse' => ['label' => 'Farmhouse', 'type' => 'bool'],
            'storage_rooms' => ['label' => 'Storage Rooms', 'type' => 'bool'],
            'agricultural_equipment' => ['label' => 'Agricultural Equipment', 'type' => 'bool'],
            'worker_accommodation' => ['label' => 'Worker Accommodation', 'type' => 'bool'],
        ];
    }

    protected static function legal(): array
    {
        return [
            'ownership_status' => ['label' => 'Ownership Status', 'type' => 'select', 'options' => 'ownership_status'],
            'registry_status' => ['label' => 'Registry Status', 'type' => 'select', 'options' => 'approval_status'],
            'transfer_status' => ['label' => 'Transfer Status', 'type' => 'select', 'options' => 'approval_status'],
            'noc_status' => ['label' => 'NOC Status', 'type' => 'select', 'options' => 'approval_status'],
            'approved_map' => ['label' => 'Approved Map', 'type' => 'select', 'options' => 'approval_status'],
            'building_permission' => ['label' => 'Building Permission', 'type' => 'select', 'options' => 'approval_status'],
            'society_approval' => ['label' => 'Society Approval', 'type' => 'select', 'options' => 'approval_status'],
            'approved_building_plan' => ['label' => 'Approved Building Plan', 'type' => 'select', 'options' => 'approval_status'],
            'society_documentation' => ['label' => 'Society Documentation', 'type' => 'select', 'options' => 'approval_status'],
            'industrial_zoning' => ['label' => 'Industrial Zoning', 'type' => 'select', 'options' => 'approval_status'],
            'approved_industrial_use' => ['label' => 'Approved Industrial Use', 'type' => 'select', 'options' => 'approval_status'],
            'industrial_approval' => ['label' => 'Industrial Approval', 'type' => 'select', 'options' => 'approval_status'],
            'environmental_approval' => ['label' => 'Environmental Approval', 'type' => 'select', 'options' => 'approval_status'],
            'land_record' => ['label' => 'Land Record (Fard)', 'type' => 'select', 'options' => 'approval_status'],
            'mutation_status' => ['label' => 'Mutation (Intiqal) Status', 'type' => 'select', 'options' => 'approval_status'],
            'agricultural_approval' => ['label' => 'Agricultural Approval', 'type' => 'select', 'options' => 'approval_status'],
        ];
    }

    protected static function financial(): array
    {
        return [
            'annual_property_tax' => ['label' => 'Annual Property Tax', 'type' => 'money'],
            'maintenance_charges' => ['label' => 'Monthly Maintenance Charges', 'type' => 'money'],
            'rental_income' => ['label' => 'Monthly Rental Income', 'type' => 'money'],
            'security_deposit' => ['label' => 'Security Deposit', 'type' => 'money'],
        ];
    }

    /** "Common details (all categories)" from the ticket that have no column yet. */
    protected static function listing(): array
    {
        return [
            'highlights' => ['label' => 'Highlights', 'type' => 'textarea', 'max' => 1000],
            'postal_code' => ['label' => 'Postal Code', 'type' => 'text', 'max' => 20],
            'available_from' => ['label' => 'Available From', 'type' => 'date'],
            'video_url' => ['label' => 'Video Link', 'type' => 'url', 'max' => 500],
            'virtual_tour_url' => ['label' => 'Virtual Tour Link', 'type' => 'url', 'max' => 500],
            'viewing_options' => ['label' => 'Viewing', 'type' => 'multiselect', 'options' => 'viewing'],
            'viewing_schedule' => ['label' => 'Viewing Schedule', 'type' => 'text', 'max' => 255],
        ];
    }
}
