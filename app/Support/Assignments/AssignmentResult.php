<?php

namespace App\Support\Assignments;

use App\Models\LeadAssignmentBatch;

final readonly class AssignmentResult
{
    /**
     * @param  array<int, int>  $perRecipient  user id => leads given
     */
    public function __construct(
        public LeadAssignmentBatch $batch,
        public int $assigned,
        public int $requested,
        public array $perRecipient,
    ) {}

    public function skipped(): int
    {
        return max(0, $this->requested - $this->assigned);
    }
}
