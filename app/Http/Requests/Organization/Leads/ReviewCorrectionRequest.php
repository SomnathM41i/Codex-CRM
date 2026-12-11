<?php

namespace App\Http\Requests\Organization\Leads;

use App\Models\Lead;
use App\Models\LeadCorrectionRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ReviewCorrectionRequest extends FormRequest
{
    /** A request on a lead the reviewer cannot see answers 404 before validation runs. */
    public function authorize(): bool
    {
        $correction = $this->route('correction');
        $lead = $correction instanceof LeadCorrectionRequest ? Lead::query()->find($correction->lead_id) : null;
        abort_unless($lead !== null && Gate::allows('view', $lead), 404);

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'in:approve,reject'],
            // The telecaller sees why a request was turned down.
            'review_note' => ['nullable', 'required_if:decision,reject', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['review_note.required_if' => __('Tell the requester why the correction is rejected.')];
    }
}
