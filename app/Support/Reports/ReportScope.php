<?php

namespace App\Support\Reports;

use App\Enums\ReportLevel;

/**
 * The slice of one organization a report covers. Built only by ReportAccess, from the
 * viewer's permissions and team memberships — never from request data alone.
 *
 *  - teamIds null: no team restriction (organization level without a team filter);
 *    an empty list matches nothing.
 *  - userId set: only this user's own work (own level).
 */
final class ReportScope
{
    /**
     * @param  list<int>|null  $teamIds
     */
    public function __construct(
        public readonly ReportLevel $level,
        public readonly int $organizationId,
        public readonly int $viewerId,
        public readonly ?array $teamIds = null,
        public readonly ?int $userId = null,
        public readonly ?int $teamFilter = null,
    ) {}

    public function isEmpty(): bool
    {
        return $this->level === ReportLevel::None || $this->teamIds === [];
    }

    /** Organization or team level: numbers about other people. */
    public function coversOthers(): bool
    {
        return in_array($this->level, [ReportLevel::Organization, ReportLevel::Team], true);
    }
}
