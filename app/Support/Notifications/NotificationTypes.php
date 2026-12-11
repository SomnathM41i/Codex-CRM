<?php

namespace App\Support\Notifications;

/**
 * Every notification the CRM sends (§11), with its label for the settings screen and whether
 * it is e-mailed by default. In-app notifications are always on; only e-mail can be turned off.
 * "required" types are always e-mailed (transparency about support access).
 */
final class NotificationTypes
{
    public const LEADS_ASSIGNED = 'leads_assigned';

    public const ASSIGNMENTS_EXPIRING = 'assignments_expiring';

    public const FOLLOWUPS_DUE_SOON = 'followups_due_soon';

    public const FOLLOWUPS_OVERDUE = 'followups_overdue';

    public const REVIEWS_WAITING = 'reviews_waiting';

    public const CORRECTION_REVIEWED = 'correction_reviewed';

    public const IMPORT_FINISHED = 'import_finished';

    public const EXPORT_FINISHED = 'export_finished';

    public const SUPPORT_ACCESS = 'support_access';

    /** @var array<string, array{label: string, mail: bool, required?: bool}> */
    private const TYPES = [
        self::LEADS_ASSIGNED => ['label' => 'Leads are assigned or allocated to me', 'mail' => true],
        self::ASSIGNMENTS_EXPIRING => ['label' => 'My leads are about to expire', 'mail' => true],
        self::FOLLOWUPS_DUE_SOON => ['label' => 'A follow-up is due soon', 'mail' => false],
        self::FOLLOWUPS_OVERDUE => ['label' => 'Follow-ups are overdue', 'mail' => true],
        self::REVIEWS_WAITING => ['label' => 'Leads are waiting for my review', 'mail' => true],
        self::CORRECTION_REVIEWED => ['label' => 'My correction request was decided', 'mail' => false],
        self::IMPORT_FINISHED => ['label' => 'My import has finished', 'mail' => true],
        self::EXPORT_FINISHED => ['label' => 'My export is ready', 'mail' => true],
        self::SUPPORT_ACCESS => ['label' => 'Codex support opened access to our organization', 'mail' => true, 'required' => true],
    ];

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::TYPES);
    }

    public static function exists(string $type): bool
    {
        return isset(self::TYPES[$type]);
    }

    public static function label(string $type): string
    {
        return __(self::TYPES[$type]['label'] ?? $type);
    }

    public static function mailByDefault(string $type): bool
    {
        return self::TYPES[$type]['mail'] ?? false;
    }

    public static function required(string $type): bool
    {
        return self::TYPES[$type]['required'] ?? false;
    }
}
