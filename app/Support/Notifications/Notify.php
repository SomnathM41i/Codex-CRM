<?php

namespace App\Support\Notifications;

use App\Models\User;
use App\Notifications\CrmNotification;

/**
 * Sends a CRM notification to users of the notification's own organization only. Users are not
 * tenant-scoped, so the organization filter is explicit; inactive users are skipped.
 */
final class Notify
{
    /**
     * @param  iterable<int>|int  $userIds
     */
    public static function users(iterable|int $userIds, CrmNotification $notification): int
    {
        $ids = is_int($userIds) ? [$userIds] : array_values(array_unique(array_map('intval', [...$userIds])));
        if ($ids === []) {
            return 0;
        }

        $users = User::query()->where('organization_id', $notification->organizationId)->whereIn('id', $ids)->get()
            ->filter(fn (User $user) => $user->isActive());

        foreach ($users as $user) {
            $user->notify($notification);
        }

        return $users->count();
    }
}
