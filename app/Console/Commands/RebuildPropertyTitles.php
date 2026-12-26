<?php

namespace App\Console\Commands;

use Botble\RealEstate\Services\PropertySubmissionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Re-composes every listing's title (re_properties.name) from its typed
 * location and its type's number - "Plot No 123, Street 10, Block A,
 * Gulberg Greens, Islamabad" - the same way the wizard does on save
 * (PropertySubmissionService::composeTitle). Listings with no typed location
 * are left alone, and slugs (URLs) are not touched.
 *
 * Written straight to the table, so 50K titles don't each queue a machine
 * translation.
 *
 *   php artisan properties:rebuild-titles --dry-run
 *   php artisan properties:rebuild-titles
 *   ... --force on a server whose APP_ENV is production.
 */
class RebuildPropertyTitles extends Command
{
    protected $signature = 'properties:rebuild-titles
        {--dry-run : Show a sample of old -> new titles without saving}
        {--force : Allow running when APP_ENV is production (e.g. a dev server configured as production)}';

    protected $description = 'Rebuild listing titles from their number and typed location';

    public function handle(PropertySubmissionService $service): int
    {
        if (app()->environment('production') && ! $this->option('force')) {
            $this->error('APP_ENV is production - refusing to run. If this is a dev/staging server, re-run with --force.');

            return self::FAILURE;
        }

        DB::disableQueryLog();
        $dryRun = (bool) $this->option('dry-run');
        $codes = DB::table('re_categories')->whereNotNull('code')->pluck('code', 'id');

        $total = DB::table('re_properties')->count();
        $bar = $this->output->createProgressBar($total);
        $changed = 0;
        $samples = [];

        DB::table('re_properties')->orderBy('id')->select(['id', 'name', 'category_id', 'details'])
            ->chunkById(1000, function ($rows) use ($service, $codes, $dryRun, &$changed, &$samples, $bar) {
                // One transaction per chunk: committing 50K single updates is slow.
                DB::beginTransaction();
                foreach ($rows as $row) {
                    $bar->advance();
                    $details = (array) json_decode((string) $row->details, true);

                    $hasLocation = false;
                    foreach (['loc_street', 'loc_sub_sector', 'loc_sector', 'loc_project', 'loc_city', 'loc_district'] as $key) {
                        if (trim((string) ($details[$key] ?? '')) !== '') {
                            $hasLocation = true;

                            break;
                        }
                    }
                    if (! $hasLocation) {
                        continue;
                    }

                    $title = $service->composeTitle($details, $codes[$row->category_id] ?? null);
                    if ($title === '' || $title === $row->name) {
                        continue;
                    }

                    $changed++;
                    $code = $codes[$row->category_id] ?? '-';
                    if (count($samples[$code] ?? []) < 2) {
                        $samples[$code][] = [$row->id, $row->name, $title];
                    }
                    if (! $dryRun) {
                        DB::table('re_properties')->where('id', $row->id)->update(['name' => $title]);
                    }
                }
                DB::commit();
            });

        $bar->finish();
        $this->newLine(2);

        foreach ($samples as $code => $rows) {
            foreach ($rows as [$id, $old, $new]) {
                $this->line("[{$code}] #{$id}: {$old}");
                $this->line("    -> {$new}");
            }
        }

        $this->info(($dryRun ? 'Would change ' : 'Changed ') . $changed . ' of ' . $total . ' titles.');

        return self::SUCCESS;
    }
}
