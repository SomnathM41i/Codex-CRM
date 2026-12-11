<?php

namespace App\Http\Requests\Organization\Communications;

use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/**
 * Schedule, complete, cancel or reschedule a follow-up. Which fields are required depends on
 * the route: scheduling and rescheduling need a time; cancelling needs a reason.
 */
class FollowupRequest extends CommunicationRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $name = (string) $this->route()?->getName();

        return match (true) {
            str_ends_with($name, '.cancel') => ['reason' => ['required', 'string', 'min:3', 'max:500']],
            str_ends_with($name, '.complete') => ['notes' => ['nullable', 'string', 'max:2000']],
            default => [
                'scheduled_at' => ['required', 'date_format:'.self::TIME_FORMAT],
                'notes' => ['nullable', 'string', 'max:2000'],
            ],
        };
    }

    /** @return array<int, \Closure(Validator): void> */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->checkFollowupTime($validator, 'scheduled_at')];
    }

    public function scheduledAt(): Carbon
    {
        return $this->time('scheduled_at') ?? throw new \LogicException('scheduled_at is validated as required.');
    }

    public function notes(): ?string
    {
        return $this->nullableText('notes');
    }

    public function reason(): string
    {
        return trim((string) $this->input('reason'));
    }
}
