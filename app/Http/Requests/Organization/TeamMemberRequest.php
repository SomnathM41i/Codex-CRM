<?php

namespace App\Http\Requests\Organization;

use App\Enums\TeamMemberRole;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TeamMemberRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Users have only a lenient scope, so the organization filter must be explicit here.
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')
                ->where('organization_id', (int) app(TenantContext::class)->id())
                ->whereNull('deleted_at')],
            'member_role' => ['required', Rule::enum(TeamMemberRole::class)],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['user_id' => 'person', 'member_role' => 'role in the team'];
    }
}
