<?php

namespace App\Policies;

use App\Enums\LeadVisibilityScope;
use App\Models\Lead;
use App\Models\User;
use App\Queries\VisibleLeadsQuery;
use App\Support\Tenancy\TenantContext;

/**
 * Record-level access to leads. Visibility itself is defined only in VisibleLeadsQuery;
 * write abilities additionally need the matching permission and a writable tenant context
 * (platform support mode is read-only).
 */
class LeadPolicy
{
    public function __construct(
        private readonly VisibleLeadsQuery $visibleLeads,
        private readonly TenantContext $tenant,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->visibleLeads->scope($user) !== LeadVisibilityScope::None;
    }

    public function view(User $user, Lead $lead): bool
    {
        return $this->visibleLeads->canSee($user, $lead);
    }

    public function create(User $user): bool
    {
        return $this->writable($user) && $user->checkPermissionTo('leads.create');
    }

    /** General details (status, temperature, category, custom fields). */
    public function update(User $user, Lead $lead): bool
    {
        return $this->writable($user)
            && $user->checkPermissionTo('leads.update')
            && $this->visibleLeads->canSee($user, $lead);
    }

    /** Identity fields: mobile, email, name (decision L). Others request a correction. */
    public function updateIdentity(User $user, Lead $lead): bool
    {
        return $this->writable($user)
            && $user->checkPermissionTo('leads.update_identity')
            && $this->visibleLeads->canSee($user, $lead);
    }

    public function delete(User $user, Lead $lead): bool
    {
        return $this->writable($user)
            && $user->checkPermissionTo('leads.delete')
            && $this->visibleLeads->canSee($user, $lead);
    }

    /**
     * Calls, notes and follow-ups: telecallers on leads they are working right now;
     * other staff with `communications.log` on any lead they can see.
     */
    public function logCommunication(User $user, Lead $lead): bool
    {
        if (! $this->writable($user)) {
            return false;
        }

        if ($this->visibleLeads->isWorking($user, $lead)) {
            return true;
        }

        return $user->checkPermissionTo('communications.log') && $this->visibleLeads->canSee($user, $lead);
    }

    private function writable(User $user): bool
    {
        return $user->organization_id !== null
            && $user->isActive()
            && ! $this->tenant->isReadOnly()
            && $this->tenant->id() === (int) $user->organization_id;
    }
}
