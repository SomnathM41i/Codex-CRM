<?php

namespace App\Notifications;

use App\Models\Organization;
use App\Models\User;
use App\Support\Notifications\NotificationPreferences;
use App\Support\Notifications\NotificationPresenter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base of every CRM notification (§11):
 *  - always stored for the bell (database channel, written at once: "sync");
 *  - e-mailed when the person wants this type by e-mail (NotificationPreferences), through the
 *    queue, so a slow mail server never slows a request or a cron run;
 *  - sent only after the surrounding transaction commits.
 * The words come from NotificationPresenter, from the stored data only.
 */
abstract class CrmNotification extends Notification implements ShouldQueue
{
    use Queueable;

    // Not readonly: a queued notification is restored from the subclass scope (PHP 8.2).
    public function __construct(public int $organizationId)
    {
        $this->afterCommit();
    }

    abstract public function type(): string;

    /** @return array<string, mixed> */
    abstract protected function payload(): array;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        $channels = ['database'];
        if ($notifiable instanceof User && NotificationPreferences::wantsMail($notifiable, $this->type())) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    /** @return array<string, string> */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['type' => $this->type(), 'organization_id' => $this->organizationId, ...$this->payload()];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $organization = Organization::query()->find($this->organizationId);
        $text = NotificationPresenter::text($this->toArray($notifiable), $organization?->timezone);

        $mail = (new MailMessage)
            ->subject(($organization !== null ? '['.$organization->name.'] ' : '').$text['title'])
            ->greeting(__('Hello :name,', ['name' => $notifiable instanceof User ? $notifiable->name : '']))
            ->line($text['title'].'.');

        if ($text['body'] !== null && $text['body'] !== '') {
            $mail->line($text['body']);
        }

        return $mail->action(__('Open the CRM'), $text['url'])
            ->line(__('You can choose which notifications you receive by e-mail under Settings → Notifications.'));
    }
}
