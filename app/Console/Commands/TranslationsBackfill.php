<?php

namespace App\Console\Commands;

use App\Support\DbTranslation\DbTranslator;
use App\Support\DbTranslation\TextSegments;
use App\Support\DbTranslation\TranslatableSources;
use Illuminate\Console\Command;

/**
 * Queues all existing translatable content (run once after deploying; new
 * and edited content is queued automatically when saved).
 */
class TranslationsBackfill extends Command
{
    protected $signature = 'translations:backfill
        {--model= : Only this model (class basename, e.g. Property) or "theme" for theme options}';

    protected $description = 'Queue all existing database content for machine translation';

    public function handle(DbTranslator $translator, TranslatableSources $sources): int
    {
        $count = 0;
        $chars = 0;
        $wholeHtmlLimit = (int) config('db-translation.whole_html_limit', 15000);

        $sources->each(function (string $text) use ($translator, &$count, &$chars, $wholeHtmlLimit) {
            if (!TextSegments::isWorthTranslating($text)) {
                return;
            }

            $translator->queue($text);
            $count++;
            $chars += TextSegments::build($text, $wholeHtmlLimit)->chars();
        }, $this->option('model'));

        $this->info("Queued {$count} text(s), about {$chars} characters per locale (identical texts are stored once).");
        $this->line('They will be translated by translations:process (runs every minute from the scheduler).');

        return self::SUCCESS;
    }
}
