<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->describe('Display an inspiring quote');

Schedule::command('geoip:update-db')->monthly();

// Exchange rates (USD base) from a free public feed, see config/services.php.
Schedule::command('currency:update-rates')->hourly()->withoutOverlapping(30);

// Queue worker for hosting without supervisor (cPanel): the server cron runs
// `schedule:run` every minute, which starts a short-lived worker that drains
// the queue (emails, image jobs) and exits before the next minute's run.
// withoutOverlapping() keeps two workers from running at once if a batch
// takes longer than expected. A no-op while QUEUE_CONNECTION=sync.
// Each processed job (RUNNING/DONE/FAIL lines) is appended to a per-day
// file, storage/logs/queue-worker-YYYY-MM-DD.log (same naming as the daily
// laravel-*.log). The date is picked fresh on every cron run, so files roll
// over at midnight on their own.
Schedule::command('queue:work --stop-when-empty --tries=3 --max-time=50')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/queue-worker-' . now()->format('Y-m-d') . '.log'));

// Machine translation of database content (English -> Urdu): anything a
// user or admin saves is queued by the TranslatesDbContent model trait and
// translated here within a minute. A no-op until a provider key is set
// (services.translator). Failed rows get a fresh set of retries daily, and
// translations of text that no longer exists are cleaned up weekly.
Schedule::command('translations:process')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/translations-' . now()->format('Y-m-d') . '.log'));
Schedule::command('translations:process --retry-failed --limit=1')->dailyAt('03:15');
Schedule::command('translations:prune')->weekly();

// Keep 14 days of queue-worker logs, matching the 'daily' log channel.
Schedule::call(function () {
    foreach (array_merge(File::glob(storage_path('logs/queue-worker-*.log')), File::glob(storage_path('logs/translations-*.log'))) as $file) {
        if (File::lastModified($file) < now()->subDays(14)->getTimestamp()) {
            File::delete($file);
        }
    }
})->name('prune-queue-worker-logs')->daily();
