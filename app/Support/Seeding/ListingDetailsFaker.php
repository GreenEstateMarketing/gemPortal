<?php

namespace App\Support\Seeding;

use Botble\RealEstate\Supports\PropertyAttributes\PropertySchema;

/**
 * Realistic `details` (SCRUM-116 schema) for a seeded listing: every field
 * the listing's type collects, filled in plausibly and cleaned by the same
 * PropertySchema::sanitize() the wizard uses. Shared by the local seeding
 * commands (properties:seed-market, properties:seed-catalog).
 *
 * $listing is PakistanListingFactory::makeListing() / makeForCode() output,
 * $city / $area come from PakistanListingFactory::ensureLocations().
 */
class ListingDetailsFaker
{
    public const BUILDING_NAMES = [
        'Grand Square', 'City Centre', 'Trade Tower', 'Business Hub', 'Galaxy Mall', 'Emporium Plaza', 'Royal Arcade',
        'Mega Mall', 'Centaurus Plaza', 'Crystal Mall', 'Al-Fatah Centre', 'Hafeez Centre', 'Liberty Plaza',
        'Skyline Heights', 'Pearl Residency', 'Green Avenue Towers', 'Emaar Heights', 'Marina Apartments',
    ];

    public const SOCIETY_NAMES = [
        'Bahria Town', 'DHA', 'Park View City', 'Lake City', 'Citi Housing', 'Wapda Town', 'Gulberg Residencia',
        'Al-Kabir Town', 'Etihad Town', 'Capital Smart City', 'Faisal Town', 'Model City',
    ];

    public const LAST_NAMES = [
        'Khan', 'Malik', 'Butt', 'Chaudhry', 'Sheikh', 'Qureshi', 'Siddiqui', 'Mirza', 'Raza', 'Hussain', 'Iqbal', 'Javed',
    ];

    public function __construct(protected PakistanListingFactory $factory)
    {
    }

    /** Realistic `details` for the listing's type, including the typed location (loc_*). */
    public function details(array $listing, array $city, array $area, ?string $province = null): array
    {
        $code = $listing['code'];
        $square = max(100.0, (float) $listing['square']);
        $raw = [];

        foreach (PropertySchema::inputFields($code) as $key => $definition) {
            $value = $this->value($key, $definition, $code, $square, $listing, $city, $area, $raw, $province);

            if ($value !== null) {
                $raw[$key] = $value;
            }
        }

        // Keep the details consistent with what the title promises.
        $name = $listing['name'];
        if (stripos($name, 'Corner') !== false) {
            $raw['corner_plot'] = true;
            $raw['plot_position'] = ['corner'];
        }
        if (stripos($name, 'Park Facing') !== false) {
            $raw['park_facing'] = true;
            $raw['plot_position'] = array_values(array_unique(array_merge((array) ($raw['plot_position'] ?? []), ['park_front'])));
        }

        return PropertySchema::sanitize($code, $raw, 'ft2');
    }

    protected function chance(int $percent): bool
    {
        return mt_rand(1, 100) <= $percent;
    }

    protected function randomOption(array $definition): ?string
    {
        $options = array_keys(PropertySchema::options($definition));

        return $options ? $options[array_rand($options)] : null;
    }

    /** 1-$max distinct options of a multi-select. */
    protected function someOptions(array $definition, int $max = 3): ?array
    {
        $options = array_keys(PropertySchema::options($definition));
        if (! $options) {
            return null;
        }

        $keys = (array) array_rand($options, min(count($options), mt_rand(1, $max)));

        return array_values(array_map(fn ($k) => $options[$k], $keys));
    }

