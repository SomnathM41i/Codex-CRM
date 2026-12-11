<?php

namespace App\Actions\LeadConfig;

use App\Enums\LeadStage;
use App\Models\LeadStatus;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates a lead status.
 *
 *  - The slug is set once and never changes (it identifies the status in imports and code).
 *  - Built-in statuses (New, Converted, Lost) keep their stage and cannot be deactivated.
 *  - A status's stage cannot change while leads use it (it would silently close or reopen them).
 *  - Exactly one default status, which must be open and active.
 */
final class SaveLeadStatus
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{name: string, stage: string, color?: string|null, sort_order?: int|null, is_default?: bool, is_active?: bool}  $data
     */
    public function handle(?LeadStatus $status, array $data): LeadStatus
    {
        return DB::transaction(function () use ($status, $data) {
            $isNew = $status === null;
            $stage = LeadStage::from($data['stage']);
            $isDefault = (bool) ($data['is_default'] ?? false);
            $isActive = (bool) ($data['is_active'] ?? true);

            if ($status !== null) {
                $this->assertAllowedChange($status, $stage, $isDefault, $isActive);
            }

            if ($isDefault && ($stage !== LeadStage::Open || ! $isActive)) {
                throw ValidationException::withMessages(['is_default' => __('The default status must be an active, open status.')]);
            }

            $status ??= new LeadStatus(['slug' => Str::slug($data['name']), 'is_system' => false]);
            $status->fill([
                'name' => $data['name'],
                'stage' => $stage,
                'color' => $data['color'] ?? null,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'is_default' => $isDefault,
                'is_active' => $isActive,
            ]);

            [$old, $new] = AuditLogger::changes($status);

            if ($isDefault) {
                LeadStatus::query()->where('is_default', true)->whereKeyNot($status->getKey() ?? 0)->update(['is_default' => false]);
            }

            $status->save();

            if ($isNew || $new !== []) {
                $this->audit->record($isNew ? 'lead_status.created' : 'lead_status.updated', $status, $isNew ? [] : $old, $new);
            }

            return $status;
        });
    }

    private function assertAllowedChange(LeadStatus $status, LeadStage $stage, bool $isDefault, bool $isActive): void
    {
        $errors = [];

        if ($status->stage !== $stage && ($status->is_system || $status->leads()->exists())) {
            $errors['stage'] = $status->is_system
                ? __('The stage of a built-in status cannot change.')
                : __('Leads use this status, so its stage cannot change. Create a new status instead.');
        }

        if ($status->is_system && ! $isActive) {
            $errors['is_active'] = __('Built-in statuses cannot be deactivated.');
        }

        if ($status->is_default && ! $isDefault) {
            $errors['is_default'] = __('Choose another default status instead; there must always be one.');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
