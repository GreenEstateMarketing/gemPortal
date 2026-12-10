<?php

namespace App\Console\Commands;

use App\Support\Seeding\PakistanListingFactory;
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

    protected const OWNER_MEMBER = 'Ehsan Elahi';

    protected string $logFile = 'seeded/pakistan-properties.json';

    protected PakistanListingFactory $factory;

    public function handle(): int
    {
        $this->factory = new PakistanListingFactory();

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
        $images = $this->factory->imagePool();

        if (! $images) {
            $this->error('No existing listing photos on disk to reuse - nothing created.');

            return self::FAILURE;
        }

        $cities = $this->factory->ensureLocations();
        $plan = $this->factory->allocate($cities, $count);
        $slugService = new SlugService(app(SlugInterface::class));
        $createdIds = [];

        mt_srand(20261206);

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
                'images' => json_encode($this->factory->pickImages($images)),
                'documents' => '[]',
                'project_id' => 0,
                'country_id' => PakistanListingFactory::COUNTRY_ID,
                'state_id' => $city['state_id'],
                'city_id' => $city['id'],
                'city_area_id' => $area['id'],
                'location' => $listing['address'],
                'latitude' => round($area['lat'] + $this->factory->jitter(0.0065), 7),
                'longitude' => round($area['lng'] + $this->factory->jitter(0.0065), 7),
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
