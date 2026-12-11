<?php

namespace App\Support\Assignments;

use App\Enums\AssignmentBatchMethod;
use App\Enums\AssignmentKind;

/**
 * What one assign / allocate / distribute action asks for. Built by the request after
 * validation; AssignLeads re-checks everything against AssignmentAuthority.
 */
final readonly class AssignmentOrder
{
    public const SOURCE_POOL = 'pool';

    public const SOURCE_ALLOCATION = 'allocation';

    /**
     * @param  list<int>  $recipientIds  telecallers or managers, in rotation order
     * @param  list<int>|null  $leadIds  selection mode
     * @param  array<string, mixed>  $filters  quantity mode: lead list filters
     */
    public function __construct(
        public AssignmentKind $kind,
        public string $source,
        public AssignmentBatchMethod $method,
        public array $recipientIds = [],
        public ?int $rotationTeamId = null,
        public ?array $leadIds = null,
        public ?int $perRecipient = null,
        public array $filters = [],
        public ?int $days = null,
    ) {}

    public function isSelection(): bool
    {
        return $this->leadIds !== null;
    }
}
