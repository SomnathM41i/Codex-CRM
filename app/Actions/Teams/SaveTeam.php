<?php

namespace App\Actions\Teams;

use App\Models\Team;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Creates or updates a sales team. Deactivating a team keeps its members and history;
 * an inactive team simply cannot receive new assignments (Phase 6).
 */
final class SaveTeam
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{name: string, description?: string|null, is_active?: bool}  $data
     */
    public function handle(?Team $team, array $data): Team
    {
        return DB::transaction(function () use ($team, $data) {
            $isNew = $team === null;
            $team ??= new Team;
            $team->fill([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            [$old, $new] = AuditLogger::changes($team);

            if ($isNew || $new !== []) {
                $team->save();
                $this->audit->record($isNew ? 'team.created' : 'team.updated', $team, $isNew ? [] : $old, $new);
            }

            return $team;
        });
    }
}