    protected function value(string $key, array $definition, string $code, float $square, array $listing, array $city, array $area, array $raw, ?string $province)
    {
        $isPlot = str_ends_with($code, '_PLOT');
        $isRent = $listing['type'] === 'rent';
        $f = $this->factory;
        $width = sqrt($square / 2);

        switch ($key) {
            // ---- typed location (SCRUM-119) -------------------------------
            case 'loc_country':
                return 'Pakistan';
            case 'loc_province':
                return $province;
            case 'loc_district':
                return $city['name'];
            case 'loc_city':
                return $city['name'];
            case 'loc_project':
                return $area['name'];
            case 'loc_sector':
                if (! $this->chance(70)) {
                    return null;
                }

                return $f->pick([
                    'Block ' . $f->pick(['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'J', 'K']),
                    'Sector ' . $f->pick(['A', 'B', 'C', 'D', 'E', 'F']) . '-' . mt_rand(1, 9),
                    'Phase ' . mt_rand(1, 8),
                ]);
            case 'loc_sub_sector':
                return $this->chance(25) ? 'Sub Block ' . mt_rand(1, 9) : null;
            case 'loc_street':
                return $this->chance(65) ? 'Street ' . mt_rand(1, 60) : null;

            // ---- text -----------------------------------------------------
            case 'society_name':
                return $this->chance(50) ? $area['name'] : $f->pick(self::SOCIETY_NAMES) . ' ' . $city['name'];
            case 'building_name':
            case 'property_name':
                return $f->pick(self::BUILDING_NAMES);
            case 'building_plot_no':
                return $f->pick(self::BUILDING_NAMES) . ', Plot ' . mt_rand(1, 400);
            case 'unit_name':
                $kind = match ($code) {
                    'OFFICE' => 'Office',
                    'COMMERCIAL_UNIT' => $f->pick(['Shop', 'Unit']),
                    default => $f->pick(['Flat', 'Apartment']),
                };

                return $kind . ' ' . $f->pick(['A', 'B', 'C', 'G']) . '-' . mt_rand(1, 40) . mt_rand(0, 9);
            case 'unit_use':
                return $code === 'OFFICE'
                    ? $f->pick(['Corporate Office', 'Software House', 'Consultancy', 'Clinic', 'Call Centre'])
                    : $f->pick(['Retail Shop', 'Restaurant', 'Showroom', 'Pharmacy', 'Bank Branch', 'Salon']);
            case 'unit_floor_level':
                return $f->pick(['Ground', 'Mezzanine', '1st', '2nd', '3rd', '4th', '5th', '6th', '8th', '10th']);
            case 'unit_dimensions':
            case 'plot_dimensions':
                $w = max(10, (int) round($width / 5) * 5);

                return $w . ' x ' . max($w, (int) round($square / $w / 5) * 5);
            case 'total_floors':
                return $listing['floors'] ? 'B+G+' . max(1, $listing['floors'] - 1) : 'G+' . mt_rand(2, 10);
            case 'house_floors':
                return ($listing['floors'] ?? 1) > 1 ? 'G+1' : 'G';
            case 'floors_allowed':
                return $f->pick(['G+1', 'G+2', 'B+G+2', 'B+G+4', 'G+5', 'B+G+10']);
            case 'far':
                return '1:' . mt_rand(2, 8);
            case 'govt_department':
                return null;
            case 'plot_number':
            case 'shop_number':
            case 'flat_number':
                return (string) mt_rand(1, 950);
            case 'block_number':
                return $f->pick(['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'J', 'K']);
            case 'industrial_zone':
                return $f->pick(['Industrial Zone', 'Export Processing Zone', 'Special Economic Zone']) . ' ' . $city['name'];
            case 'industrial_estate':
                return $city['name'] . ' ' . $f->pick(['Industrial Estate', 'Small Industrial Estate', 'Industrial Area']);
            case 'factory_name':
                return $f->pick(self::LAST_NAMES) . ' ' . $f->pick(['Textiles', 'Industries', 'Foods', 'Steel', 'Plastics', 'Engineering']);
            case 'commercial_zoning':
                return $f->pick(['Commercial', 'Mixed Use', 'Retail', 'Office Use']);
            case 'production_capacity':
                return mt_rand(5, 500) * 100 . ' units/day';
            case 'viewing_schedule':
                return $f->pick(['Mon-Sat, 10am-6pm', 'Weekends only', 'Anytime with prior notice', 'Weekdays after 4pm']);
            case 'postal_code':
                return (string) mt_rand(10000, 99999);
            case 'current_crop':
                return $f->pick(['Wheat', 'Cotton', 'Rice', 'Sugarcane', 'Maize', 'Citrus']);
            case 'available_from':
                return now()->addDays(mt_rand(0, 90))->toDateString();
            case 'lease_duration':
                return $isRent ? mt_rand(1, 5) : null;
        }

        switch ($definition['type']) {
            case 'bool':
                $percent = match ($key) {
                    'corner_plot' => 25,
                    'park_facing' => 20,
                    'main_road_facing', 'mall_facing' => 30,
                    'basement', 'swimming_pool' => 25,
                    'lift' => ($listing['floors'] ?? 0) > 2 ? 70 : 15,
                    'caa_required' => 20,
                    'electricity', 'water_supply', 'gas', 'access_road', 'sewerage' => 85,
                    default => 55,
                };

                return $this->chance($percent) ? true : null;

            case 'select':
                if (! empty($definition['choices'])) {
                    $choices = array_keys($definition['choices']);

                    return $choices[array_rand($choices)];
                }

                return match ($key) {
                    'development_status' => $this->chance(60) ? 'developed' : $this->randomOption($definition),
                    'construction_status' => $this->chance(70) ? 'ready' : $this->randomOption($definition),
                    'lease_period' => $isRent ? $f->pick(['months', 'years']) : null,
                    default => $this->randomOption($definition),
                };

            case 'int':
                if (! empty($definition['choices'])) {
                    $choices = array_keys($definition['choices']);

                    return $choices[array_rand($choices)];
                }

                return match ($key) {
                    'number_of_apartments' => mt_rand(8, 120),
                    'commercial_floors', 'office_floors', 'apartment_floors' => mt_rand(0, max(1, (int) ($listing['floors'] ?? 3))),
                    'parking_floors' => mt_rand(0, 3),
                    'surface_parking', 'visitor_parking' => mt_rand(0, 40),
                    'lifts', 'elevators', 'passenger_lifts' => mt_rand(1, 6),
                    'service_lifts' => mt_rand(0, 2),
                    'staircases' => mt_rand(1, 4),
                    'emergency_staircases' => mt_rand(0, 2),
                    'floor_number' => mt_rand(0, 15),
                    'total_building_floors' => max((int) ($raw['floor_number'] ?? 0) + 1, mt_rand(3, 20)),
                    'parking_spaces' => $code === 'HOUSE' ? mt_rand(1, 4) : mt_rand(0, 40),
                    'garage_parkings', 'driveway_parkings' => mt_rand(0, 2),
                    'underground_parkings' => $this->chance(20) ? mt_rand(1, 4) : 0,
                    'total_rooms' => mt_rand(2, 15),
                    'washrooms' => mt_rand(1, 6),
                    'cabins' => mt_rand(0, 12),
                    'meeting_rooms' => mt_rand(0, 5),
                    'reception_areas' => mt_rand(0, 2),
                    'kitchens' => mt_rand(1, 2),
                    'number_of_trees' => ! empty($raw['orchard']) ? mt_rand(50, 800) : null,
                    default => mt_rand(0, 3),
                };

            case 'area':
                return match ($key) {
                    'covered_area' => round($square * $f->between(0.55, 0.9)),
                    'plot_area' => round($square * $f->between(1.4, 3.0)), // a unit's building plot
                    'land_area', 'total_land_area' => round($square * $f->between(0.4, 1.6)),
                    'front_lawn_area', 'back_lawn_area' => $this->chance(50) ? round($square * $f->between(0.05, 0.15)) : null,
                    default => $this->chance(40) ? round($square * $f->between(0.05, 0.2)) : null,
                };

            case 'length':
                return match ($key) {
                    'street_width', 'front_street_width' => $f->pick([20, 25, 30, 35, 40, 50, 60, 80, 100]),
                    'back_street_width' => $this->chance(60) ? $f->pick([15, 20, 25, 30, 40]) : null,
                    'building_height' => mt_rand(3, 15) * 11,
                    'setback_front', 'setback_back' => mt_rand(3, 20),
                    'setback_side_1', 'setback_side_2' => $this->chance(60) ? mt_rand(3, 10) : null,
                    'front_width' => mt_rand(10, 40),
                    'unit_depth', 'shop_depth' => mt_rand(15, 60),
                    'ceiling_height' => mt_rand(9, 16),
                    'plot_width' => round($width),
                    'plot_length' => round($width * 2),
                    'road_width' => mt_rand(2, 12) * 10,
                    default => null,
                };

            case 'decimal':
                return match ($key) {
                    'ground_coverage' => mt_rand(40, 80),
                    'power_load' => mt_rand(10, 500),
                    'total_acres' => round($square / 43560, 2),
                    default => null,
                };

            case 'money':
                $price = (float) $listing['price'];
                $saleValue = $isRent ? $price * 220 : $price;

                return match ($key) {
                    'annual_property_tax' => round(max(5000, $saleValue * $f->between(0.0005, 0.002)), -3),
                    'maintenance_charges' => $isPlot ? null : mt_rand(3, 60) * 1000,
                    'service_charges' => mt_rand(2, 30) * 1000,
                    'transfer_charges' => $isRent ? null : round(max(10000, $saleValue * $f->between(0.01, 0.03)), -3),
                    'security_deposit' => $isRent ? $price * mt_rand(1, 3) : null,
                    default => null,
                };

            case 'year':
                return $key === 'renovation_year' && $this->chance(30) ? mt_rand(2015, 2026) : null;

            case 'multiselect':
                return $this->someOptions($definition, 3);
        }

        return null; // url / textarea / anything else: left empty
    }
}
