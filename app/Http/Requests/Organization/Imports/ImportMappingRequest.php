<?php

namespace App\Http\Requests\Organization\Imports;

use App\Models\LeadImport;
use App\Rules\TenantRule;
use App\Support\Imports\ImportColumns;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ImportMappingRequest extends FormRequest
{
    private ?ImportColumns $columns = null;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $import = $this->route('import');
        $width = $import instanceof LeadImport ? count($import->headers['columns'] ?? []) : 0;

        return [
            'columns' => ['required', 'array', 'max:'.$width],
            'columns.*' => ['nullable', 'string', Rule::in($this->columns()->targetValues())],
            'lead_source_id' => ['required', 'integer', TenantRule::exists('lead_sources')->where('is_active', true)],
        ];
    }

    /** @return array<int, \Closure> */
    public function after(): array
    {
        return [function (Validator $validator) {
            $import = $this->route('import');
            $width = $import instanceof LeadImport ? count($import->headers['columns'] ?? []) : 0;
            $chosen = [];

            foreach ((array) $this->input('columns', []) as $index => $target) {
                if (! is_numeric($index) || (int) $index < 0 || (int) $index >= $width) {
                    $validator->errors()->add('columns', __('The mapping refers to a column that is not in the file.'));

                    return;
                }
                if ($target === null || $target === '') {
                    continue;
                }
                if (isset($chosen[$target])) {
                    $validator->errors()->add('columns.'.$index, __('Each field can be chosen for one column only.'));
                }
                $chosen[$target] = true;
            }

            foreach ($this->columns()->targets() as $target) {
                if ($target['required'] && ! isset($chosen[$target['value']])) {
                    $validator->errors()->add('columns', __('Choose the column that holds :field.', ['field' => $target['label']]));
                }
            }
        }];
    }

    /**
     * Mapped columns only: index => target.
     *
     * @return array<int, string>
     */
    public function mapping(): array
    {
        $mapping = [];
        foreach ((array) $this->validated('columns') as $index => $target) {
            if (is_string($target) && $target !== '') {
                $mapping[(int) $index] = $target;
            }
        }
        ksort($mapping);

        return $mapping;
    }

    private function columns(): ImportColumns
    {
        return $this->columns ??= new ImportColumns;
    }
}
