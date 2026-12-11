<?php

namespace App\Actions\LeadConfig;

use App\Models\LeadCategory;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates or updates a lead category (one category per lead, OPEN-10).
 */
final class SaveLeadCategory
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{name: string, color?: string|null, sort_order?: int|null, is_active?: bool}  $data
     */
    public function handle(?LeadCategory $category, array $data): LeadCategory
    {
        return DB::transaction(function () use ($category, $data) {
            $isNew = $category === null;
            $category ??= new LeadCategory(['slug' => Str::slug($data['name'])]);
            $category->fill([
                'name' => $data['name'],
                'color' => $data['color'] ?? null,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            [$old, $new] = AuditLogger::changes($category);
            $category->save();

            if ($isNew || $new !== []) {
                $this->audit->record($isNew ? 'lead_category.created' : 'lead_category.updated', $category, $isNew ? [] : $old, $new);
            }

            return $category;
        });
    }
}
