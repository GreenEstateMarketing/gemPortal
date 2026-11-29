<?php

namespace App\Console\Commands;

use App\Support\DbTranslation\DbTranslator;
use App\Support\DbTranslation\TranslatableSources;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Deletes translations whose English text no longer exists anywhere (the
 * content was edited or deleted). Only rows untouched for --days are
 * removed, so text that is translated on first view (rather than from a
 * model) isn't churned.
 */
class TranslationsPrune extends Command
{
    protected $signature = 'translations:prune {--days=90} {--dry-run}';

    protected $description = 'Remove machine translations of text that no longer exists';

    public function handle(TranslatableSources $sources): int
    {
        $live = [];

        $sources->each(function (string $text) use (&$live) {
            $live[sha1($text)] = true;
        });

        $cutoff = now()->subDays((int) $this->option('days'));
        $deleted = 0;

        DB::table(DbTranslator::TABLE)
            ->where('updated_at', '<', $cutoff)
            ->orderBy('id')
            ->select(['id', 'hash', 'locale'])
            ->chunkById(1000, function ($rows) use (&$live, &$deleted) {
                $stale = $rows->filter(fn ($row) => !isset($live[$row->hash]));

                if ($stale->isEmpty()) {
                    return;
                }

                if (!$this->option('dry-run')) {
                    DB::table(DbTranslator::TABLE)->whereIn('id', $stale->pluck('id'))->delete();

                    foreach ($stale as $row) {
                        Cache::forget(DbTranslator::cacheKey($row->locale, $row->hash));
                    }
                }

                $deleted += $stale->count();
            });

        $this->info(($this->option('dry-run') ? 'Would delete ' : 'Deleted ') . "{$deleted} stale translation(s).");

        return self::SUCCESS;
    }
}
