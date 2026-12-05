<?php

namespace Database\Seeders;

use Botble\RealEstate\Models\Account;
use Botble\RealEstate\Models\Category;
use Botble\RealEstate\Models\Member;
use Botble\RealEstate\Models\Property;
use Botble\RealEstate\Supports\PropertyAttributes\PropertySchema;
use Botble\Slug\Models\Slug;
use Botble\Slug\Repositories\Interfaces\SlugInterface;
use Botble\Slug\Services\SlugService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use SlugHelper;

/**
 * SCRUM-116 sample data: one approved, live listing per property category
 * with its per-type details filled in, so every category has at least one
 * listing showing the new detail fields (existing listings pre-date them).
 *
 * Owner: member "Ehsan Elahi"; author: the agent account with the same email
 * (falls back to the first agent). Looked up by name/email, not id, so it
 * works on any environment. Location and currency are borrowed from an
 * existing listing / the default currency for the same reason.
 *
 * Re-runnable: a listing whose title already exists for that member is skipped.
 *   php artisan db:seed --class='Database\Seeders\Scrum116TestPropertiesSeeder'
 *
 * Requires the 2026_12_05_120000 migration (category codes). Areas are in sq ft.
 */
class Scrum116TestPropertiesSeeder extends Seeder
{
    protected const MEMBER_NAME = 'Ehsan Elahi';

    public function run()
    {
        $member = Member::where('full_name', self::MEMBER_NAME)->orderBy('id')->first();

        if (! $member) {
            $this->command->error('Member "' . self::MEMBER_NAME . '" not found - nothing seeded.');

            return;
        }

        $agent = Account::where('email', $member->email)->first() ?: Account::orderBy('id')->first();

        if (! $agent) {
            $this->command->error('No agent account found to author the listings - nothing seeded.');

            return;
        }

        if (! Category::whereNotNull('code')->exists()) {
            $this->command->error('Categories have no codes yet - run the SCRUM-116 migration first.');

            return;
        }

        $place = $this->place($member->id);
        $currencyId = DB::table('re_currencies')->where('is_default', 1)->value('id')
            ?: DB::table('re_currencies')->orderBy('id')->value('id');
        $images = $this->images();
        $slugService = new SlugService(app(SlugInterface::class));

        $this->command->line("Member #{$member->id} {$member->full_name}, agent #{$agent->id} {$agent->email}");

        foreach ($this->listings() as $index => $listing) {
            $category = Category::where('code', $listing['code'])->first();

            if (! $category) {
                $this->command->warn("No category with code {$listing['code']} - skipped.");
                continue;
            }

            if (Property::where('name', $listing['name'])->where('member_id', $member->id)->exists()) {
                $this->command->line("Exists, skipped: {$listing['name']}");
                continue;
            }

            $property = new Property();
            $property->forceFill([
                'name' => $listing['name'],
                'description' => $listing['description'],
                'content' => $listing['description'],
                'type' => $listing['type'],
                'status' => $listing['type'] === 'rent' ? 'renting' : 'selling',
                'period' => 'month',
                'price' => $listing['price'],
                'price_unit' => $listing['type'] === 'rent' ? '/month' : null,
                'currency_id' => $currencyId,
                'category_id' => $category->id,
                'industry_type' => $listing['industry_type'] ?? null,
                'square' => $listing['square'],
                'number_bedroom' => $listing['bedrooms'] ?? 0,
                'number_bathroom' => $listing['bathrooms'] ?? 0,
                'number_floor' => $listing['floors'] ?? 0,
                'built_in' => $listing['built_in'] ?? null,
                'details' => PropertySchema::sanitize($listing['code'], $listing['details'], 'ft2') ?: null,
                'images' => json_encode(array_values(array_unique(array_slice(array_merge(array_slice($images, $index * 3), $images), 0, 4)))),
                'documents' => '[]',
                'project_id' => 0,
                'country_id' => $place->country_id,
                'state_id' => $place->state_id,
                'city_id' => $place->city_id,
                'city_area_id' => $place->city_area_id,
                'location' => $place->location ?: $listing['location'],
                // Spread the pins out a little so they don't sit on top of each other.
                'latitude' => $place->latitude ? $place->latitude + $index * 0.004 : null,
                'longitude' => $place->longitude ? $place->longitude + $index * 0.003 : null,
                'author_id' => $agent->id,
                'author_type' => Account::class,
                'member_id' => $member->id,
                'moderation_status' => 'approved',
                'submission_status' => 'submitted',
                'wizard_role' => 'member',
                'wizard_step' => 5,
                'verified' => 1,
                'verified_by_admin' => 1,
                'is_featured' => 0,
                'is_deleted' => 0,
                'auto_renew' => 0,
                'never_expired' => 0,
                'date_published' => now(),
                'expire_date' => now()->addMonths(3),
                'contract_finalized_at' => now(),
                'last_wizard_activity_at' => now(),
            ]);
            $property->save();

            // Deleted properties leave their slug rows behind; if this id was
            // used before, those stale rows would hijack the new listing's URL.
            Slug::where('reference_type', Property::class)->where('reference_id', $property->id)->delete();

            Slug::create([
                'key' => $slugService->create($listing['name'], 0, Property::class),
                'reference_type' => Property::class,
                'reference_id' => $property->id,
                'prefix' => SlugHelper::getPrefix(Property::class),
            ]);

            $this->command->info("Created #{$property->id} [{$listing['code']}] {$listing['name']}");
        }
    }

