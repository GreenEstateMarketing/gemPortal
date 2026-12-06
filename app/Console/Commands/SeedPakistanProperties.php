<?php

namespace App\Console\Commands;

use Botble\RealEstate\Models\Account;
use Botble\RealEstate\Models\Member;
use Botble\RealEstate\Models\Property;
use Botble\Slug\Models\Slug;
use Botble\Slug\Repositories\Interfaces\SlugInterface;
use Botble\Slug\Services\SlugService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SlugHelper;

/**
 * Fills the local database with realistic listings spread across Pakistan's
 * main cities (and their neighbourhoods), so /properties, its pagination
 * and the clustered map can be exercised with a realistic amount of data.
 *
 * Missing provinces, cities and neighbourhoods are created first (looked up
 * by name, so re-running never duplicates them). Every created property id
 * is recorded in storage/app/seeded/pakistan-properties.json - outside the
 * listing data itself - so the batch can be removed again with --remove.
 *
 *   php artisan properties:seed-pakistan            (1000 listings)
 *   php artisan properties:seed-pakistan --count=200
 *   php artisan properties:seed-pakistan --remove   (deletes the recorded listings)
 *
 * Refuses to run when APP_ENV is production unless --force is given (and
 * then still asks for confirmation) - for dev servers configured as production.
 */
class SeedPakistanProperties extends Command
{
    protected $signature = 'properties:seed-pakistan
        {--count=1000 : Number of listings to create}
        {--remove : Delete the listings created by earlier runs instead}
        {--force : Allow running when APP_ENV is production (e.g. a dev server configured as production)}';

    protected $description = 'Create realistic property listings across Pakistani cities (local data)';

    protected const COUNTRY_ID = 166;

    protected const OWNER_MEMBER = 'Ehsan Elahi';

    protected const SQFT_PER_MARLA = 225;

    protected string $logFile = 'seeded/pakistan-properties.json';

    public function handle(): int
    {
        if (app()->environment('production') && ! $this->option('force')) {
            $this->error('APP_ENV is production - refusing to run. If this is a dev/staging server, re-run with --force.');

            return self::FAILURE;
        }

        if (app()->environment('production')
            && ! $this->confirm('APP_ENV is production on ' . config('app.url') . '. Continue?', false)) {
            return self::FAILURE;
        }

        return $this->option('remove') ? $this->remove() : $this->seed();
    }

    // ------------------------------------------------------------------
    // Seeding
    // ------------------------------------------------------------------

