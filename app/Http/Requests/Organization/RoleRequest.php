<?php

namespace App\Http\Requests\Organization;

use App\Models\Role;
use App\Support\Permissions\PermissionCatalogue;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RoleRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $role = $this->route('role');

        return [
            'name' => [
                'required', 'string', 'max:60',
                Rule::unique('roles', 'name')
                    ->where('organization_id', app(TenantContext::class)->id() ?? 0)
                    ->where('guard_name', PermissionCatalogue::GUARD)
                    ->ignore($role instanceof Role ? $role->getKey() : null),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in(PermissionCatalogue::names())],
        ];
    }
}
