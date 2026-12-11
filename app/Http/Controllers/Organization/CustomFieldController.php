<?php

namespace App\Http\Controllers\Organization;

use App\Actions\CustomFields\SaveCustomField;
use App\Enums\CustomFieldAccess;
use App\Enums\CustomFieldType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\CustomFieldRequest;
use App\Models\CustomFieldDefinition;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomFieldController extends Controller
{
    public function index(): Response
    {
        $fields = CustomFieldDefinition::query()->where('entity', 'lead')->withCount('values')
            ->orderByRaw('archived_at is not null')->orderBy('sort_order')->orderBy('label')->get()
            ->map(fn (CustomFieldDefinition $f) => $this->present($f));

        return Inertia::render('organization/custom-fields/index', ['fields' => $fields]);
    }

    public function create(): Response
    {
        return Inertia::render('organization/custom-fields/form', ['field' => null, ...$this->options()]);
    }

    public function store(CustomFieldRequest $request, SaveCustomField $save): RedirectResponse
    {
        $field = $save->handle($request->user(), null, $request->validated());

        return redirect()->route('custom-fields.index')->with('success', __('Field :label created.', ['label' => $field->label]));
    }

    public function edit(CustomFieldDefinition $field): Response
    {
        $field->loadCount('values');

        return Inertia::render('organization/custom-fields/form', ['field' => $this->present($field), ...$this->options()]);
    }

    public function update(CustomFieldRequest $request, CustomFieldDefinition $field, SaveCustomField $save): RedirectResponse
    {
        $save->handle($request->user(), $field, $request->validated());

        return redirect()->route('custom-fields.index')->with('success', __('Field :label saved.', ['label' => $field->label]));
    }

    public function archive(Request $request, CustomFieldDefinition $field, SaveCustomField $save): RedirectResponse
    {
        $save->setArchived($field, true);

        return back()->with('success', __('Field :label archived. Existing values are kept.', ['label' => $field->label]));
    }

    public function restore(Request $request, CustomFieldDefinition $field, SaveCustomField $save): RedirectResponse
    {
        $save->setArchived($field, false);

        return back()->with('success', __('Field :label restored.', ['label' => $field->label]));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(CustomFieldDefinition $field): array
    {
        return [
            'id' => $field->id,
            'key' => $field->key,
            'label' => $field->label,
            'type' => $field->type->value,
            'options' => $field->options ?? [],
            'validation' => $field->validation ?? (object) [],
            'is_required' => $field->is_required,
            'is_filterable' => $field->is_filterable,
            'is_importable' => $field->is_importable,
            'telecaller_access' => $field->telecaller_access->value,
            'sort_order' => $field->sort_order,
            'archived' => $field->archived_at !== null,
            'values_count' => (int) $field->values_count,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function options(): array
    {
        return [
            'types' => array_map(fn (CustomFieldType $t) => ['value' => $t->value, 'label' => $t->label(), 'has_options' => $t->hasOptions()], CustomFieldType::cases()),
            'accessLevels' => CustomFieldAccess::options(),
        ];
    }
}
