<?php

namespace App\Console\Commands;

use App\Support\Seeding\ListingDetailsFaker;
use App\Support\Seeding\PakistanListingFactory;
use Botble\RealEstate\Models\Account;
use Botble\RealEstate\Models\Category;
use Botble\RealEstate\Models\Currency;
use Botble\RealEstate\Models\Member;
use Botble\RealEstate\Models\Property;
use Botble\RealEstate\Supports\OfferedCategories;
use Botble\RealEstate\Supports\PropertyAttributes\DescriptionTemplate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Local/dev catalogue: ~50,000 listings over every type the wizard offers
 * (TypeSchemas::WIZARD_CODES), spread over Pakistani cities by size, each
 * handled by an agent from its own city and owned by a member. New agents
 * get specialties and spoken languages.
 *
 * Rows are bulk-inserted (1,000 at a time) with their slugs, so the
 * machine-translation queue isn't fed 50K titles. Everything created is
 * recorded in storage/app/seeded/catalog.json and --remove deletes it again.
 *
 *   php artisan properties:seed-catalog
 *   php artisan properties:seed-catalog --count=500 --agents=40 --members=100
 *   php artisan properties:seed-catalog --remove
 *   ... --force on a server whose APP_ENV is production.
 */
class SeedCatalog extends Command
{
    protected $signature = 'properties:seed-catalog
        {--count=50000 : Number of listings to create}
        {--agents=300 : Make sure at least this many agents exist}
        {--members=2000 : Make sure at least this many members exist}
        {--remove : Delete everything recorded by earlier runs instead}
        {--force : Allow running when APP_ENV is production (e.g. a dev server configured as production)}';

    protected $description = 'Seed ~50K listings across every category, Pakistani city, member and agent (local/dev data)';

    protected string $logFile = 'seeded/catalog.json';

    protected const CHUNK = 1000;

    protected const MALE_NAMES = [
        'Ahmed', 'Ali', 'Usman', 'Bilal', 'Hamza', 'Faisal', 'Imran', 'Kashif', 'Naveed', 'Omar', 'Saad', 'Tariq',
        'Zeeshan', 'Adnan', 'Asad', 'Fahad', 'Haris', 'Junaid', 'Kamran', 'Shahzad', 'Waqas', 'Yasir', 'Danish',
        'Rizwan', 'Arslan', 'Hassan', 'Mubashir', 'Noman', 'Sohail', 'Talha', 'Umair', 'Zubair', 'Shoaib', 'Atif',
    ];

    protected const FEMALE_NAMES = [
        'Ayesha', 'Fatima', 'Hira', 'Maryam', 'Sana', 'Zainab', 'Mahnoor', 'Amna', 'Rabia', 'Sadia', 'Nimra', 'Iqra',
        'Saba', 'Mehwish', 'Anum', 'Kiran', 'Laiba', 'Nida', 'Sidra', 'Uzma', 'Huma', 'Farah',
    ];

    protected const LAST_NAMES = [
        'Khan', 'Malik', 'Butt', 'Chaudhry', 'Sheikh', 'Qureshi', 'Siddiqui', 'Mirza', 'Raza', 'Hussain', 'Iqbal',
        'Javed', 'Akhtar', 'Aslam', 'Abbasi', 'Hashmi', 'Gillani', 'Baig', 'Awan', 'Rana', 'Shah', 'Niazi', 'Bhatti',
        'Cheema', 'Memon', 'Baloch', 'Yousafzai', 'Afridi', 'Durrani', 'Soomro', 'Jatoi', 'Bukhari', 'Kazmi',
    ];

    /** Province => its regional language (re_spoken_languages name), spoken besides Urdu / English. */
    protected const PROVINCE_LANGUAGE = [
        'Punjab' => 'Punjabi', 'Sindh' => 'Sindhi', 'Khyber Pakhtunkhwa' => 'Pashto', 'Balochistan' => 'Balochi',
        'Islamabad' => 'Punjabi',
    ];

    protected PakistanListingFactory $factory;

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

        DB::disableQueryLog();
        $this->factory = new PakistanListingFactory();

