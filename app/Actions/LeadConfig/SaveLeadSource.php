<?php

namespace App\Actions\LeadConfig;

use App\Models\LeadSource;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates a lead source. Built-in sources (CSV Import, Manual Entry) are used by
 * the application itself and cannot be deactivated.
 */
final class SaveLeadSource
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{name: string, is_active?: bool}  $data
     */
    public function handle(?LeadSource $source, array $data): LeadSource
    {
        $isActive = (bool) ($data['is_active'] ?? true);

        if ($source !== null && $source->is_system && ! $isActive) {
            throw ValidationException::withMessages(['is_active' => __('Built-in sources cannot be deactivated.')]);
        }

        return DB::transaction(function () use ($source, $data, $isActive) {
            $isNew = $source === null;
            $source ??= new LeadSource(['slug' => Str::slug($data['name']), 'is_system' => false]);
            $source->fill(['name' => $data['name'], 'is_active' => $isActive]);

            [$old, $new] = AuditLogger::changes($source);
            $source->save();

            if ($isNew || $new !== []) {
                $this->audit->record($isNew ? 'lead_source.created' : 'lead_source.updated', $source, $isNew ? [] : $old, $new);
            }

            return $source;
        });
    }
}
