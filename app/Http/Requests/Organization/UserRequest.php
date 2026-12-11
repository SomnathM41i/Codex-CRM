<?php

namespace App\Http\Requests\Organization;

use App\Models\User;
use App\Support\Tenancy\TenantContext;
use App\Support\Validation\CommonRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $user = $this->route('user');
        $organizationId = app(TenantContext::class)->id();

        return [
            'name' => ['required', 'string', 'max:150'],
            // E-mail addresses are unique across the platform: they are the login name.
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user instanceof User ? $user->getKey() : null)],
            'phone' => CommonRules::phone(),
            // Roles have no tenant scope: the organization filter here is essential.
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')->where('organization_id', $organizationId ?? 0)],
            'password' => $user instanceof User ? ['prohibited'] : ['required', 'confirmed', Password::defaults()],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['role_id' => 'role'];
    }
}
