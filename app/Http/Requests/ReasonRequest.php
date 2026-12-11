<?php

namespace App\Http\Requests;

use App\Support\Validation\CommonRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Status changes (suspend, deactivate, …) always need a reason for the audit log.
 */
class ReasonRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => CommonRules::reason()];
    }
}
