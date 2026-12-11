<?php

namespace App\Support\Notifications;

use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The words and link of a notification, in one place for the bell, the notifications page
 * and e-mail (§11). Works only from the stored data: no lead or customer details are looked up.
 */
final class NotificationPresenter
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{title: string, body: string|null, url: string}
     */
    public static function text(array $data, ?string $timezone = null): array
    {
        $count = (int) ($data['count'] ?? 0);
        $time = fn (mixed $iso) => is_string($iso) && $iso !== ''
            ? CarbonImmutable::parse($iso)->setTimezone($timezone ?? (string) config('app.timezone'))->format('j M, g:i A')
            : null;

        return match ($data['type'] ?? null) {
            NotificationTypes::LEADS_ASSIGNED => [
                'title' => ($data['kind'] ?? '') === 'manager_allocation'
                    ? trans_choice(':count lead was allocated to you|:count leads were allocated to you', $count)
                    : trans_choice(':count lead was assigned to you|:count leads were assigned to you', $count),
                'body' => trim(__('By :name.', ['name' => $data['by'] ?? __('an administrator')]).' '
                    .(isset($data['days']) ? __('You have :days days to work them.', ['days' => $data['days']]) : '')),
                'url' => route('leads.index'),
            ],
            NotificationTypes::ASSIGNMENTS_EXPIRING => [
                'title' => trans_choice(':count of your leads expires within :hours hours|:count of your leads expire within :hours hours', $count, ['hours' => $data['hours'] ?? 24]),
                'body' => ($first = $time($data['first_expiry'] ?? null)) ? __('The first one expires on :time. Log your calls before then.', ['time' => $first]) : null,
                'url' => route('leads.index', ['sort' => 'updated_at']),
            ],
            NotificationTypes::FOLLOWUPS_DUE_SOON => [
                'title' => trans_choice(':count follow-up is due soon|:count follow-ups are due soon', $count),
                'body' => ($first = $time($data['first_at'] ?? null)) ? __('The first one is at :time.', ['time' => $first]) : null,
                'url' => route('followups.index', ['tab' => ((int) ($data['parked'] ?? 0)) === $count && $count > 0 ? 'parked' : 'today']),
            ],
            NotificationTypes::FOLLOWUPS_OVERDUE => [
                'title' => trans_choice(':count follow-up is overdue|:count follow-ups are overdue', $count),
                'body' => (int) ($data['parked'] ?? 0) > 0
                    ? trans_choice(':count of them is on a lead waiting for review or on hold.|:count of them are on leads waiting for review or on hold.', (int) $data['parked'])
                    : null,
                'url' => route('followups.index', ['tab' => ((int) ($data['parked'] ?? 0)) === $count && $count > 0 ? 'parked' : 'overdue']),
            ],
            NotificationTypes::REVIEWS_WAITING => [
                'title' => trans_choice(':count lead is waiting for your review|:count leads are waiting for your review', $count),
                'body' => __('Their assignments ended (expired, revoked or the telecaller was deactivated). Decide whether to reassign, hold or return them to the pool.'),
                'url' => route('reviews.index'),
            ],
            NotificationTypes::CORRECTION_REVIEWED => [
                'title' => ($data['approved'] ?? false)
                    ? __('Your correction of :field was approved', ['field' => $data['field'] ?? __('a field')])
                    : __('Your correction of :field was rejected', ['field' => $data['field'] ?? __('a field')]),
                'body' => isset($data['note']) && $data['note'] !== '' ? __('Note: :note', ['note' => $data['note']]) : null,
                'url' => route('leads.show', (int) ($data['lead_id'] ?? 0)),
            ],
            NotificationTypes::IMPORT_FINISHED => [
                'title' => ($data['failed'] ?? false)
                    ? __('Your import of :file stopped', ['file' => $data['file'] ?? ''])
                    : __('Your import of :file has finished', ['file' => $data['file'] ?? '']),
                'body' => ($data['failed'] ?? false)
                    ? ($data['message'] ?? null)
                    : __(':imported leads imported, :skipped rows not imported.', ['imported' => number_format((int) ($data['imported'] ?? 0)), 'skipped' => number_format((int) ($data['skipped'] ?? 0))]),
                'url' => route('imports.show', (int) ($data['import_id'] ?? 0)),
            ],
            NotificationTypes::EXPORT_FINISHED => [
                'title' => ($data['failed'] ?? false) ? __('Your export could not be created') : __('Your export is ready'),
                'body' => ($data['failed'] ?? false)
                    ? ($data['message'] ?? null)
                    : trans_choice(':count row. Download it before :time; after that it is deleted.|:count rows. Download it before :time; after that it is deleted.', (int) ($data['rows'] ?? 0), [
                        'count' => number_format((int) ($data['rows'] ?? 0)), 'time' => $time($data['expires_at'] ?? null) ?? '—',
                    ]),
                'url' => route('exports.index'),
            ],
            NotificationTypes::SUPPORT_ACCESS => [
                'title' => __('Codex support opened read-only access to your organization'),
                'body' => __('Reason: :reason. Access ends at :time at the latest. Every page they open is recorded in your audit log.', [
                    'reason' => $data['reason'] ?? '—', 'time' => $time($data['expires_at'] ?? null) ?? '—',
                ]),
                'url' => route('audit-log.index', ['action' => 'support.']),
            ],
            default => ['title' => __('Notification'), 'body' => null, 'url' => route('dashboard')],
        };
    }

    /**
     * @return array<string, mixed>
     */
    public static function item(DatabaseNotification $notification, ?string $timezone = null): array
    {
        /** @var array<string, mixed> $data */
        $data = $notification->data;

        return [
            'id' => $notification->id,
            'type' => $data['type'] ?? null,
            ...self::text($data, $timezone),
            'read' => $notification->read_at !== null,
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }
}
