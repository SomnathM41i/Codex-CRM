<?php

namespace App\Actions\Support;

use App\Models\Organization;
use App\Models\SupportSession;
use App\Models\User;
use App\Notifications\SupportAccessStarted;
use App\Support\Audit\AuditLogger;
use App\Support\Notifications\Notify;
use App\Support\Permissions\PlatformAbility;
use App\Support\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Opens read-only, time-limited support access to one organization (decision N, §9).
 * A platform user has at most one open session: starting another ends the previous one.
 * The organization's audit viewers are told at once (in the app and by e-mail).
 */
final class StartSupportSession
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly TenantContext $tenant,
        private readonly EndSupportSession $end,
    ) {}

    public function handle(User $platformUser, Organization $organization, string $reason, ?string $ticket, ?string $ip, ?string $userAgent): SupportSession
    {
        if (! Gate::forUser($platformUser)->allows(PlatformAbility::SUPPORT_ACCESS)) {
            throw new AuthorizationException;
        }

        $session = DB::transaction(function () use ($platformUser, $organization, $reason, $ticket, $ip, $userAgent) {
            SupportSession::query()->where('platform_user_id', $platformUser->id)->whereNull('ended_at')
                ->where('expires_at', '>', now())->lockForUpdate()->get()
                ->each(fn (SupportSession $open) => $this->end->handle($open, 'replaced'));

            $now = now();
            $session = new SupportSession([
                'reason' => $reason,
                'ticket_reference' => $ticket,
                'started_at' => $now,
                'expires_at' => $now->addMinutes(max(1, (int) config('crm.support.session_minutes'))),
                'ip_address' => $ip,
                'user_agent' => $userAgent,
            ]);
            $session->forceFill(['platform_user_id' => $platformUser->id, 'organization_id' => $organization->id])->save();

            // Written for the organization, so its Client Admin sees it in their own audit log (OPEN-14).
            $this->audit->record('support.started', $session, [], [
                'reason' => $reason, 'ticket' => $ticket, 'expires_at' => $session->expires_at->toIso8601String(),
            ], (int) $organization->id);

            return $session;
        });

        $this->tenant->runAs((int) $organization->id, function () use ($organization, $session) {
            $viewers = User::query()->where('organization_id', $organization->id)->get()
                ->filter(fn (User $u) => $u->isActive() && $u->checkPermissionTo('audit.view'))
                ->modelKeys();
            Notify::users($viewers, new SupportAccessStarted((int) $organization->id, (int) $session->id, $session->reason, $session->expires_at->toIso8601String()));
        });

        return $session;
    }
}