    protected function seed(): int
    {
        $count = max(1, (int) $this->option('count'));

        $member = Member::where('full_name', self::OWNER_MEMBER)->orderBy('id')->first();
        $agent = $member ? (Account::where('email', $member->email)->first() ?: Account::orderBy('id')->first()) : null;

        if (! $member || ! $agent) {
            $this->error('Owner member/agent not found - nothing created.');

            return self::FAILURE;
        }

        $categories = DB::table('re_categories')->whereNotNull('code')->pluck('id', 'code');
        $currencyId = DB::table('re_currencies')->where('is_default', 1)->value('id')
            ?: DB::table('re_currencies')->orderBy('id')->value('id');
        $images = $this->imagePool();

        if (! $images) {
            $this->error('No existing listing photos on disk to reuse - nothing created.');

            return self::FAILURE;
        }

        $cities = $this->ensureLocations();
        $plan = $this->allocate($cities, $count);
        $slugService = new SlugService(app(SlugInterface::class));
        $createdIds = [];

        mt_srand(20261206);

        $bar = $this->output->createProgressBar($count);
        $bar->start();

        foreach ($plan as $cityIndex) {
            $city = $cities[$cityIndex];
            $area = $city['areas'][array_rand($city['areas'])];
            $listing = $this->makeListing($city, $area);

            if (! isset($categories[$listing['code']])) {
                $bar->advance();
                continue;
            }

            $published = now()->subDays(mt_rand(0, 80))->subMinutes(mt_rand(0, 1440));
            $isRent = $listing['type'] === 'rent';

            $property = new Property();
            $property->forceFill([
                'name' => $listing['name'],
                'description' => $listing['description'],
                'content' => $listing['description'],
                'type' => $listing['type'],
                'status' => $isRent ? 'renting' : 'selling',
                'period' => 'month',
                'price' => $listing['price'],
                'price_unit' => $isRent ? '/month' : null,
                'currency_id' => $currencyId,
                'category_id' => $categories[$listing['code']],
                'square' => $listing['square'],
                'number_bedroom' => $listing['bedrooms'],
                'number_bathroom' => $listing['bathrooms'],
                'number_floor' => $listing['floors'],
                'built_in' => $listing['built_in'],
                'details' => null,
                'images' => json_encode($this->pickImages($images)),
                'documents' => '[]',
                'project_id' => 0,
                'country_id' => self::COUNTRY_ID,
                'state_id' => $city['state_id'],
                'city_id' => $city['id'],
                'city_area_id' => $area['id'],
                'location' => $listing['address'],
                'latitude' => round($area['lat'] + $this->jitter(0.0065), 7),
                'longitude' => round($area['lng'] + $this->jitter(0.0065), 7),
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
                'date_published' => $published,
                'expire_date' => $published->copy()->addMonths(3)->toDateString(),
                'contract_finalized_at' => $published,
                'last_wizard_activity_at' => $published,
            ]);
            $property->created_at = $published;
            $property->updated_at = $published;
            $property->save();

            // A reused id could still have a stale slug row from a deleted listing.
            Slug::where('reference_type', Property::class)->where('reference_id', $property->id)->delete();
            Slug::create([
                'key' => $slugService->create($listing['name'], 0, Property::class),
                'reference_type' => Property::class,
                'reference_id' => $property->id,
                'prefix' => SlugHelper::getPrefix(Property::class),
            ]);

            $createdIds[] = $property->id;
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();

        $this->recordIds($createdIds);

        $this->info(count($createdIds) . ' listings created across ' . count(array_unique($plan)) . ' cities.');
        $this->line('Ids recorded in storage/app/' . $this->logFile . ' (remove with --remove).');

        return self::SUCCESS;
    }

    /** Spread $count listings over the cities by weight; returns a shuffled list of city indexes. */
    protected function allocate(array $cities, int $count): array
    {
        $totalWeight = array_sum(array_column($cities, 'weight'));
        $plan = [];

        foreach ($cities as $index => $city) {
            $plan = array_merge($plan, array_fill(0, (int) floor($count * $city['weight'] / $totalWeight), $index));
        }

        // Rounding leftovers go to the biggest cities.
        $byWeight = array_keys($cities);
        usort($byWeight, fn ($a, $b) => $cities[$b]['weight'] <=> $cities[$a]['weight']);
        for ($i = 0; count($plan) < $count; $i++) {
            $plan[] = $byWeight[$i % count($byWeight)];
        }

        shuffle($plan);

        return $plan;
    }

    protected function jitter(float $max): float
    {
        return (mt_rand() / mt_getrandmax() * 2 - 1) * $max;
    }

    protected function between(float $min, float $max): float
    {
        return $min + mt_rand() / mt_getrandmax() * ($max - $min);
    }

    protected function pick(array $items)
    {
        return $items[array_rand($items)];
    }

    /** Weighted pick from ['key' => weight, ...]. */
    protected function weighted(array $weights): string
    {
        $roll = mt_rand(1, array_sum($weights));

        foreach ($weights as $key => $weight) {
            if (($roll -= $weight) <= 0) {
                return $key;
            }
        }

        return array_key_first($weights);
    }

    protected function roundPrice(float $price, bool $isRent): int
    {
        $step = $isRent ? 5000 : ($price >= 10000000 ? 100000 : 50000);

        return (int) max($step, round($price / $step) * $step);
    }

    // ------------------------------------------------------------------
    // Listing generator
    // ------------------------------------------------------------------

    protected function makeListing(array $city, array $area): array
    {
        $industrialCity = in_array($city['name'], ['Karachi', 'Lahore', 'Faisalabad', 'Sialkot', 'Gujranwala', 'Multan'], true);

        $code = $this->weighted(array_filter([
            'HOUSE' => 36,
            'FLAT' => $city['tier'] >= 0.7 ? 15 : 5,
            'RESIDENTIAL_PLOT' => 16,
            'COMMERCIAL_PLOT' => 5,
            'AGRICULTURAL_PLOT' => $city['tier'] < 0.9 ? 6 : 2,
            'SHOP' => 8,
            'OFFICE' => $city['tier'] >= 0.7 ? 8 : 3,
            'COMMERCIAL_BUILDING' => 3,
            'FACTORY' => $industrialCity ? 3 : 0,
            'INDUSTRIAL_PLOT' => $industrialCity ? 3 : 0,
            'INDUSTRIAL' => $industrialCity ? 2 : 0,
        ]));

        $tier = $city['tier'];
        $where = $area['name'] . ', ' . $city['name'];
        $listing = [
            'code' => $code,
            'bedrooms' => 0,
            'bathrooms' => 0,
            'floors' => 0,
            'built_in' => null,
        ];

        switch ($code) {
            case 'HOUSE':
                $marla = $this->pick([3, 5, 5, 7, 8, 10, 10, 10, 12, 14, 20, 20, 40]);
                $isRent = mt_rand(1, 100) <= 30;
                $beds = min(7, max(2, (int) round($marla / 3.2) + mt_rand(0, 1)));
                $style = $this->pick(['Brand New', 'Modern', 'Beautiful', 'Spacious', 'Corner', 'Double Storey', 'Designer', 'Well Maintained', 'Luxury', 'Park Facing']);
                $sizeLabel = $this->sizeLabel($marla);
                $price = $marla * 2900000 * $tier * $this->between(0.8, 1.3);
                $listing += [
                    'type' => $isRent ? 'rent' : 'sale',
                    'name' => "{$style} {$sizeLabel} House for " . ($isRent ? 'Rent' : 'Sale') . " in {$area['name']}",
                    'square' => $marla * self::SQFT_PER_MARLA,
                    'price' => $this->roundPrice($isRent ? $price * 0.0033 : $price, $isRent),
                    'address' => 'House ' . mt_rand(1, 450) . ', Street ' . mt_rand(1, 40) . ", {$where}",
                ];
                $listing['bedrooms'] = $beds;
                $listing['bathrooms'] = min(8, $beds + mt_rand(0, 1));
                $listing['floors'] = $marla >= 7 ? 2 : 1;
                $listing['built_in'] = (string) mt_rand(2005, 2026);
                $listing['description'] = "{$style} {$sizeLabel} house in {$area['name']}, {$city['name']} with {$beds} bedrooms, "
                    . $this->pick(['a modern kitchen and a spacious lounge', 'a drawing-dining area and a lawn', 'marble flooring and a covered car porch', 'servant quarters and a rooftop terrace'])
                    . '. ' . $this->pick(['Close to schools, markets and mosques.', 'Gas, electricity and water connections in place.', 'Located on a wide, well-lit street in a secure neighbourhood.', 'Walking distance to parks and the main commercial area.']);
                break;

            case 'FLAT':
                $beds = mt_rand(1, 4);
                $sqft = $beds * mt_rand(380, 600) + 250;
                $isRent = mt_rand(1, 100) <= 45;
                $floor = mt_rand(1, 14);
                $price = $sqft * 16000 * $tier * $this->between(0.8, 1.3);
                $listing += [
                    'type' => $isRent ? 'rent' : 'sale',
                    'name' => "{$beds} Bed Apartment for " . ($isRent ? 'Rent' : 'Sale') . " in {$area['name']}",
                    'square' => $sqft,
                    'price' => $this->roundPrice($isRent ? $price * 0.0042 : $price, $isRent),
                    'address' => 'Flat ' . mt_rand(1, 20) . str_pad((string) mt_rand(1, 12), 2, '0', STR_PAD_LEFT) . ', ' . $this->pick(['Sky Heights', 'Grand Residency', 'Crystal Tower', 'Pearl Apartments', 'Royal Residencia', 'Emerald Tower', 'Capital Residency']) . ", {$where}",
                ];
                $listing['bedrooms'] = $beds;
                $listing['bathrooms'] = $beds + ($beds > 1 ? mt_rand(0, 1) : 0);
                $listing['floors'] = $floor;
                $listing['built_in'] = (string) mt_rand(2010, 2026);
                $listing['description'] = "{$beds} bedroom apartment of {$sqft} sq ft on floor {$floor} in {$area['name']}, {$city['name']}. "
                    . $this->pick(['Lift, standby generator and 24/7 security.', 'Covered parking, lift and backup power.', 'Open kitchen, balcony with a city view and a gated entrance.', 'Close to shopping, hospitals and main roads.']);
                break;

            case 'RESIDENTIAL_PLOT':
                $marla = $this->pick([5, 5, 7, 8, 10, 10, 12, 20, 20, 40]);
                $sizeLabel = $this->sizeLabel($marla);
                $extra = $this->pick(['', 'Corner ', 'Park Facing ', 'Possession ', 'Boulevard ']);
                $listing += [
                    'type' => 'sale',
                    'name' => "{$extra}{$sizeLabel} Residential Plot for Sale in {$area['name']}",
                    'square' => $marla * self::SQFT_PER_MARLA,
                    'price' => $this->roundPrice($marla * 1700000 * $tier * $this->between(0.75, 1.35), false),
                    'address' => 'Plot ' . mt_rand(1, 900) . ', Block ' . $this->pick(['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H']) . ", {$where}",
                    'description' => "{$sizeLabel} residential plot in {$area['name']}, {$city['name']}. "
                        . $this->pick(['Ideal for building your family home.', 'All dues clear and ready for transfer.', 'Developed block with electricity, gas and water available.', 'Excellent investment opportunity in a growing area.']),
                ];
                break;

            case 'COMMERCIAL_PLOT':
                $marla = $this->pick([4, 4, 5, 8, 8, 10, 16]);
                $listing += [
                    'type' => 'sale',
                    'name' => "{$marla} Marla Commercial Plot for Sale in {$area['name']}",
                    'square' => $marla * self::SQFT_PER_MARLA,
                    'price' => $this->roundPrice($marla * 6000000 * $tier * $this->between(0.75, 1.35), false),
                    'address' => 'Commercial Plot ' . mt_rand(1, 300) . ", {$area['name']} Commercial, {$city['name']}",
                    'description' => "{$marla} marla commercial plot on a main road in {$area['name']}, {$city['name']}. "
                        . $this->pick(['Approved for a multi-storey plaza.', 'High footfall location, suitable for shops and offices.', 'Corner location with frontage on two roads.']),
                ];
                break;

            case 'AGRICULTURAL_PLOT':
                $kanal = $this->pick([8, 16, 16, 24, 40, 80, 160]);
                $acres = $kanal / 8;
                $acreLabel = $acres == 1 ? '1 Acre' : "{$acres} Acre";
                $listing += [
                    'type' => 'sale',
                    'name' => "{$acreLabel} Agricultural Land for Sale near {$city['name']}",
                    'square' => $kanal * 20 * self::SQFT_PER_MARLA,
                    'price' => $this->roundPrice($kanal * 900000 * max(0.5, $tier) * $this->between(0.7, 1.4), false),
                    'address' => "Near {$area['name']}, {$city['name']}",
                    'description' => "{$acreLabel} of fertile agricultural land near {$city['name']}. "
                        . $this->pick(['Canal water and a tube well available.', 'Road access, suitable for farming or a farmhouse.', 'Cultivated with wheat and cotton, clear ownership.', 'Ideal for an orchard or a farmhouse project.']),
                ];
                break;

            case 'SHOP':
                $sqft = mt_rand(150, 1200);
                $isRent = mt_rand(1, 100) <= 55;
                $price = $sqft * 32000 * $tier * $this->between(0.75, 1.35);
                $listing += [
                    'type' => $isRent ? 'rent' : 'sale',
                    'name' => "{$sqft} Sq Ft Shop for " . ($isRent ? 'Rent' : 'Sale') . " in {$area['name']}",
                    'square' => $sqft,
                    'price' => $this->roundPrice($isRent ? $price * 0.0045 : $price, $isRent),
                    'address' => 'Shop ' . mt_rand(1, 80) . ', ' . $this->pick(['Main Market', 'Mall', 'Commercial Area', 'Trade Centre', 'Plaza']) . ", {$where}",
                    'description' => "Ground floor shop of {$sqft} sq ft in {$area['name']}, {$city['name']}. "
                        . $this->pick(['High footfall, ideal for retail or a pharmacy.', 'Glass front with parking in front.', 'Suitable for a cafe, boutique or showroom.']),
                ];
                $listing['bathrooms'] = mt_rand(0, 1);
                break;

            case 'OFFICE':
                $sqft = mt_rand(4, 50) * 100;
                $isRent = mt_rand(1, 100) <= 60;
                $price = $sqft * 21000 * $tier * $this->between(0.75, 1.3);
                $floor = mt_rand(1, 12);
                $listing += [
                    'type' => $isRent ? 'rent' : 'sale',
                    'name' => "{$sqft} Sq Ft Office Space for " . ($isRent ? 'Rent' : 'Sale') . " in {$area['name']}",
                    'square' => $sqft,
                    'price' => $this->roundPrice($isRent ? $price * 0.0045 : $price, $isRent),
                    'address' => 'Office ' . $floor . str_pad((string) mt_rand(1, 20), 2, '0', STR_PAD_LEFT) . ', ' . $this->pick(['Business Centre', 'Corporate Tower', 'Trade Tower', 'Executive Plaza', 'IT Park']) . ", {$where}",
                    'description' => "Office space of {$sqft} sq ft on floor {$floor} in {$area['name']}, {$city['name']}. "
                        . $this->pick(['Fully furnished with workstations and a meeting room.', 'Central air conditioning, lift and backup generator.', 'Ideal for a software house or corporate office.']),
                ];
                $listing['bathrooms'] = max(1, (int) round($sqft / 1500));
                $listing['floors'] = $floor;
                break;

            case 'COMMERCIAL_BUILDING':
                $floors = mt_rand(3, 10);
                $sqft = $floors * mt_rand(1500, 4000);
                $isRent = mt_rand(1, 100) <= 20;
                $price = $sqft * 19000 * $tier * $this->between(0.75, 1.3);
                $listing += [
                    'type' => $isRent ? 'rent' : 'sale',
                    'name' => "{$floors}-Storey Commercial Building for " . ($isRent ? 'Rent' : 'Sale') . " in {$area['name']}",
                    'square' => $sqft,
                    'price' => $this->roundPrice($isRent ? $price * 0.004 : $price, $isRent),
                    'address' => $this->pick(['Main Boulevard', 'Main Road', 'Commercial Avenue', 'GT Road']) . ", {$where}",
                    'description' => "{$floors}-storey commercial building with {$sqft} sq ft of covered area in {$area['name']}, {$city['name']}. "
                        . $this->pick(['Lifts, parking and backup power.', 'Currently partly tenanted with steady rental income.', 'Suitable for a hospital, school or corporate office.']),
                ];
                $listing['floors'] = $floors;
                $listing['bathrooms'] = $floors * 2;
                $listing['built_in'] = (string) mt_rand(2000, 2024);
                break;

            case 'FACTORY':
                $kanal = $this->pick([4, 8, 10, 16, 20, 40]);
                $isRent = mt_rand(1, 100) <= 35;
                $price = $kanal * 9000000 * $tier * $this->between(0.75, 1.3);
                $listing += [
                    'type' => $isRent ? 'rent' : 'sale',
                    'name' => "{$kanal} Kanal Factory for " . ($isRent ? 'Rent' : 'Sale') . " in {$city['name']}",
                    'square' => $kanal * 20 * self::SQFT_PER_MARLA,
                    'price' => $this->roundPrice($isRent ? $price * 0.004 : $price, $isRent),
                    'address' => 'Industrial Estate, ' . $where,
                    'description' => "{$kanal} kanal running factory in {$city['name']} with "
                        . $this->pick(['a covered shed, offices and a 3-phase electricity connection.', 'labour quarters, a gas connection and container access.', 'a large production hall and loading bays.']),
                ];
                $listing['bathrooms'] = mt_rand(2, 6);
                $listing['built_in'] = (string) mt_rand(1995, 2022);
                break;

            case 'INDUSTRIAL_PLOT':
                $kanal = $this->pick([2, 4, 8, 10, 20]);
                $listing += [
                    'type' => 'sale',
                    'name' => "{$kanal} Kanal Industrial Plot for Sale in {$city['name']}",
                    'square' => $kanal * 20 * self::SQFT_PER_MARLA,
                    'price' => $this->roundPrice($kanal * 6500000 * $tier * $this->between(0.75, 1.3), false),
                    'address' => 'Plot ' . mt_rand(1, 400) . ', Industrial Estate, ' . $where,
                    'description' => "{$kanal} kanal industrial plot in {$city['name']}'s industrial estate. "
                        . $this->pick(['Wide roads suitable for containers.', 'Electricity and gas available at site.', 'Approved for any industrial use.']),
                ];
                break;

            default: // INDUSTRIAL - warehouses
                $sqft = mt_rand(5, 60) * 1000;
                $isRent = mt_rand(1, 100) <= 60;
                $price = $sqft * 9000 * $tier * $this->between(0.75, 1.3);
                $listing += [
                    'type' => $isRent ? 'rent' : 'sale',
                    'name' => number_format($sqft) . ' Sq Ft Warehouse for ' . ($isRent ? 'Rent' : 'Sale') . " in {$city['name']}",
                    'square' => $sqft,
                    'price' => $this->roundPrice($isRent ? $price * 0.005 : $price, $isRent),
                    'address' => 'Warehouse ' . mt_rand(1, 60) . ', ' . $where,
                    'description' => 'Covered warehouse of ' . number_format($sqft) . " sq ft in {$city['name']}. "
                        . $this->pick(['High ceiling, loading bays and 24/7 security.', 'Container access and a three-phase connection.', 'Suitable for storage, logistics or light manufacturing.']),
                ];
                $listing['bathrooms'] = mt_rand(1, 3);
                break;
        }

        return $listing;
    }

    protected function sizeLabel(int $marla): string
    {
        if ($marla >= 20 && $marla % 20 === 0) {
            return ($marla / 20) . ' Kanal';
        }

        return "{$marla} Marla";
    }

    protected function imagePool(): array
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

    protected function pickImages(array $pool): array
    {
        $keys = (array) array_rand($pool, min(4, count($pool)));
        shuffle($keys);

        return array_values(array_map(fn ($key) => $pool[$key], $keys));
    }

    // ------------------------------------------------------------------
    // Locations
    // ------------------------------------------------------------------

    /**
     * Makes sure every province, city and neighbourhood below exists
     * (matched by name) and returns the cities with their ids.
     */
    protected function ensureLocations(): array
    {
        $cities = [];

        foreach ($this->locations() as $data) {
            $stateId = DB::table('states')->where('country_id', self::COUNTRY_ID)->where('name', $data['province'])->value('id');

            if (! $stateId) {
                $stateId = DB::table('states')->insertGetId([
                    'name' => $data['province'],
                    'country_id' => self::COUNTRY_ID,
                    'order' => 0,
                    'is_default' => 0,
                    'status' => 'published',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $city = DB::table('cities')->where('country_id', self::COUNTRY_ID)->where('name', $data['name'])->first();
            $cityId = $city->id ?? DB::table('cities')->insertGetId([
                'name' => $data['name'],
                'state_id' => $stateId,
                'country_id' => self::COUNTRY_ID,
                'order' => 0,
                'is_default' => 0,
                'is_featured' => 0,
                'status' => 'published',
                'slug' => Str::slug($data['name']),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $stateId = $city->state_id ?? $stateId;

            $areas = [];
            foreach ($data['areas'] as [$areaName, $lat, $lng]) {
                $areaId = DB::table('city_area')->where('city_id', $cityId)->where('city_area_name', $areaName)->value('id')
                    ?: DB::table('city_area')->insertGetId([
                        'city_id' => $cityId,
                        'parent_id' => 0,
                        'city_area_name' => $areaName,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                $areas[] = ['id' => $areaId, 'name' => $areaName, 'lat' => $lat, 'lng' => $lng];
            }

            $cities[] = [
                'id' => $cityId,
                'state_id' => $stateId,
                'name' => $data['name'],
                'tier' => $data['tier'],
                'weight' => $data['weight'],
                'areas' => $areas,
            ];
        }

        return $cities;
    }

    /** City => province, price tier, share of listings, neighbourhoods [name, lat, lng]. */
    protected function locations(): array
    {
        return [
            ['name' => 'Karachi', 'province' => 'Sindh', 'tier' => 1.0, 'weight' => 175, 'areas' => [
                ['DHA Phase 6', 24.7960, 67.0560], ['Clifton', 24.8138, 67.0300], ['Gulshan-e-Iqbal', 24.9180, 67.0970],
                ['North Nazimabad', 24.9420, 67.0350], ['PECHS', 24.8700, 67.0650], ['Bahria Town Karachi', 25.0100, 67.3100],
                ['Gulistan-e-Jauhar', 24.9200, 67.1300], ['Malir Cantonment', 24.9400, 67.2000], ['Scheme 33', 24.9600, 67.1300],
                ['Saddar', 24.8550, 67.0200], ['Korangi', 24.8300, 67.1300],
            ]],
            ['name' => 'Lahore', 'province' => 'Punjab', 'tier' => 1.0, 'weight' => 175, 'areas' => [
                ['DHA Phase 5', 31.4650, 74.4100], ['Gulberg', 31.5160, 74.3480], ['Johar Town', 31.4697, 74.2728],
                ['Model Town', 31.4830, 74.3260], ['Bahria Town Lahore', 31.3700, 74.1850], ['Wapda Town', 31.4320, 74.2650],
                ['Allama Iqbal Town', 31.5100, 74.2900], ['Cantt', 31.5100, 74.3900], ['Valencia Town', 31.4050, 74.2380],
                ['Lake City', 31.3900, 74.2300], ['Garden Town', 31.5000, 74.3200],
            ]],
            ['name' => 'Islamabad', 'province' => 'Islamabad', 'tier' => 1.05, 'weight' => 110, 'areas' => [
                ['E11', 33.6980, 72.9750], ['G-11', 33.6680, 72.9980], ['Gulberg Greens', 33.6020, 73.1580],
                ['F-7', 33.7210, 73.0560], ['F-10', 33.6950, 73.0150], ['DHA Phase 2', 33.5300, 73.1600],
                ['G-13', 33.6500, 72.9670], ['I-8', 33.6650, 73.0750], ['B-17', 33.6900, 72.8300],
            ]],
            ['name' => 'Rawalpindi', 'province' => 'Punjab', 'tier' => 0.85, 'weight' => 80, 'areas' => [
                ['Saddar', 33.5950, 73.0500], ['Bahria Town Phase 8', 33.4950, 73.1050], ['Satellite Town', 33.6300, 73.0650],
                ['Chaklala Scheme 3', 33.5900, 73.0900], ['Westridge', 33.6000, 73.0100], ['DHA Phase 1', 33.5370, 73.1300],
            ]],
            ['name' => 'Faisalabad', 'province' => 'Punjab', 'tier' => 0.7, 'weight' => 60, 'areas' => [
                ['Peoples Colony', 31.4080, 73.0950], ['Madina Town', 31.4100, 73.1200], ['Canal Road', 31.4300, 73.1500],
                ['Gulberg', 31.4200, 73.0700], ['Wapda City', 31.3700, 73.0400], ['Susan Road', 31.4000, 73.1100],
            ]],
            ['name' => 'Multan', 'province' => 'Punjab', 'tier' => 0.65, 'weight' => 50, 'areas' => [
                ['Bosan Road', 30.2100, 71.4700], ['Cantt', 30.1900, 71.4600], ['Gulgasht Colony', 30.2150, 71.4750],
                ['DHA Multan', 30.1450, 71.5600], ['Shah Rukn-e-Alam Colony', 30.1700, 71.5000],
            ]],
            ['name' => 'Peshawar', 'province' => 'Khyber Pakhtunkhwa', 'tier' => 0.7, 'weight' => 55, 'areas' => [
                ['Hayatabad', 34.0050, 71.4500], ['University Town', 34.0080, 71.5000], ['Saddar', 34.0000, 71.5450],
                ['DHA Peshawar', 33.9700, 71.4700], ['Warsak Road', 34.0400, 71.5300],
            ]],
            ['name' => 'Quetta', 'province' => 'Balochistan', 'tier' => 0.55, 'weight' => 30, 'areas' => [
                ['Jinnah Town', 30.2000, 66.9900], ['Samungli Road', 30.2000, 66.9500], ['Cantt', 30.1950, 67.0050],
                ['Satellite Town', 30.1900, 66.9800],
            ]],
            ['name' => 'Hyderabad', 'province' => 'Sindh', 'tier' => 0.55, 'weight' => 35, 'areas' => [
                ['Latifabad', 25.3700, 68.3700], ['Qasimabad', 25.4000, 68.3300], ['Citizen Colony', 25.4000, 68.3500],
                ['Auto Bhan Road', 25.3900, 68.3550],
            ]],
            ['name' => 'Gujranwala', 'province' => 'Punjab', 'tier' => 0.55, 'weight' => 30, 'areas' => [
                ['Satellite Town', 32.1700, 74.1900], ['Model Town', 32.1650, 74.1800], ['DC Road', 32.1850, 74.1850],
                ['Citi Housing', 32.1300, 74.2100],
            ]],
            ['name' => 'Sialkot', 'province' => 'Punjab', 'tier' => 0.6, 'weight' => 25, 'areas' => [
                ['Cantt', 32.5100, 74.5400], ['Paris Road', 32.5000, 74.5300], ['Defence Road', 32.4800, 74.5600],
                ['Model Town', 32.4900, 74.5100],
            ]],
            ['name' => 'Bahawalpur', 'province' => 'Punjab', 'tier' => 0.5, 'weight' => 25, 'areas' => [
                ['Model Town A', 29.3900, 71.6650], ['Satellite Town', 29.3800, 71.7000], ['DHA Bahawalpur', 29.3500, 71.7300],
                ['Cantt', 29.4100, 71.6800],
            ]],
            ['name' => 'Sargodha', 'province' => 'Punjab', 'tier' => 0.45, 'weight' => 20, 'areas' => [
                ['Satellite Town', 32.0700, 72.6800], ['University Road', 32.0900, 72.6900], ['Cantt', 32.0600, 72.6500],
            ]],
            ['name' => 'Abbottabad', 'province' => 'Khyber Pakhtunkhwa', 'tier' => 0.6, 'weight' => 25, 'areas' => [
                ['Jinnahabad', 34.1900, 73.2300], ['Mandian', 34.1950, 73.2400], ['Supply Bazaar', 34.1500, 73.2200],
                ['Nawanshehr', 34.1800, 73.2600],
            ]],
            ['name' => 'Murree', 'province' => 'Punjab', 'tier' => 0.9, 'weight' => 15, 'areas' => [
                ['Mall Road', 33.9070, 73.3920], ['Jhika Gali', 33.9030, 73.3990], ['Bhurban', 33.9550, 73.4500],
            ]],
            ['name' => 'Sukkur', 'province' => 'Sindh', 'tier' => 0.45, 'weight' => 15, 'areas' => [
                ['Military Road', 27.7100, 68.8500], ['Barrage Colony', 27.6900, 68.8450], ['Old Sukkur', 27.7050, 68.8700],
            ]],
            ['name' => 'Gwadar', 'province' => 'Balochistan', 'tier' => 0.6, 'weight' => 15, 'areas' => [
                ['Marine Drive', 25.1250, 62.3300], ['New Town', 25.1400, 62.3600], ['Sangar Housing', 25.1700, 62.4000],
            ]],
            ['name' => 'Sahiwal', 'province' => 'Punjab', 'tier' => 0.45, 'weight' => 15, 'areas' => [
                ['Farid Town', 30.6700, 73.1300], ['Civil Lines', 30.6650, 73.1050], ['Housing Colony', 30.6600, 73.1200],
            ]],
            ['name' => 'Mardan', 'province' => 'Khyber Pakhtunkhwa', 'tier' => 0.45, 'weight' => 15, 'areas' => [
                ['Sheikh Maltoon Town', 34.2300, 72.0100], ['Bagh-e-Iram', 34.2000, 72.0500], ['Toru Road', 34.1800, 72.0200],
            ]],
            ['name' => 'Bhakkar', 'province' => 'Punjab', 'tier' => 0.35, 'weight' => 10, 'areas' => [
                ['Civil Lines', 31.6300, 71.0650], ['Mandi Town', 31.6370, 71.0720],
            ]],
            ['name' => 'Gilgit', 'province' => 'Gilgit-Baltistan', 'tier' => 0.5, 'weight' => 10, 'areas' => [
                ['Jutial', 35.9050, 74.3600], ['Konodas', 35.9250, 74.3250],
            ]],
            ['name' => 'Muzaffarabad', 'province' => 'Azad Kashmir', 'tier' => 0.5, 'weight' => 10, 'areas' => [
                ['Upper Chattar', 34.3600, 73.4800], ['Gojra', 34.3800, 73.4700],
            ]],
        ];
    }

    // ------------------------------------------------------------------
    // Removal
    // ------------------------------------------------------------------

    protected function recordIds(array $ids): void
    {
        $disk = \Storage::disk('local');
        $existing = $disk->exists($this->logFile) ? (array) json_decode($disk->get($this->logFile), true) : [];
        $disk->put($this->logFile, json_encode(array_values(array_unique(array_merge($existing, $ids)))));
    }

    protected function remove(): int
    {
        $disk = \Storage::disk('local');
        $ids = $disk->exists($this->logFile) ? (array) json_decode($disk->get($this->logFile), true) : [];

        if (! $ids) {
            $this->info('No recorded listings to remove.');

            return self::SUCCESS;
        }

        if (! $this->confirm('Permanently delete ' . count($ids) . ' recorded listings?', true)) {
            return self::SUCCESS;
        }

        foreach (array_chunk($ids, 200) as $chunk) {
            Slug::where('reference_type', Property::class)->whereIn('reference_id', $chunk)->delete();
            Property::whereIn('id', $chunk)->get()->each->delete();
        }

        $disk->delete($this->logFile);
        $this->info(count($ids) . ' listings removed (cities/neighbourhoods are kept).');

        return self::SUCCESS;
    }
}
