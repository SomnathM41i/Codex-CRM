<?php

namespace App\Http\Requests\Organization\Communications;

use App\Enums\CallOutcome;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class LogCallRequest extends CommunicationRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'called_at' => ['nullable', 'date_format:'.self::TIME_FORMAT],
            'duration_seconds' => ['nullable', 'integer', 'min:0', 'max:'.(int) config('crm.communications.max_call_seconds')],
            'outcome' => ['required', Rule::enum(CallOutcome::class)],
            'customer_response' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'complete_followup_id' => ['nullable', 'integer'],
            'next_followup_at' => ['nullable', 'date_format:'.self::TIME_FORMAT],
            'next_followup_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<int, \Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator) {
            $at = $this->time('called_at');
            if ($at !== null && ! $validator->errors()->has('called_at')) {
                $days = (int) config('crm.communications.max_backdate_days');
                if ($at->greaterThan(now()->addMinute())) {
                    $validator->errors()->add('called_at', __('A call cannot be in the future.'));
                } elseif ($at->lessThan(now()->subDays($days))) {
                    $validator->errors()->add('called_at', __('Calls can be logged up to :days days back.', ['days' => $days]));
                }
            }
            $this->checkFollowupTime($validator, 'next_followup_at');
        }];
    }

    /**
     * @return array{called_at: Carbon, duration_seconds: int, outcome: CallOutcome, customer_response: ?string, notes: ?string, complete_followup_id: ?int, next_followup_at: ?Carbon, next_followup_notes: ?string}
     */
    public function toCall(): array
    {
        return [
            'called_at' => $this->time('called_at') ?? now()->setSecond(0),
            'duration_seconds' => (int) $this->input('duration_seconds', 0),
            'outcome' => CallOutcome::from((string) $this->input('outcome')),
            'customer_response' => $this->nullableText('customer_response'),
            'notes' => $this->nullableText('notes'),
            'complete_followup_id' => $this->filled('complete_followup_id') ? (int) $this->input('complete_followup_id') : null,
            'next_followup_at' => $this->time('next_followup_at'),
            'next_followup_notes' => $this->nullableText('next_followup_notes'),
        ];
    }
}
