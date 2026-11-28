<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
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

// Queue worker for hosting without supervisor (cPanel): the server cron runs
// `schedule:run` every minute, which starts a short-lived worker that drains
// the queue (emails, image jobs) and exits before the next minute's run.
// withoutOverlapping() keeps two workers from running at once if a batch
// takes longer than expected. A no-op while QUEUE_CONNECTION=sync.
// Each processed job (RUNNING/DONE/FAIL lines) is appended to
// storage/logs/queue-worker.log - `tail -f` it to watch the queue.
Schedule::command('queue:work --stop-when-empty --tries=3 --max-time=50')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/queue-worker.log'));
