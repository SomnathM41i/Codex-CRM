<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Shared hosting: one cron line runs the scheduler every minute (PROJECT_ARCHITECTURE.md §10.2):
//   * * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
Schedule::command('crm:process-assignments')->everyMinute()->withoutOverlapping(10);
Schedule::command('crm:send-followup-reminders')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('crm:prune-exports')->hourly()->withoutOverlapping(30);
Schedule::command('crm:send-review-alerts')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('crm:prune-notifications')->dailyAt('02:30')->withoutOverlapping(60);

// Heartbeat for the deploy console ("is cron running?"). In-process and file-based: works before
// the database exists and on hosts without proc_open.
Schedule::call(fn () => Cache::store('file')->forever('crm:scheduler:heartbeat', now()->getTimestamp()))
    ->everyMinute()->name('crm:scheduler-heartbeat');

// Queue drain (exports, notification emails, imports): a short worker that exits when the queue is
// empty. Needs proc_open; otherwise use the second cron line from the deploy console.
if (config('crm.queue.drain_via_scheduler')) {
    Schedule::command('queue:work', ['--stop-when-empty' => true, '--max-time' => 50, '--memory' => 256, '--tries' => 3])
        ->everyMinute()->withoutOverlapping(2)->runInBackground();
}
