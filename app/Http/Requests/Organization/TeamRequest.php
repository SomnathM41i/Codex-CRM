<?php

namespace App\Http\Requests\Organization;

use App\Models\Team;
use App\Rules\TenantRule;
use Illuminate\Foundation\Http\FormRequest;

class TeamRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $team = $this->route('team');

        return [
            'name' => ['required', 'string', 'max:100', TenantRule::unique('teams', 'name')->ignore($team instanceof Team ? $team->getKey() : null)],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }
}
