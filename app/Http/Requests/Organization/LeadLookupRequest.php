<?php

namespace App\Http\Requests\Organization;

use App\Enums\LeadStage;
use App\Rules\TenantRule;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Lead statuses, sources and categories share one request; each subclass names its table.
 * Names must be unique per organization, and so must the slug derived from a new name.
 */
abstract class LeadLookupRequest extends FormRequest
{
    /** status | source | category (also the route parameter name). */
    abstract protected function kind(): string;

    abstract protected function table(): string;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $kind = $this->kind();
        $table = $this->table();
        $model = $this->route($kind);
        $model = $model instanceof Model ? $model : null;
        $organizationId = (int) app(TenantContext::class)->id();

        $rules = [
            'name' => [
                'required', 'string', 'max:60',
                TenantRule::unique($table, 'name')->ignore($model?->getKey()),
                function (string $attribute, mixed $value, Closure $fail) use ($table, $model, $organizationId) {
                    $slug = Str::slug((string) $value);

                    if ($slug === '') {
                        $fail(__('The name must contain letters or numbers.'));
                    } elseif ($model === null && DB::table($table)->where('organization_id', $organizationId)->where('slug', $slug)->exists()) {
                        $fail(__('A very similar name already exists.'));
                    }
                },
            ],
            'is_active' => ['boolean'],
        ];

        if ($kind !== 'source') {
            $rules['color'] = ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'];
            $rules['sort_order'] = ['nullable', 'integer', 'min:0', 'max:65535'];
        }

        if ($kind === 'status') {
            $rules['stage'] = ['required', Rule::enum(LeadStage::class)];
            $rules['is_default'] = ['boolean'];
        }

        return $rules;
    }
}
