<?php

namespace App\Http\Middleware;

use App\Models\SupportSession;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Support views (decision N, §9). Only the platform user who opened the session, only while it
 * is open, only GET. Sets a READ-ONLY tenant context for the session's organization (models
 * refuse every write, Gate denies every non-view ability) and records every page view in the
 * organization's audit log, linked to the session.
 */
class EnterSupportSession
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $id = $request->route('supportSession');
        $session = $id instanceof SupportSession ? $id : SupportSession::query()->find((int) $id);

        abort_unless($user instanceof User && $session !== null && (int) $session->platform_user_id === (int) $user->id, 404);
        abort_unless(in_array($request->method(), ['GET', 'HEAD'], true), 403);

        if (! $session->isOpen()) {
            return redirect()->route('platform.support.index')->with('error', __('This support session has ended. Start a new one if you still need access.'));
        }

        $this->tenant->set((int) $session->organization_id, readOnly: true, supportSessionId: (int) $session->id);

        $this->audit->record('support.viewed', $session, [], array_filter([
            'page' => $request->route()?->getName(),
            'query' => $request->query() === [] ? null : $request->query(),
        ]), (int) $session->organization_id);

        Inertia::share('support', [
            'id' => $session->id,
            'organization' => $session->organization()->value('name'),
            'expires_at' => $session->expires_at->toIso8601String(),
        ]);

        return $next($request);
    }
}
