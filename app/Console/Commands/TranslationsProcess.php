<?php

namespace App\Console\Commands;

use App\Support\DbTranslation\DbTranslator;
use App\Support\DbTranslation\Drivers\ProviderUnavailableException;
use App\Support\DbTranslation\Drivers\TranslatorDriver;
use App\Support\DbTranslation\TextSegments;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Translates queued database text (db_translations rows with status
 * "pending") through the configured provider. Runs every minute from the
 * scheduler (routes/console.php), so new content is translated within about
 * a minute with nobody involved.
 */
class TranslationsProcess extends Command
{
    protected $signature = 'translations:process
        {--limit= : Max rows to process this run (default: db-translation.batch_rows)}
        {--retry-failed : Reset failed rows to pending first}';

    protected $description = 'Machine-translate queued database content (db_translations)';

    public function handle(TranslatorDriver $driver): int
    {
        if ($this->option('retry-failed')) {
            $reset = DB::table(DbTranslator::TABLE)
                ->where('status', 'failed')
                ->update(['status' => 'pending', 'attempts' => 0, 'updated_at' => now()]);
            $this->info("Reset {$reset} failed row(s) to pending.");
        }

        if (!config('db-translation.enabled', true)) {
            $this->info('DB translation is disabled.');

            return self::SUCCESS;
        }

        if (!$driver->isConfigured()) {
            $this->line('No translation provider configured; rows stay pending.');

            return self::SUCCESS;
        }

        $budget = $this->monthlyBudget();
        $used = $this->usedThisMonth();

        if ($used >= $budget) {
            $this->warn("Monthly character budget reached ({$used}/{$budget}); waiting for next month.");

            return self::SUCCESS;
        }

        $rows = DB::table(DbTranslator::TABLE)
            ->where('status', 'pending')
            ->whereIn('locale', (array) config('db-translation.locales', []))
            ->orderBy('id')
            ->limit((int) ($this->option('limit') ?: config('db-translation.batch_rows', 200)))
            ->get(['id', 'hash', 'locale', 'source', 'attempts']);

        if ($rows->isEmpty()) {
            return self::SUCCESS;
        }

        $source = config('db-translation.source_locale', 'en');
        $wholeHtmlLimit = (int) config('db-translation.whole_html_limit', 15000);

        // Build every row's units, then group by (locale, html) so each
        // provider call is one mode and one target language.
        $segments = [];
        $groups = [];

        foreach ($rows as $row) {
            $seg = TextSegments::build($row->source, $wholeHtmlLimit);

            foreach ($seg->units as $i => $unit) {
                if (mb_strlen($unit['text']) > $driver->maxChars()) {
                    $this->markFailed($row, 'A single text piece is longer than the provider limit.', true);

                    continue 2;
                }
            }

            $segments[$row->id] = $seg;

            foreach ($seg->units as $i => $unit) {
                $groups[$row->locale . '|' . ($unit['html'] ? 1 : 0)][] = [$row->id, $i, $unit['text']];
            }
        }

        $translated = []; // rowId => [unitIndex => text]
        $failedRows = [];
        $sent = 0;
        // Keeps each run (one a minute) under the provider's per-minute
        // throttle; whatever doesn't fit is picked up by the next run.
        $perRun = (int) config('db-translation.max_chars_per_run', 30000);

        foreach ($groups as $groupKey => $items) {
            [$locale, $html] = explode('|', $groupKey);

            foreach ($this->chunk($items, $driver) as $batch) {
                $batch = array_values(array_filter($batch, fn ($item) => !isset($failedRows[$item[0]])));

                if (!$batch) {
                    continue;
                }

                $chars = array_sum(array_map(fn ($item) => mb_strlen($item[2]), $batch));

                if ($used + $sent + $chars > $budget) {
                    $this->warn('Monthly character budget would be exceeded; stopping for now.');

                    break 2;
                }

                if ($sent > 0 && $sent + $chars > $perRun) {
                    break 2; // per-minute limit: the rest goes in the next run
                }

                try {
                    $result = $driver->translate(array_column($batch, 2), $source, $locale, (bool) $html);
                } catch (ProviderUnavailableException $exception) {
                    // Key, rate-limit or outage problem, not the text's fault:
                    // leave everything pending without using up attempts.
                    report($exception);
                    $this->error($exception->getMessage());

                    break 2;
                } catch (Throwable $exception) {
                    report($exception);
                    $this->error($exception->getMessage());

                    foreach ($batch as $item) {
                        $failedRows[$item[0]] = true;
                    }

                    continue;
                }

                $sent += $chars;

                foreach ($batch as $n => $item) {
                    $translated[$item[0]][$item[1]] = $result[$n];
                }
            }
        }

        $done = 0;

        foreach ($rows as $row) {
            if (!isset($segments[$row->id])) {
                continue; // already marked failed above
            }

            if (isset($failedRows[$row->id])) {
                $this->markFailed($row, null, false);

                continue;
            }

            $seg = $segments[$row->id];
            $pieces = $translated[$row->id] ?? [];

            if (count($pieces) !== count($seg->units)) {
                continue; // budget stop: left pending for the next run
            }

            $value = $seg->assemble($pieces);

            DB::table(DbTranslator::TABLE)->where('id', $row->id)->update([
                'value' => $value,
                'status' => 'done',
                'billed_chars' => $seg->chars(),
                'translated_at' => now(),
                'updated_at' => now(),
            ]);

            Cache::forever(DbTranslator::cacheKey($row->locale, $row->hash), $value);
            $done++;
        }

        $this->info("Translated {$done} of {$rows->count()} row(s); {$sent} characters sent (" . ($used + $sent) . "/{$budget} this month).");

        return self::SUCCESS;
    }

    /**
     * Split items into provider-sized batches.
     *
     * @param  array<int, array{0: int, 1: int, 2: string}>  $items
     * @return array<int, array<int, array{0: int, 1: int, 2: string}>>
     */
    protected function chunk(array $items, TranslatorDriver $driver): array
    {
        $batches = [];
        $current = [];
        $chars = 0;

        foreach ($items as $item) {
            $len = mb_strlen($item[2]);

            if ($current && (count($current) >= $driver->maxItems() || $chars + $len > $driver->maxChars())) {
                $batches[] = $current;
                $current = [];
                $chars = 0;
            }

            $current[] = $item;
            $chars += $len;
        }

        if ($current) {
            $batches[] = $current;
        }

        return $batches;
    }

    protected function markFailed(object $row, ?string $reason, bool $permanent): void
    {
        $attempts = $row->attempts + 1;
        $failed = $permanent || $attempts >= (int) config('db-translation.max_attempts', 5);

        DB::table(DbTranslator::TABLE)->where('id', $row->id)->update([
            'attempts' => $attempts,
            'status' => $failed ? 'failed' : 'pending',
            'updated_at' => now(),
        ]);

        if ($reason) {
            $this->warn("Row {$row->id}: {$reason}");
        }
    }

    protected function monthlyBudget(): int
    {
        $configured = config('services.translator.monthly_char_budget');

        if ($configured !== null && $configured !== '') {
            return (int) $configured;
        }

        $driver = config('services.translator.driver', 'null');

        return (int) (config('db-translation.default_budgets.' . $driver) ?? 0);
    }

    protected function usedThisMonth(): int
    {
        return (int) DB::table(DbTranslator::TABLE)
            ->where('translated_at', '>=', now()->startOfMonth())
            ->sum('billed_chars');
    }
}