    /** Location fields copied from the member's latest listing (else any listing) that has a full location. */
    protected function place(int $memberId): object
    {
        $columns = ['country_id', 'state_id', 'city_id', 'city_area_id', 'location', 'latitude', 'longitude'];
        $query = fn () => DB::table('re_properties')
            ->whereNotNull('city_id')->where('city_id', '>', 0)
            ->whereNotNull('latitude')
            ->orderByDesc('id');

        return $query()->where('member_id', $memberId)->first($columns)
            ?: $query()->first($columns)
            ?: (object) array_fill_keys($columns, null);
    }

    /** Gallery photos already on disk from existing listings. */
    protected function images(): array
    {
        $images = [];

        foreach (DB::table('re_properties')->whereNotNull('images')->pluck('images') as $json) {
            foreach ((array) json_decode($json, true) as $image) {
                if (is_string($image) && is_file(public_path('storage/' . $image))) {
                    $images[$image] = $image;
                }
            }
        }

        return array_values($images);
    }

    protected function listings(): array
    {
        return [
            [
                'code' => 'COMMERCIAL_BUILDING', 'type' => 'sale', 'price' => 185000000,
                'name' => '8-Storey Commercial Plaza on Main Boulevard',
                'description' => 'Fully tenanted 8-storey commercial plaza on the main boulevard with lifts, backup power and dedicated parking.',
                'location' => 'Main Boulevard, Darya Khan, Pakistan',
                'square' => 36000, 'floors' => 8, 'bathrooms' => 16, 'built_in' => '2016',
                'details' => [
                    'building_name' => 'Elahi Trade Centre', 'building_type' => 'commercial_plaza', 'construction_status' => 'ready',
                    'total_land_area' => 9000, 'total_units' => 40, 'available_units' => 6, 'condition' => 'excellent',
                    'structure_type' => 'rcc', 'ceiling_height' => 11, 'floor_number' => 0,
                    'lift' => true, 'reception_area' => true, 'lobby' => true, 'fire_safety' => true, 'cctv' => true,
                    'security_guards' => true, 'generator' => true, 'solar_system' => true, 'air_conditioning' => true, 'internet' => true,
                    'parking_spaces' => 60, 'water_supply' => true, 'electricity' => true, 'gas' => true, 'sewerage' => true,
                    'maintenance_facilities' => true, 'loading_area' => true,
                    'annual_property_tax' => 450000, 'maintenance_charges' => 250000, 'rental_income' => 2800000, 'security_deposit' => 0,
                    'road_width' => 100, 'postal_code' => '30170',
                    'highlights' => 'Fully tenanted with blue-chip tenants. 10% annual rental escalation.',
                    'viewing_options' => ['appointment'], 'viewing_schedule' => 'Mon-Sat, 10am-5pm',
                ],
            ],
            [
                'code' => 'FACTORY', 'type' => 'sale', 'price' => 320000000,
                'name' => 'Running Textile Factory with Machinery',
                'description' => 'Operational textile weaving unit with installed looms, three-phase supply and loading docks.',
                'location' => 'Industrial Area, Darya Khan, Pakistan',
                'square' => 90000, 'floors' => 2, 'bathrooms' => 12, 'built_in' => '2012',
                'details' => [
                    'factory_name' => 'Elahi Weaving Mills', 'factory_type' => 'textile', 'construction_status' => 'ready',
                    'covered_area' => 70000, 'land_area' => 112500, 'production_area' => 55000, 'office_area' => 4000,
                    'condition' => 'good', 'ceiling_height' => 24,
                    'production_capacity' => '120,000 metres of fabric / month', 'machinery_available' => true, 'number_of_machines' => 96,
                    'power_load' => 1200, 'three_phase_electricity' => true, 'gas' => true, 'water_supply' => true,
                    'ventilation_system' => true, 'exhaust_system' => true, 'crane_hoist' => true, 'loading_docks' => true, 'storage_area' => 15000,
                    'office_rooms' => 8, 'staff_rooms' => 4, 'fire_safety' => true, 'cctv' => true, 'security_system' => true,
                    'generator' => true, 'parking_spaces' => 25,
                    'waste_management' => true, 'drainage_system' => true, 'wastewater_treatment' => true, 'industrial_safety_system' => true,
                ],
            ],
            [
                'code' => 'INDUSTRIAL', 'type' => 'rent', 'price' => 1500000, 'industry_type' => 'Logistics & Supply Chain',
                'name' => 'Warehouse with Truck Access for Rent',
                'description' => 'Large covered warehouse in the industrial estate with truck access, high ceilings and heavy floor load.',
                'location' => 'Industrial Estate Road, Darya Khan, Pakistan',
                'square' => 60000, 'floors' => 1, 'bathrooms' => 6, 'built_in' => '2019',
                'details' => [
                    'property_name' => 'Block C Logistics Hub', 'industrial_property_type' => 'warehouse', 'construction_status' => 'ready',
                    'covered_area' => 52000, 'land_area' => 67500, 'condition' => 'excellent',
                    'industrial_zone' => 'Zone B', 'industrial_estate' => 'Darya Khan Industrial Estate',
                    'ceiling_height' => 32, 'floor_load_capacity' => 5000,
                    'power_load' => 400, 'three_phase_electricity' => true, 'gas' => true, 'water_supply' => true,
                    'storage_area' => 48000, 'loading_area' => true, 'truck_access' => true, 'crane_hoist' => true, 'ventilation_system' => true,
                    'office_area' => 2500, 'parking_spaces' => 15, 'generator' => true, 'fire_safety' => true, 'security_system' => true, 'cctv' => true,
                    'industrial_zoning' => 'available', 'approved_industrial_use' => 'available', 'noc_status' => 'available',
                    'environmental_approval' => 'in_process',
                ],
            ],
            [
                'code' => 'OFFICE', 'type' => 'rent', 'price' => 350000,
                'name' => 'Furnished Corporate Office Floor',
                'description' => 'Fully furnished corporate office floor with cabins, workstations and a conference room, ready to move in.',
                'location' => 'Elahi Trade Centre, Darya Khan, Pakistan',
                'square' => 4500, 'bathrooms' => 4,
                'details' => [
                    'office_type' => 'corporate_floor', 'construction_status' => 'ready',
                    'floor_number' => 5, 'building_name' => 'Elahi Trade Centre', 'total_building_floors' => 8,
                    'cabins' => 6, 'rooms' => 8, 'meeting_rooms' => 2, 'conference_rooms' => 1, 'workstations' => 40,
                    'reception_area' => true, 'waiting_area' => true,
                    'furnishing' => 'furnished', 'air_conditioning' => true, 'internet' => true, 'server_room' => true,
                    'kitchen_pantry' => true, 'attached_washrooms' => true, 'lighting_system' => true,
                    'lift' => true, 'generator' => true, 'cctv' => true, 'security_guards' => true, 'fire_safety' => true,
                    'parking_spaces' => 10, 'maintenance_charges' => 45000,
                    'available_from' => now()->addDays(14)->toDateString(), 'viewing_options' => ['appointment', 'virtual'],
                ],
            ],
            [
                'code' => 'SHOP', 'type' => 'sale', 'price' => 38000000,
                'name' => 'Ground Floor Corner Shop on Main Road',
                'description' => 'Ground-floor corner shop with glass front and mezzanine, facing the main road in a busy market.',
                'location' => 'Main Bazaar, Darya Khan, Pakistan',
                'square' => 450, 'bathrooms' => 1, 'built_in' => '2021',
                'details' => [
                    'shop_type' => 'retail', 'construction_status' => 'ready',
                    'front_width' => 18, 'shop_depth' => 25, 'floor_number' => 0, 'building_name' => 'Al-Noor Market',
                    'shop_number' => 'G-04', 'ceiling_height' => 14, 'mezzanine_area' => 200,
                    'glass_front' => true, 'shutter' => true, 'display_window' => true, 'signboard' => true,
                    'attached_washrooms' => true, 'power_load' => 15, 'water_supply' => true, 'air_conditioning' => true,
                    'cctv' => true, 'security_guards' => true, 'fire_safety' => true, 'main_road_facing' => true,
                ],
            ],
            [
                'code' => 'FLAT', 'type' => 'rent', 'price' => 85000,
                'name' => '3 Bed Apartment with Balcony',
                'description' => 'Bright 3 bedroom apartment on the 4th floor with balcony, lift, backup power and covered parking.',
                'location' => 'Canal View Apartments, Darya Khan, Pakistan',
                'square' => 1650, 'bedrooms' => 3, 'bathrooms' => 3, 'floors' => 1, 'built_in' => '2022',
                'details' => [
                    'flat_type' => 'apartment', 'construction_status' => 'ready',
                    'kitchens' => 1, 'living_rooms' => 1, 'dining_rooms' => 1, 'drawing_rooms' => 1, 'store_rooms' => 1,
                    'floor_number' => 4, 'total_building_floors' => 10, 'flat_number' => '4-B', 'building_name' => 'Canal View Apartments',
                    'condition' => 'excellent',
                    'furnishing' => 'semi_furnished', 'built_in_wardrobes' => true, 'air_conditioning' => true,
                    'flooring_type' => 'porcelain', 'ceiling_type' => 'false_ceiling', 'windows_type' => 'upvc',
                    'balcony' => true, 'laundry_area' => true,
                    'lift' => true, 'generator' => true, 'cctv' => true, 'security_guards' => true, 'fire_safety' => true,
                    'reception_area' => true, 'lobby' => true,
                    'parking_spaces' => 1, 'water_supply' => true, 'electricity' => true, 'gas' => true, 'sewerage' => true,
                    'internet' => true, 'gym' => true, 'play_area' => true, 'maintenance_charges' => 8000,
                    'available_from' => now()->addDays(7)->toDateString(),
                ],
            ],
            [
                'code' => 'HOUSE', 'type' => 'sale', 'price' => 52000000,
                'name' => '10 Marla Double Storey House',
                'description' => 'Newly renovated 10 marla double storey house with front lawn, car porch and servant quarter.',
                'location' => 'Model Town, Darya Khan, Pakistan',
                'square' => 3600, 'bedrooms' => 5, 'bathrooms' => 6, 'floors' => 2, 'built_in' => '2015',
                'details' => [
                    'house_type' => 'double_storey', 'construction_status' => 'ready',
                    'kitchens' => 2, 'tv_lounges' => 2, 'drawing_rooms' => 1, 'dining_rooms' => 1, 'store_rooms' => 1,
                    'servant_quarters' => 1, 'plot_area' => 2250, 'renovation_year' => 2024, 'condition' => 'excellent',
                    'furnishing' => 'unfurnished', 'built_in_wardrobes' => true, 'flooring_type' => 'marble',
                    'ceiling_type' => 'false_ceiling', 'air_conditioning' => true, 'windows_type' => 'aluminium',
                    'kitchen_type' => 'modular', 'laundry_area' => true,
                    'front_lawn' => true, 'car_porch' => true, 'terrace' => true, 'roof_access' => true,
                    'boundary_wall' => true, 'main_gate' => true, 'facing_direction' => 'north',
                    'electricity' => true, 'gas' => true, 'water_supply' => true, 'sewerage' => true, 'internet' => true, 'solar_system' => true,
                    'cctv' => true, 'security_system' => true, 'parking_spaces' => 2, 'servant_entrance' => true,
                    'postal_code' => '30170', 'highlights' => 'Corner house, park facing, 2 minutes from the main boulevard.',
                    'viewing_options' => ['open_house', 'appointment'], 'viewing_schedule' => 'Open house every Sunday 11am-2pm',
                ],
            ],
            [
                'code' => 'COMMERCIAL_PLOT', 'type' => 'sale', 'price' => 65000000,
                'name' => '1 Kanal Commercial Plot on Boulevard',
                'description' => 'Corner commercial plot on the main boulevard, approved for a plaza, possession available.',
                'location' => 'Commercial Zone, Darya Khan, Pakistan',
                'square' => 4500,
                'details' => [
                    'plot_type' => 'plaza_plot',
                    'plot_number' => 'C-12', 'block_number' => 'C', 'plot_length' => 90, 'plot_width' => 50, 'plot_shape' => 'rectangular',
                    'front_width' => 50, 'road_width' => 100, 'corner_plot' => true, 'main_road_facing' => true, 'facing_direction' => 'east',
                    'land_type' => 'Commercial', 'commercial_zoning' => 'C-2 Commercial', 'approved_usage' => 'Plaza / Offices',
                    'development_status' => 'developed', 'possession_status' => 'available', 'boundary_wall' => true, 'land_condition' => 'levelled',
                    'electricity' => true, 'gas' => true, 'water_supply' => true, 'sewerage' => true,
                    'ownership_status' => 'freehold', 'registry_status' => 'available', 'noc_status' => 'available',
                    'approved_map' => 'available', 'building_permission' => 'in_process', 'annual_property_tax' => 60000,
                ],
            ],
            [
                'code' => 'INDUSTRIAL_PLOT', 'type' => 'sale', 'price' => 90000000,
                'name' => '4 Kanal Industrial Plot in Industrial Estate',
                'description' => 'Developed industrial plot with heavy vehicle access, three-phase power and gas connection available.',
                'location' => 'Darya Khan Industrial Estate, Pakistan',
                'square' => 18000,
                'details' => [
                    'plot_number' => 'I-48', 'industrial_zone' => 'Zone A', 'industrial_estate' => 'Darya Khan Industrial Estate',
                    'plot_length' => 180, 'plot_width' => 100, 'front_width' => 100, 'road_width' => 80, 'plot_shape' => 'rectangular',
                    'permitted_industrial_use' => 'Light & medium manufacturing', 'industrial_category' => 'Category B',
                    'development_status' => 'developed', 'possession_status' => 'available',
                    'truck_access' => true, 'heavy_vehicle_access' => true, 'loading_area' => true, 'boundary_wall' => true,
                    'electricity' => true, 'power_load' => 500, 'three_phase_electricity' => true, 'gas' => true,
                    'water_supply' => true, 'drainage_system' => true, 'sewerage' => true,
                    'ownership_status' => 'leasehold', 'registry_status' => 'available', 'noc_status' => 'available',
                    'industrial_approval' => 'available', 'environmental_approval' => 'in_process', 'annual_property_tax' => 80000,
                ],
            ],
            [
                'code' => 'AGRICULTURAL_PLOT', 'type' => 'sale', 'price' => 48000000,
                'name' => '25 Acre Irrigated Farmland with Tube Well',
                'description' => 'Fertile canal-irrigated farmland with tube well, farmhouse and a mango orchard on part of the land.',
                'location' => 'Chak 12, Darya Khan, Pakistan',
                'square' => 1089000,
                'details' => [
                    'agri_land_type' => 'irrigated', 'plot_length' => 1650, 'plot_width' => 660, 'total_acres' => 25,
                    'plot_shape' => 'rectangular', 'land_condition' => 'levelled',
                    'soil_type' => 'loam', 'soil_quality' => 'excellent', 'land_fertility' => 'excellent',
                    'current_crop' => 'Wheat', 'crop_production' => '40 maunds / acre', 'orchard' => true, 'number_of_trees' => 450,
                    'irrigation_system' => 'canal', 'tube_well' => true, 'canal_water' => true, 'water_source' => 'mixed',
                    'electricity' => true, 'water_supply' => true, 'access_road' => true, 'fencing' => true, 'farmhouse' => true,
                    'storage_rooms' => true, 'agricultural_equipment' => true, 'worker_accommodation' => true,
                    'ownership_status' => 'freehold', 'registry_status' => 'available', 'land_record' => 'available',
                    'mutation_status' => 'available', 'agricultural_approval' => 'not_available', 'annual_property_tax' => 25000,
                ],
            ],
            [
                'code' => 'RESIDENTIAL_PLOT', 'type' => 'sale', 'price' => 14500000,
                'name' => '10 Marla Park Facing Residential Plot',
                'description' => 'Park-facing 10 marla residential plot in a developed society, possession available, all dues clear.',
                'location' => 'Green City Housing Society, Darya Khan, Pakistan',
                'square' => 2250,
                'details' => [
                    'plot_number' => '214', 'block_number' => 'B', 'society_name' => 'Green City Housing Society',
                    'plot_length' => 65, 'plot_width' => 35, 'plot_shape' => 'rectangular', 'front_width' => 35, 'road_width' => 40,
                    'park_facing' => true, 'facing_direction' => 'south', 'boundary_wall' => true, 'land_condition' => 'levelled',
                    'development_status' => 'developed', 'possession_status' => 'available', 'society_approval' => 'available',
                    'approved_building_plan' => 'not_available', 'allowed_floors' => 3, 'covered_area_permission' => 3600,
                    'construction_restrictions' => 'Max 3 storeys; 5 ft front setback.',
                    'electricity' => true, 'gas' => true, 'water_supply' => true, 'sewerage' => true, 'internet' => true,
                    'ownership_status' => 'freehold', 'registry_status' => 'available', 'transfer_status' => 'available',
                    'noc_status' => 'available', 'society_documentation' => 'available', 'annual_property_tax' => 12000,
                ],
            ],
        ];
    }
}
