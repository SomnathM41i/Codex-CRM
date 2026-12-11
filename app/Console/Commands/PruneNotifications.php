<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Daily (§10.2): deletes read notifications after keep_read_days and any notification after
 * keep_unread_days. Notifications are reminders, not records: the audit log and the lead
 * history keep what happened.
 */
class PruneNotifications extends Command
{
    protected $signature = 'crm:prune-notifications';

    protected $description = 'Delete old notifications';

    public function handle(): int
    {
        $read = DB::table('notifications')->whereNotNull('read_at')
            ->where('read_at', '<', now()->subDays((int) config('crm.notifications.keep_read_days')))->delete();
        $old = DB::table('notifications')
            ->where('created_at', '<', now()->subDays((int) config('crm.notifications.keep_unread_days')))->delete();

        $this->info('Deleted '.($read + $old).' old notifications.');

        return self::SUCCESS;
    }
}
