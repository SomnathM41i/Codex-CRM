<?php

namespace App\Http\Requests\Organization\Imports;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class UploadImportRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'file' => [
                'required', 'file',
                'max:'.((int) config('crm.imports.max_file_mb') * 1024),
                function (string $attribute, mixed $value, Closure $fail) {
                    $extension = $value instanceof UploadedFile ? strtolower($value->getClientOriginalExtension()) : '';
                    if ($extension === 'xls') {
                        $fail(__('Old .xls files are not supported. Open the file in Excel and save it as .xlsx or .csv.'));
                    } elseif (! in_array($extension, ['csv', 'xlsx'], true)) {
                        $fail(__('Upload a .xlsx or .csv file.'));
                    }
                },
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['file.max' => __('The file may not be larger than :mb MB.', ['mb' => config('crm.imports.max_file_mb')])];
    }
}