        return $this->option('remove') ? $this->remove() : $this->seed();
    }

    // ------------------------------------------------------------------
    // Seeding
    // ------------------------------------------------------------------

    protected function seed(): int
    {
        $count = max(1, (int) $this->option('count'));
        $started = microtime(true);

        $categories = Category::query()->whereIn('code', PakistanListingFactory::CATALOG_CODES)->get()->keyBy('code');
        $codes = array_values(array_filter(PakistanListingFactory::CATALOG_CODES, fn ($code) => $categories->has($code)));
        if (! $codes) {
            $this->error('None of the wizard categories exist - run the category migrations first. Nothing created.');

            return self::FAILURE;
        }

        $currency = Currency::query()->where('is_default', 1)->first() ?: Currency::query()->orderBy('id')->first();
        if (! $currency) {
            $this->error('No currency configured - nothing created.');

            return self::FAILURE;
        }

        $locations = array_merge($this->factory->locations(), SeedMarketListings::extraLocations());
        $provinceOf = array_column($locations, 'province', 'name');
        $cities = $this->factory->ensureLocations($locations);

        $record = $this->readLog();

        $this->info('Members...');
        $members = $this->ensureMembers(max(1, (int) $this->option('members')), $record);

        $this->info('Agents...');
        $agentsByCity = $this->ensureAgents(max(1, (int) $this->option('agents')), $cities, $provinceOf, $categories, $record);
        $allAgents = array_merge(...array_values($agentsByCity));

        $this->info('Property photos...');
        $images = $this->propertyImagePool($record);

        $this->line(count($members) . ' members, ' . count($allAgents) . ' agents, ' . count($images) . ' photos, ' . count($codes) . ' types.');

        // Every type gets an equal share; cities by weight.
        $typePlan = [];
        for ($i = 0; $i < $count; $i++) {
            $typePlan[] = $codes[$i % count($codes)];
        }
        shuffle($typePlan);
        $cityPlan = $this->factory->allocate($cities, $count);

        $faker = new ListingDetailsFaker($this->factory);
        $titles = app(\Botble\RealEstate\Services\PropertySubmissionService::class);
        $templates = $categories->map(fn ($category) => DescriptionTemplate::resolve($category))->all();
        $prefix = \SlugHelper::getPrefix(Property::class) ?: 'properties';
        $nextId = (int) DB::table('re_properties')->max('id') + 1;

        mt_srand(crc32((string) microtime(true)));

        $bar = $this->output->createProgressBar($count);
        $bar->start();

        $rows = [];
        $slugs = [];

        foreach ($cityPlan as $n => $cityIndex) {
            $city = $cities[$cityIndex];
            $area = $city['areas'][array_rand($city['areas'])];
            $code = $typePlan[$n];
            $category = $categories[$code];
            $listing = $this->factory->makeForCode($code, $city, $area);
            $details = $faker->details($listing, $city, $area, $provinceOf[$city['name']] ?? null);
            // The title the wizard would give it: number first, then the typed location.
            $listing['name'] = $titles->composeTitle($details, $code) ?: $listing['name'];

            $published = now()->subDays(mt_rand(0, 59))->subMinutes(mt_rand(0, 1440));
            $isRent = $listing['type'] === 'rent';
            $approved = mt_rand(1, 100) > 5;
            $agentPool = $agentsByCity[$city['id']] ?? $allAgents;
            $id = $nextId++;

            $row = [
                'id' => $id,
                'name' => $listing['name'],
                'type' => $listing['type'],
                'status' => $isRent ? 'renting' : (mt_rand(1, 100) <= 3 ? 'sold' : 'selling'),
                'period' => 'month',
                'price' => $listing['price'],
                'price_unit' => $isRent ? '/month' : null,
                'currency_id' => $currency->id,
                'category_id' => $category->id,
                'square' => $listing['square'],
                'number_bedroom' => $listing['bedrooms'],
                'number_bathroom' => $listing['bathrooms'],
                'number_floor' => $listing['floors'],
                'built_in' => $listing['built_in'],
                'details' => json_encode($details),
                'images' => json_encode($images ? $this->pickImages($images) : []),
                'documents' => '[]',
                'project_id' => 0,
                'country_id' => PakistanListingFactory::COUNTRY_ID,
                'state_id' => $city['state_id'],
                'city_id' => $city['id'],
                'city_area_id' => $area['id'],
                'location' => $this->address($details, $city),
                'latitude' => round($area['lat'] + $this->factory->jitter(0.0065), 7),
                'longitude' => round($area['lng'] + $this->factory->jitter(0.0065), 7),
                'author_id' => $agentPool[array_rand($agentPool)],
                'author_type' => Account::class,
                'member_id' => $members[array_rand($members)],
                'moderation_status' => $approved ? 'approved' : 'pending',
                'submission_status' => 'submitted',
                'wizard_role' => 'member',
                'wizard_step' => 5,
                'verified' => $approved ? 1 : 0,
                'verified_by_admin' => $approved ? 1 : 0,
                'is_featured' => $approved && mt_rand(1, 100) <= 5 ? 1 : 0,
                'is_deleted' => 0,
                'auto_renew' => 0,
                'never_expired' => 0,
                'date_published' => $published,
                'expire_date' => $published->copy()->addMonths(3)->toDateString(),
                'contract_finalized_at' => $approved ? $published : null,
                'last_wizard_activity_at' => $published,
                'created_at' => $published,
                'updated_at' => $published,
            ];

            $text = $this->describe($row, $details, $category, $currency, $city, $area, $templates[$code] ?? null);
            $row['description'] = $text;
            $row['content'] = $text;

            $rows[] = $row;
            $slugs[] = [
                'key' => Str::limit(Str::slug($listing['name']), 230, '') . '-' . $id,
                'reference_id' => $id,
                'reference_type' => Property::class,
                'prefix' => $prefix,
                'created_at' => now(),
                'updated_at' => now(),
            ];

            if (count($rows) >= self::CHUNK) {
                $this->flush($rows, $slugs, $record);
            }

            $bar->advance();
        }

        $this->flush($rows, $slugs, $record);
        $bar->finish();
        $this->newLine();

        $this->writeLog($record);
        $this->forgetCaches();

        $this->info(sprintf(
            '%d listings created in %.0fs across %d cities and %d types.',
            $count, microtime(true) - $started, count(array_unique($cityPlan)), count($codes)
        ));
        $this->line('Recorded in storage/app/' . $this->logFile . ' (remove with --remove).');

        return self::SUCCESS;
    }

    protected function flush(array &$rows, array &$slugs, array &$record): void
    {
        if (! $rows) {
            return;
        }

        DB::transaction(function () use ($rows, $slugs) {
            DB::table('re_properties')->insert($rows);
            DB::table('slugs')->insert($slugs);
        });

        $ids = array_column($rows, 'id');
        $record['property_ranges'][] = [min($ids), max($ids)];
        $rows = [];
        $slugs = [];
    }

    /** Address the way the wizard builds it: narrowest typed part first. */
    protected function address(array $details, array $city): string
    {
        $parts = array_filter([
            $details['loc_street'] ?? null, $details['loc_sub_sector'] ?? null, $details['loc_sector'] ?? null,
            $details['loc_project'] ?? null, $city['name'], $details['loc_province'] ?? null, 'Pakistan',
        ]);

        return Str::limit(implode(', ', array_unique($parts)), 255, '');
    }

    /** The type's description template filled in, like the wizard does; a short text when there's none. */
    protected function describe(array $row, array $details, Category $category, Currency $currency, array $city, array $area, $template): string
    {
        if ($template) {
            $property = new Property();
            $property->forceFill(array_merge($row, ['details' => $details]));
            $property->setRelation('category', $category);
            $property->setRelation('currency', $currency);
            $property->setRelation('city', (object) ['name' => $city['name']]);
            $property->setRelation('cityArea', (object) ['city_area_name' => $area['name']]);

            $text = DescriptionTemplate::render($property, (string) $template->detail);
            if ($text !== '') {
                return $text;
            }
        }

        return "{$row['name']}. Located in {$area['name']}, {$city['name']}. Contact the agent for details and a viewing.";
    }

    // ------------------------------------------------------------------
    // Photos
    // ------------------------------------------------------------------

    /** The sample property photos copied to storage/properties/seed with their thumbnails. */
    protected function propertyImagePool(array &$record): array
    {
        $source = database_path('seeders/files/properties');
        $disk = Storage::disk('public');
        $pool = [];

        foreach (File::files($source) as $file) {
            if (! in_array(Str::lower($file->getExtension()), ['jpg', 'jpeg', 'png', 'webp'], true)) {
                continue;
            }

            $path = 'properties/seed/' . $file->getFilename();
            if (! $disk->exists($path)) {
                $disk->put($path, File::get($file->getPathname()));
                foreach (\RvMedia::getSizes() as $size) {
                    [$width, $height] = array_map('intval', explode('x', $size));
                    $this->thumbnail($disk->path($path), $disk->path($this->sizedPath($path, $size)), $width, $height);
                }
                $record['files'][] = $path;
            }
            $pool[] = $path;
        }

        return $pool;
    }

    protected function sizedPath(string $path, string $size): string
    {
        return preg_replace('/\.([a-z0-9]+)$/i', '-' . $size . '.$1', $path);
    }

    /** Cover-crop $src to $width x $height (what RvMedia's thumbnails look like). */
    protected function thumbnail(string $src, string $dest, int $width, int $height): void
    {
        $image = @imagecreatefromstring((string) file_get_contents($src));
        if (! $image) {
            return;
        }

        $sw = imagesx($image);
        $sh = imagesy($image);
        $scale = max($width / $sw, $height / $sh);
        $cw = (int) round($width / $scale);
        $ch = (int) round($height / $scale);

        $thumb = imagecreatetruecolor($width, $height);
        imagecopyresampled($thumb, $image, 0, 0, (int) (($sw - $cw) / 2), (int) (($sh - $ch) / 2), $width, $height, $cw, $ch);
        imagejpeg($thumb, $dest, 82);
        imagedestroy($thumb);
        imagedestroy($image);
    }

    protected function pickImages(array $pool): array
    {
        $keys = (array) array_rand($pool, min(mt_rand(3, 6), count($pool)));
        shuffle($keys);

        return array_values(array_map(fn ($key) => $pool[$key], $keys));
    }

    // ------------------------------------------------------------------
    // Members and agents
    // ------------------------------------------------------------------

    protected function cnic(array &$taken): string
    {
        do {
            $cnic = mt_rand(10000, 99999) . '-' . mt_rand(1000000, 9999999) . '-' . mt_rand(1, 9);
        } while (isset($taken[$cnic]));

        return $taken[$cnic] = $cnic;
    }

    /** Ids of members to own listings - existing ones, topped up to $wanted. */
    protected function ensureMembers(int $wanted, array &$record): array
    {
        $table = (new Member())->getTable();
        $ids = DB::table($table)->pluck('id')->all();
        $taken = array_flip(DB::table($table)->whereNotNull('cnic')->pluck('cnic')->all());
        $password = Hash::make(Str::random(40)); // nobody signs in as these
        $batch = Str::lower(Str::random(5));
        $rows = [];

        for ($i = count($ids); $i < $wanted; $i++) {
            $female = mt_rand(1, 100) <= 35;
            $first = $this->factory->pick($female ? self::FEMALE_NAMES : self::MALE_NAMES);
            $last = $this->factory->pick(self::LAST_NAMES);
            $rows[] = [
                'full_name' => "{$first} {$last}",
                'email' => Str::lower("{$first}.{$last}.{$batch}{$i}@seed.gpls.test"),
                'mobile_no' => '923' . mt_rand(0, 4) . mt_rand(1000000, 9999999),
                'cnic' => $this->cnic($taken),
                'password' => $password,
                'email_verified' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table($table)->insert($chunk);
            $new = DB::table($table)->whereIn('email', array_column($chunk, 'email'))->pluck('id')->all();
            $ids = array_merge($ids, $new);
            $record['members'] = array_merge($record['members'], $new);
        }

        return $ids;
    }

    /**
     * Agents grouped by city id - existing agents stay where they are; new
     * ones (topping up to $wanted) are spread over the cities by weight, each
     * with specialties and spoken languages.
     */
    protected function ensureAgents(int $wanted, array $cities, array $provinceOf, $categories, array &$record): array
    {
        $table = (new Account())->getTable();
        $existing = DB::table($table)->get(['id', 'city_id']);
        $taken = array_flip(DB::table($table)->whereNotNull('cnic')->pluck('cnic')->all());
        $password = Hash::make(Str::random(40));
        $languages = DB::table('re_spoken_languages')->pluck('id', 'name');
        $specialtyIds = array_values(array_unique(array_merge(
            $categories->pluck('id')->all(),
            Category::query()->whereIn('id', $categories->pluck('parent_id')->filter()->all())->pluck('id')->all()
        )));
        $offered = array_intersect($specialtyIds, OfferedCategories::ids());
        $specialtyIds = $offered ?: $specialtyIds;

        $byCity = [];
        foreach ($existing as $agent) {
            $byCity[(int) $agent->city_id][] = $agent->id;
        }

        // Share of new agents per city, by weight (at least one per city).
        $toCreate = max(0, $wanted - $existing->count());
        $slots = [];
        if ($toCreate > 0) {
            foreach ($cities as $index => $city) {
                $slots[] = $index;
            }
            $slots = array_merge($slots, $this->factory->allocate($cities, max(0, $toCreate - count($slots))));
            $slots = array_slice($slots, 0, $toCreate);
        }

        foreach ($slots as $i => $cityIndex) {
            $city = $cities[$cityIndex];
            $area = $city['areas'][array_rand($city['areas'])];
            $female = mt_rand(1, 100) <= 30;
            $first = $this->factory->pick($female ? self::FEMALE_NAMES : self::MALE_NAMES);
            $last = $this->factory->pick(self::LAST_NAMES);
            $username = Str::slug("{$first}-{$last}") . '-' . Str::lower(Str::random(4));

            $id = DB::table($table)->insertGetId([
                'first_name' => $first,
                'last_name' => $last,
                'email' => Str::lower("{$username}@seed.gpls.test"),
                'username' => $username,
                'password' => $password,
                'phone' => '+923' . mt_rand(0, 4) . mt_rand(1000000, 9999999),
                'cnic' => $this->cnic($taken),
                'gender' => $female ? 'female' : 'male',
                'years_of_experience' => mt_rand(1, 25),
                'description' => "Property consultant based in {$city['name']}, helping buyers, sellers and tenants across {$area['name']} and nearby areas.",
                'city_id' => $city['id'],
                'city_area_id' => $area['id'],
                'confirmed_at' => now(),
                'locale' => mt_rand(1, 100) <= 20 ? 'ur' : 'en',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // 2-6 specialties.
            $picked = (array) array_rand(array_flip($specialtyIds), min(count($specialtyIds), mt_rand(2, 6)));
            DB::table('re_account_categories')->insert(array_map(fn ($categoryId) => ['account_id' => $id, 'category_id' => $categoryId], $picked));

            // Urdu + English + the province's language.
            $spoken = array_filter([
                $languages['Urdu'] ?? null,
                $languages['English'] ?? null,
                $languages[self::PROVINCE_LANGUAGE[$provinceOf[$city['name']] ?? ''] ?? ''] ?? null,
            ]);
            DB::table('re_account_spoken_languages')->insert(array_map(fn ($languageId) => ['account_id' => $id, 'spoken_language_id' => $languageId], array_values(array_unique($spoken))));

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
            'property_ranges' => (array) ($data['property_ranges'] ?? []),
            'members' => (array) ($data['members'] ?? []),
            'agents' => (array) ($data['agents'] ?? []),
            'files' => (array) ($data['files'] ?? []),
        ];
    }

    protected function writeLog(array $record): void
    {
        foreach (['members', 'agents', 'files'] as $key) {
            $record[$key] = array_values(array_unique($record[$key]));
        }

        Storage::disk('local')->put($this->logFile, json_encode($record));
    }

    protected function forgetCaches(): void
    {
        foreach (['home_meet_agents_v2', 'agent_directory_stats', 'public_category_tree', 'public_categories_flat', 'search_bar_category_tree_v1'] as $key) {
            Cache::forget($key);
        }
        OfferedCategories::forget();
    }

    protected function remove(): int
    {
        $record = $this->readLog();
        $propertyCount = array_sum(array_map(fn ($r) => $r[1] - $r[0] + 1, $record['property_ranges']));

        if (! $propertyCount && ! $record['members'] && ! $record['agents']) {
            $this->info('Nothing recorded to remove.');

            return self::SUCCESS;
        }

        if (! $this->confirm(sprintf(
            'Permanently delete %d seeded listings, %d members and %d agents?',
            $propertyCount, count($record['members']), count($record['agents'])
        ), true)) {
            return self::SUCCESS;
        }

        foreach ($record['property_ranges'] as [$from, $to]) {
            DB::table('slugs')->where('reference_type', Property::class)->whereBetween('reference_id', [$from, $to])->delete();
            DB::table('re_properties')->whereBetween('id', [$from, $to])->delete();
        }

        foreach (array_chunk($record['agents'], 500) as $ids) {
            DB::table('re_account_categories')->whereIn('account_id', $ids)->delete();
            DB::table('re_account_spoken_languages')->whereIn('account_id', $ids)->delete();
            DB::table('re_accounts')->whereIn('id', $ids)->delete();
        }

        foreach (array_chunk($record['members'], 500) as $ids) {
            DB::table((new Member())->getTable())->whereIn('id', $ids)->delete();
        }

        $disk = Storage::disk('public');
        foreach ($record['files'] as $path) {
            $disk->delete($path);
            foreach (\RvMedia::getSizes() as $size) {
                $disk->delete($this->sizedPath($path, $size));
            }
        }

        Storage::disk('local')->delete($this->logFile);
        $this->forgetCaches();

        $this->info("{$propertyCount} listings and everything seeded with them removed.");

        return self::SUCCESS;
    }
}
