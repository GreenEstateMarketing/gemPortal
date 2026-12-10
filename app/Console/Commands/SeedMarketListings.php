<?php

namespace App\Console\Commands;

use App\Support\Seeding\PakistanListingFactory;
use Botble\RealEstate\Models\Account;
use Botble\RealEstate\Models\Member;
use Botble\RealEstate\Models\Property;
use Botble\RealEstate\Supports\PropertyAttributes\AttributeRegistry;
use Botble\RealEstate\Supports\PropertyAttributes\PropertySchema;
use Botble\Slug\Models\Slug;
use Botble\Slug\Repositories\Interfaces\SlugInterface;
use Botble\Slug\Services\SlugService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use SlugHelper;
use Throwable;

/**
 * Local/dev listing data for the /properties advanced filters: listings
 * across Pakistan (the shared city list plus a few more), each owned by one
 * of many members and assigned to an agent working in that city, with the
 * per-type `details` (SCRUM-116 schema) filled in realistically so every
 * subcategory filter has data to match.
 *
 * Nothing environment-specific is hard-coded - categories are looked up by
 * code, the currency is the default one, photos are reused from existing
 * listings, cities/areas are found or created by name, and members/agents
 * are topped up only if fewer than --members / --agents exist.
 *
 * Every created property, member and agent id is recorded in
 * storage/app/seeded/market-listings.json; --remove deletes them again
 * (members/agents only if they no longer own any listing).
 *
 *   php artisan properties:seed-market                 (1200 listings)
 *   php artisan properties:seed-market --count=300 --members=30 --agents=10
 *   php artisan properties:seed-market --remove
 *   ... --force on a server whose APP_ENV is production (asks first).
 */
class SeedMarketListings extends Command
{
    protected $signature = 'properties:seed-market
        {--count=1200 : Number of listings to create}
        {--members=40 : Make sure at least this many members exist (creates the missing ones)}
        {--agents=15 : Make sure at least this many agents exist (creates the missing ones)}
        {--remove : Delete everything recorded by earlier runs instead}
        {--force : Allow running when APP_ENV is production (e.g. a dev server configured as production)}';

    protected $description = 'Create listings across Pakistan with many members/agents and per-type details (local/dev data)';

    protected string $logFile = 'seeded/market-listings.json';

    protected PakistanListingFactory $factory;

    protected const FIRST_NAMES = [
        'Ahmed', 'Ali', 'Usman', 'Bilal', 'Hamza', 'Faisal', 'Imran', 'Kashif', 'Naveed', 'Omar', 'Saad', 'Tariq',
        'Zeeshan', 'Adnan', 'Asad', 'Fahad', 'Haris', 'Junaid', 'Kamran', 'Shahzad', 'Waqas', 'Yasir', 'Danish', 'Rizwan',
        'Ayesha', 'Fatima', 'Hira', 'Maryam', 'Sana', 'Zainab', 'Mahnoor', 'Amna', 'Rabia', 'Sadia', 'Nimra', 'Iqra',
    ];

    protected const LAST_NAMES = [
        'Khan', 'Malik', 'Butt', 'Chaudhry', 'Sheikh', 'Qureshi', 'Siddiqui', 'Mirza', 'Raza', 'Hussain', 'Iqbal', 'Javed',
        'Akhtar', 'Aslam', 'Abbasi', 'Hashmi', 'Gillani', 'Baig', 'Awan', 'Rana', 'Shah', 'Niazi', 'Bhatti', 'Cheema',
    ];

    protected const BUILDING_NAMES = [
        'Grand Square', 'City Centre', 'Trade Tower', 'Business Hub', 'Galaxy Mall', 'Emporium Plaza', 'Royal Arcade',
        'Mega Mall', 'Centaurus Plaza', 'Crystal Mall', 'Al-Fatah Centre', 'Hafeez Centre', 'Liberty Plaza',
    ];

    protected const SOCIETY_NAMES = [
        'Bahria Town', 'DHA', 'Park View City', 'Lake City', 'Citi Housing', 'Wapda Town', 'Gulberg Residencia',
        'Al-Kabir Town', 'Etihad Town', 'Capital Smart City', 'Faisal Town', 'Model City',
    ];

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

