<?php

namespace App\Support\Auth;

use Illuminate\Support\Facades\DB;

/**
 * Ends every signed-in session of the given users: deletes their stored sessions
 * (database session driver) and invalidates "remember me" cookies.
 *
 * EnsureAccountActive already rejects inactive accounts on the next request whatever the
 * session driver; this removes the sessions themselves so nothing is left behind.
 */
final class SessionTerminator
{
    /**
     * @param  list<int>  $userIds
     */
    public function forUsers(array $userIds): void
    {
        if ($userIds === []) {
            return;
        }

        // A null remember token can never match a cookie (EloquentUserProvider::retrieveByToken).
        DB::table('users')->whereIn('id', $userIds)->update(['remember_token' => null]);

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->whereIn('user_id', $userIds)
                ->delete();
        }
    }
}
