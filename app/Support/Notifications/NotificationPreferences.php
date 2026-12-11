<?php

namespace App\Support\Notifications;

use App\Models\User;

/**
 * A user's e-mail choices per notification type, on top of the defaults in NotificationTypes.
 * Stored as users.notification_preferences = {"mail": {"type": bool}}.
 */
final class NotificationPreferences
{
    /** @return array<string, bool> type => e-mail on */
    public static function mail(User $user): array
    {
        $stored = $user->notification_preferences['mail'] ?? [];
        $result = [];
        foreach (NotificationTypes::all() as $type) {
            $result[$type] = NotificationTypes::required($type)
                || (is_array($stored) && array_key_exists($type, $stored) ? (bool) $stored[$type] : NotificationTypes::mailByDefault($type));
        }

        return $result;
    }

    public static function wantsMail(User $user, string $type): bool
    {
        return $user->isActive()
            && $user->email !== ''
            && (self::mail($user)[$type] ?? false);
    }

    /**
     * @param  array<string, mixed>  $choices  type => bool; unknown types are ignored
     */
    public static function save(User $user, array $choices): void
    {
        $mail = [];
        foreach (NotificationTypes::all() as $type) {
            if (! NotificationTypes::required($type) && array_key_exists($type, $choices)) {
                $mail[$type] = (bool) $choices[$type];
            }
        }

        $user->forceFill(['notification_preferences' => ['mail' => $mail]])->save();
    }
}
