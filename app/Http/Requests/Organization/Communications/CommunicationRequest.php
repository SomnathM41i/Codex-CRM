<?php

namespace App\Http\Requests\Organization\Communications;

use App\Models\Lead;
use App\Models\LeadFollowup;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Calls, notes and follow-ups. A lead the user cannot see answers 404 before validation runs;
 * a visible lead they may not log activity on answers 403 (LeadPolicy::logCommunication).
 * Times come from <input type="datetime-local"> and are read in the organization's timezone.
 */
abstract class CommunicationRequest extends FormRequest
{
    public const TIME_FORMAT = 'Y-m-d\TH:i';

    public function authorize(): bool
    {
        $lead = $this->lead();
        abort_unless($lead !== null && Gate::allows('view', $lead), 404);

        return Gate::allows('logCommunication', $lead);
    }

    public function lead(): ?Lead
    {
        $lead = $this->route('lead');
        if ($lead instanceof Lead) {
            return $lead;
        }

        $followup = $this->route('followup');

        return $followup instanceof LeadFollowup ? Lead::query()->find($followup->lead_id) : null;
    }

    /** A datetime-local field as a UTC instant, or null when empty. */
    public function time(string $key): ?Carbon
    {
        $value = $this->input($key);
        if (! is_string($value) || $value === '') {
            return null;
        }

        /** @var User $user */
        $user = $this->user();
        $timezone = $user->organization->timezone ?? config('app.timezone');

        return Carbon::createFromFormat(self::TIME_FORMAT, $value, $timezone)?->setSecond(0)->utc();
    }

    protected function nullableText(string $key): ?string
    {
        $value = trim((string) $this->input($key, ''));

        return $value === '' ? null : $value;
    }

    /** Follow-up time: in the future and within the configured horizon. */
    protected function checkFollowupTime(Validator $validator, string $key): void
    {
        $at = $this->time($key);
        if ($at === null || $validator->errors()->has($key)) {
            return;
        }

        $max = (int) config('crm.communications.max_followup_days');
        if (! $at->isFuture()) {
            $validator->errors()->add($key, __('Choose a time in the future.'));
        } elseif ($at->greaterThan(now()->addDays($max))) {
            $validator->errors()->add($key, __('Choose a time within the next :days days.', ['days' => $max]));
        }
    }
}