        $this->factory = new PakistanListingFactory();

        return $this->option('remove') ? $this->remove() : $this->seed();
    }

    // ------------------------------------------------------------------
    // Seeding
    // ------------------------------------------------------------------

    protected function seed(): int
    {
        $count = max(1, (int) $this->option('count'));

        if (! Schema::hasColumn('re_properties', 'details')) {
            $this->error('re_properties.details is missing - run the SCRUM-116 migrations first. Nothing created.');

            return self::FAILURE;
        }

        $categories = DB::table('re_categories')->whereNotNull('code')->pluck('id', 'code');
        if ($categories->isEmpty()) {
            $this->error('No category codes found - run the SCRUM-116 migrations first. Nothing created.');

            return self::FAILURE;
        }

        $currencyId = DB::table('re_currencies')->where('is_default', 1)->value('id')
            ?: DB::table('re_currencies')->orderBy('id')->value('id');
        if (! $currencyId) {
            $this->error('No currency configured - nothing created.');

            return self::FAILURE;
        }

        $images = $this->factory->imagePool();
        if (! $images) {
            $this->warn('No listing photos found on disk - listings will be created without photos.');
        }

        $cities = $this->factory->ensureLocations(array_merge($this->factory->locations(), $this->extraLocations()));

        $record = $this->readLog();
        $members = $this->ensureMembers(max(1, (int) $this->option('members')), $record);
        $agentsByCity = $this->ensureAgents(max(1, (int) $this->option('agents')), $cities, $record);
        $allAgents = array_merge(...array_values($agentsByCity));

        $this->line(count($members) . ' members and ' . count($allAgents) . ' agents in the pool.');

        $plan = $this->factory->allocate($cities, $count);
        $slugService = new SlugService(app(SlugInterface::class));
        $created = 0;
        $failed = 0;

        mt_srand(crc32((string) microtime(true)));

        $bar = $this->output->createProgressBar($count);
        $bar->start();

        foreach ($plan as $cityIndex) {
            $city = $cities[$cityIndex];
            $area = $city['areas'][array_rand($city['areas'])];
            $listing = $this->factory->makeListing($city, $area);

            if (! isset($categories[$listing['code']])) {
                $bar->advance();
                continue;
            }

            $published = now()->subDays(mt_rand(0, 85))->subMinutes(mt_rand(0, 1440));
            $isRent = $listing['type'] === 'rent';
            $status = $isRent ? 'renting' : (mt_rand(1, 100) <= 3 ? 'sold' : 'selling');
            $agentPool = $agentsByCity[$city['id']] ?? $allAgents;

            try {
                DB::transaction(function () use (
                    $listing, $city, $area, $categories, $currencyId, $images, $published, $isRent, $status,
                    $members, $agentPool, $slugService, &$record
                ) {
                    $property = new Property();
                    $property->forceFill([
                        'name' => $listing['name'],
                        'description' => $listing['description'],
                        'content' => $listing['description'],
                        'type' => $listing['type'],
                        'status' => $status,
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
                        'details' => $this->details($listing, $city, $area) ?: null, // cast to JSON by the model
                        'images' => json_encode($images ? $this->factory->pickImages($images) : []),
                        'documents' => '[]',
                        'project_id' => 0,
                        'country_id' => PakistanListingFactory::COUNTRY_ID,
                        'state_id' => $city['state_id'],
                        'city_id' => $city['id'],
                        'city_area_id' => $area['id'],
                        'location' => $listing['address'],
                        'latitude' => round($area['lat'] + $this->factory->jitter(0.0065), 7),
                        'longitude' => round($area['lng'] + $this->factory->jitter(0.0065), 7),
                        'author_id' => $agentPool[array_rand($agentPool)],
                        'author_type' => Account::class,
                        'member_id' => $members[array_rand($members)],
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

                    Slug::where('reference_type', Property::class)->where('reference_id', $property->id)->delete();
                    Slug::create([
                        'key' => $slugService->create($listing['name'], 0, Property::class),
                        'reference_type' => Property::class,
                        'reference_id' => $property->id,
                        'prefix' => SlugHelper::getPrefix(Property::class),
                    ]);

                    $record['properties'][] = $property->id;
                });
                $created++;
            } catch (Throwable $e) {
                $failed++;
                if ($failed <= 3) {
                    $this->newLine();
                    $this->warn('Skipped one listing: ' . $e->getMessage());
                }
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine();

        $this->writeLog($record);

        $this->info("{$created} listings created across " . count(array_unique($plan)) . ' cities' . ($failed ? ", {$failed} skipped" : '') . '.');
        $this->line('Recorded in storage/app/' . $this->logFile . ' (remove with --remove).');

        return self::SUCCESS;
    }

    /** More cities on top of the shared list. */
    protected function extraLocations(): array
    {
        return [
            ['name' => 'Sheikhupura', 'province' => 'Punjab', 'tier' => 0.45, 'weight' => 12, 'areas' => [
                ['Civil Lines', 31.7130, 73.9850], ['Housing Colony', 31.7050, 73.9700],
            ]],
            ['name' => 'Jhelum', 'province' => 'Punjab', 'tier' => 0.5, 'weight' => 10, 'areas' => [
                ['Cantt', 32.9330, 73.7250], ['Civil Lines', 32.9400, 73.7300],
            ]],
            ['name' => 'Rahim Yar Khan', 'province' => 'Punjab', 'tier' => 0.4, 'weight' => 12, 'areas' => [
                ['Model Town', 28.4200, 70.3000], ['Satellite Town', 28.4100, 70.3150],
            ]],
            ['name' => 'Dera Ghazi Khan', 'province' => 'Punjab', 'tier' => 0.4, 'weight' => 10, 'areas' => [
                ['Model Town', 30.0450, 70.6400], ['Block 17', 30.0550, 70.6350],
            ]],
            ['name' => 'Nawabshah', 'province' => 'Sindh', 'tier' => 0.35, 'weight' => 8, 'areas' => [
                ['Housing Society', 26.2450, 68.4100], ['Mohallah Lashari', 26.2400, 68.4000],
            ]],
            ['name' => 'Mingora', 'province' => 'Khyber Pakhtunkhwa', 'tier' => 0.5, 'weight' => 10, 'areas' => [
                ['Saidu Sharif', 34.7470, 72.3570], ['Fizagat', 34.7700, 72.3800],
            ]],
            ['name' => 'Larkana', 'province' => 'Sindh', 'tier' => 0.35, 'weight' => 8, 'areas' => [
                ['Shaikh Zayed Colony', 27.5650, 68.2200], ['Civil Lines', 27.5550, 68.2150],
            ]],
        ];
    }

    // ------------------------------------------------------------------
    // Per-type details (SCRUM-116 schema)
    // ------------------------------------------------------------------

    /** Realistic `details` for the listing's type, cleaned by the same sanitize() the wizard uses. */
    protected function details(array $listing, array $city, array $area): array
    {
        $code = $listing['code'];
        $square = max(100.0, (float) $listing['square']);
        $raw = [];

        foreach (PropertySchema::inputFields($code) as $key => $definition) {
            $value = $this->detailValue($key, $definition, $code, $square, $listing, $city, $area, $raw);

            if ($value !== null) {
                $raw[$key] = $value;
            }
        }

        // Keep the details consistent with what the title promises.
        $name = $listing['name'];
        if (stripos($name, 'Corner') !== false) {
            $raw['corner_plot'] = true;
        }
        if (stripos($name, 'Park Facing') !== false) {
            $raw['park_facing'] = true;
        }
        if (stripos($name, 'Boulevard') !== false || stripos($name, 'Main Road') !== false) {
            $raw['main_road_facing'] = true;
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

    protected function detailValue(string $key, array $definition, string $code, float $square, array $listing, array $city, array $area, array $raw)
    {
        $isPlot = str_ends_with($code, '_PLOT');
        $isRent = $listing['type'] === 'rent';

        switch ($key) {
            // ---- text -----------------------------------------------------
            case 'society_name':
                return $this->chance(50) ? $area['name'] : $this->factory->pick(self::SOCIETY_NAMES) . ' ' . $city['name'];
            case 'building_name':
            case 'property_name':
                return $this->factory->pick(self::BUILDING_NAMES);
            case 'factory_name':
                return $this->factory->pick(self::LAST_NAMES) . ' ' . $this->factory->pick(['Textiles', 'Industries', 'Foods', 'Steel', 'Plastics', 'Engineering']);
            case 'block_number':
                return $this->factory->pick(['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'J', 'K']);
            case 'plot_number':
            case 'shop_number':
            case 'flat_number':
                return (string) mt_rand(1, 950);
            case 'industrial_zone':
                return $this->factory->pick(['Industrial Zone', 'Export Processing Zone', 'Special Economic Zone']) . ' ' . $city['name'];
            case 'industrial_estate':
                return $city['name'] . ' ' . $this->factory->pick(['Industrial Estate', 'Small Industrial Estate', 'Industrial Area']);
            case 'commercial_zoning':
                return $this->factory->pick(['Commercial', 'Mixed Use', 'Retail', 'Office Use']);
            case 'production_capacity':
                return mt_rand(5, 500) * 100 . ' units/day';
            case 'viewing_schedule':
                return $this->factory->pick(['Mon-Sat, 10am-6pm', 'Weekends only', 'Anytime with prior notice', 'Weekdays after 4pm']);
            case 'postal_code':
                return (string) mt_rand(10000, 99999);
            case 'current_crop':
                return $this->factory->pick(['Wheat', 'Cotton', 'Rice', 'Sugarcane', 'Maize', 'Citrus']);
            case 'available_from':
                return now()->addDays(mt_rand(0, 90))->toDateString();
            case 'viewing_options':
                $options = [];
                if ($this->chance(35)) {
                    $options[] = 'open_house';
                }
                if ($this->chance(70)) {
                    $options[] = 'appointment';
                }
                if ($this->chance(20)) {
                    $options[] = 'virtual';
                }

                return $options ?: null;
        }

        switch ($definition['type']) {
            case 'bool':
                $percent = match ($key) {
                    'corner_plot' => 25,
                    'park_facing' => 20,
                    'main_road_facing', 'mall_facing' => 30,
                    'basement', 'swimming_pool' => 25,
                    'lift' => ($listing['floors'] ?? 0) > 3 || in_array($code, ['FLAT', 'OFFICE', 'COMMERCIAL_BUILDING'], true) ? 80 : 20,
                    'electricity', 'water_supply', 'gas', 'access_road', 'sewerage' => 85,
                    default => 55,
                };

                return $this->chance($percent) ? true : null;

            case 'select':
                return match ($key) {
                    'development_status' => $this->chance(60) ? 'developed' : $this->randomOption($definition),
                    'construction_status' => $this->chance(75) ? 'ready' : $this->randomOption($definition),
                    default => $this->randomOption($definition),
                };

            case 'int':
                return match ($key) {
                    'floor_number' => $code === 'SHOP' ? mt_rand(0, 3) : mt_rand(0, 15),
                    'total_building_floors' => max((int) ($raw['floor_number'] ?? 0) + 1, mt_rand(3, 20)),
                    'parking_spaces' => $code === 'HOUSE' ? mt_rand(1, 4) : mt_rand(0, 40),
                    'available_units' => mt_rand(0, 25),
                    'total_units' => mt_rand(10, 80),
                    'cabins' => mt_rand(0, 12),
                    'workstations' => mt_rand(0, 80),
                    'meeting_rooms' => mt_rand(0, 5),
                    'conference_rooms' => mt_rand(0, 2),
                    'rooms', 'office_rooms' => mt_rand(1, 15),
                    'allowed_floors' => mt_rand(2, 10),
                    'number_of_machines' => mt_rand(0, 60),
                    'number_of_trees' => ! empty($raw['orchard']) ? mt_rand(50, 800) : null,
                    'kitchens' => mt_rand(1, 2),
                    default => mt_rand(0, 3),
                };

            case 'area':
                return match ($key) {
                    'covered_area' => round($square * $this->factory->between(0.55, 0.9)),
                    'land_area', 'total_land_area' => round($square * $this->factory->between(0.4, 1.6)),
                    'plot_area' => round($square * $this->factory->between(1.0, 1.4)),
                    'production_area' => round($square * $this->factory->between(0.4, 0.7)),
                    'office_area' => round($square * $this->factory->between(0.05, 0.15)),
                    'storage_area' => round($square * $this->factory->between(0.1, 0.3)),
                    'covered_area_permission' => round($square * $this->factory->between(1.5, 3)),
                    default => $this->chance(40) ? round($square * $this->factory->between(0.05, 0.2)) : null,
                };

            case 'length':
                $width = sqrt($square / 2);

                return match ($key) {
                    'plot_width' => round($width),
                    'plot_length' => round($width * 2),
                    'front_width' => $code === 'SHOP' ? mt_rand(10, 30) : round(min($width, 120)),
                    'road_width' => mt_rand(2, 12) * 10,
                    'ceiling_height' => mt_rand(10, 30),
                    'shop_depth' => mt_rand(15, 60),
                    default => null,
                };

            case 'decimal':
                return match ($key) {
                    'power_load' => mt_rand(10, 500),
                    'total_acres' => round($square / 43560, 2),
                    'floor_load_capacity' => mt_rand(200, 1000),
                    default => null,
                };

            case 'money':
                $price = (float) $listing['price'];

                return match ($key) {
                    'annual_property_tax' => round(max(5000, ($isRent ? $price * 100 : $price) * $this->factory->between(0.0005, 0.002)), -3),
                    'maintenance_charges' => $isPlot ? null : mt_rand(3, 150) * 1000,
                    'rental_income' => $code === 'COMMERCIAL_BUILDING' && ! $isRent ? round($price * $this->factory->between(0.004, 0.008), -3) : null,
                    'security_deposit' => $isRent ? $price * mt_rand(1, 3) : null,
                    default => null,
                };

            case 'year':
                return $key === 'renovation_year' && $this->chance(30) ? mt_rand(2015, 2026) : null;

            case 'multiselect':
                $option = $this->randomOption($definition);

                return $option ? [$option] : null;
        }

        return null; // url / textarea / anything else: left empty
    }

    // ------------------------------------------------------------------
    // Members and agents
    // ------------------------------------------------------------------

    protected function personName(): array
    {
        return [$this->factory->pick(self::FIRST_NAMES), $this->factory->pick(self::LAST_NAMES)];
    }

    protected function uniqueEmail(string $table, string $first, string $last): string
    {
        do {
            $email = Str::lower($first . '.' . $last) . mt_rand(10, 9999) . '@example.com';
        } while (DB::table($table)->where('email', $email)->exists());

        return $email;
    }

    protected function uniqueCnic(string $table): string
    {
        do {
            $cnic = mt_rand(10000, 99999) . '-' . mt_rand(1000000, 9999999) . '-' . mt_rand(1, 9);
        } while (DB::table($table)->where('cnic', $cnic)->exists());

        return $cnic;
    }

    /** Ids of members to own listings - existing ones, topped up to $wanted. */
    protected function ensureMembers(int $wanted, array &$record): array
    {
        $table = (new Member())->getTable();
        $ids = DB::table($table)->pluck('id')->all();
        $columns = Schema::getColumnListing($table);

        for ($i = count($ids); $i < $wanted; $i++) {
            [$first, $last] = $this->personName();
            $row = [
                'full_name' => "{$first} {$last}",
                'email' => $this->uniqueEmail($table, $first, $last),
                'mobile_no' => '923' . mt_rand(0, 4) . mt_rand(1000000, 9999999),
                'password' => Hash::make(Str::random(40)),
                'created_at' => now(),
                'updated_at' => now(),
            ];
            if (in_array('cnic', $columns, true)) {
                $row['cnic'] = $this->uniqueCnic($table);
            }
            if (in_array('email_verified', $columns, true)) {
                $row['email_verified'] = 1;
            }

            $id = DB::table($table)->insertGetId($row);
            $ids[] = $id;
            $record['members'][] = $id;
        }

        return $ids;
    }

    /**
     * Agents to assign listings to, grouped by city id - existing agents
     * stay where they are; new ones (topping up to $wanted) are spread over
     * the seeded cities so most cities have a local agent.
     */
    protected function ensureAgents(int $wanted, array $cities, array &$record): array
    {
        $table = (new Account())->getTable();
        $columns = Schema::getColumnListing($table);
        $existing = DB::table($table)->get(['id', 'city_id']);

        $byCity = [];
        foreach ($existing as $agent) {
            $byCity[(int) $agent->city_id][] = $agent->id;
        }

        // Biggest cities first, so new agents land where most listings are.
        usort($cities, fn ($a, $b) => $b['weight'] <=> $a['weight']);

        for ($i = $existing->count(), $c = 0; $i < $wanted; $i++, $c++) {
            $city = $cities[$c % count($cities)];
            $area = $city['areas'][array_rand($city['areas'])];
            [$first, $last] = $this->personName();

            do {
                $username = Str::slug($first . '-' . $last . '-' . mt_rand(10, 999));
            } while (DB::table($table)->where('username', $username)->exists());

            $row = [
                'first_name' => $first,
                'last_name' => $last,
                'email' => $this->uniqueEmail($table, $first, $last),
                'username' => $username,
                'password' => Hash::make(Str::random(40)),
                'phone' => '+923' . mt_rand(0, 4) . mt_rand(1000000, 9999999),
                'city_id' => $city['id'],
                'city_area_id' => $area['id'],
                'confirmed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ];
            $optional = [
                'gender' => in_array($first, ['Ayesha', 'Fatima', 'Hira', 'Maryam', 'Sana', 'Zainab', 'Mahnoor', 'Amna', 'Rabia', 'Sadia', 'Nimra', 'Iqra'], true) ? 'female' : 'male',
                'years_of_experience' => mt_rand(1, 25),
                'cnic' => $this->uniqueCnic($table),
                'description' => "Property consultant based in {$city['name']}, helping buyers, sellers and tenants across {$area['name']} and nearby areas.",
            ];
            foreach ($optional as $column => $value) {
                if (in_array($column, $columns, true)) {
                    $row[$column] = $value;
                }
            }

            $id = DB::table($table)->insertGetId($row);
            $byCity[$city['id']][] = $id;
            $record['agents'][] = $id;
        }

        return array_filter($byCity);
    }

    // ------------------------------------------------------------------
    // Record / removal
    // ------------------------------------------------------------------

    protected function readLog(): array
    {
        $data = Storage::disk('local')->exists($this->logFile)
            ? (array) json_decode(Storage::disk('local')->get($this->logFile), true)
            : [];

        return [
            'properties' => (array) ($data['properties'] ?? []),
            'members' => (array) ($data['members'] ?? []),
            'agents' => (array) ($data['agents'] ?? []),
        ];
    }

    protected function writeLog(array $record): void
    {
        Storage::disk('local')->put($this->logFile, json_encode(array_map(
            fn ($ids) => array_values(array_unique($ids)),
            $record
        )));
    }

    protected function remove(): int
    {
        $record = $this->readLog();

        if (! array_filter($record)) {
            $this->info('Nothing recorded to remove.');

            return self::SUCCESS;
        }

        if (! $this->confirm(sprintf(
            'Permanently delete %d listings, and the %d members / %d agents created with them (if they own nothing else)?',
            count($record['properties']), count($record['members']), count($record['agents'])
        ), true)) {
            return self::SUCCESS;
        }

        foreach (array_chunk($record['properties'], 200) as $chunk) {
            Slug::where('reference_type', Property::class)->whereIn('reference_id', $chunk)->delete();
            Property::whereIn('id', $chunk)->get()->each->delete();
        }

        $keptMembers = $keptAgents = 0;

        foreach ($record['members'] as $id) {
            if (DB::table('re_properties')->where('member_id', $id)->exists()) {
                $keptMembers++;
                continue;
            }
            DB::table((new Member())->getTable())->where('id', $id)->delete();
        }

        foreach ($record['agents'] as $id) {
            if (DB::table('re_properties')->where('author_type', Account::class)->where('author_id', $id)->exists()) {
                $keptAgents++;
                continue;
            }
            DB::table((new Account())->getTable())->where('id', $id)->delete();
        }

        Storage::disk('local')->delete($this->logFile);

        $this->info(count($record['properties']) . ' listings removed.'
            . ($keptMembers || $keptAgents ? " Kept {$keptMembers} members / {$keptAgents} agents that still own other listings." : ''));

        return self::SUCCESS;
    }
}
