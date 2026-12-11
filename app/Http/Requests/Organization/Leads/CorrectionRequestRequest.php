<?php

namespace App\Http\Requests\Organization\Leads;

use App\Models\Lead;
use App\Models\User;
use App\Support\Leads\LeadFieldAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CorrectionRequestRequest extends FormRequest
{
    /** A lead the user cannot see answers 404 before validation runs. */
    public function authorize(): bool
    {
        $lead = $this->route('lead');
        abort_unless($lead instanceof Lead && Gate::allows('view', $lead), 404);

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Lead $lead */
        $lead = $this->route('lead');
        /** @var User $user */
        $user = $this->user();
        $fields = array_column(app(LeadFieldAccess::class)->correctableFields($user, $lead), 'value');

        return [
            'field' => ['required', 'string', Rule::in($fields)],
            'proposed_value' => ['required', 'string', 'max:1000'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
