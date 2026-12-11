<?php

namespace App\Http\Controllers\Platform;

use App\Actions\Support\EndSupportSession;
use App\Actions\Support\StartSupportSession;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\SupportSession;
use App\Models\User;
use App\Support\Permissions\PlatformAbility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Starting, listing and ending support sessions (decision N, §9).
 * Platform data about organizations, so no tenant context here.
 */
class SupportSessionController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $everyone = Gate::forUser($user)->allows(PlatformAbility::VIEW_AUDIT) && $request->query('who') === 'all';

        $sessions = SupportSession::query()
            ->when(! $everyone, fn ($q) => $q->where('platform_user_id', $user->id))
            ->with(['organization:id,name,code', 'platformUser:id,name'])
            ->latest('id')->paginate(25)->withQueryString();

        $views = AuditLog::query()->where('action', 'support.viewed')
            ->whereIn('support_session_id', $sessions->pluck('id'))
            ->selectRaw('support_session_id, count(*) as total')->groupBy('support_session_id')
            ->pluck('total', 'support_session_id');

        return Inertia::render('platform/support/index', [
            'sessions' => $sessions->through(fn (SupportSession $s) => [
                'id' => $s->id,
                'organization' => $s->organization?->name,
                'by' => $s->platformUser?->name,
                'mine' => (int) $s->platform_user_id === (int) $user->id,
                'reason' => $s->reason,
                'ticket' => $s->ticket_reference,
                'started_at' => $s->started_at->toIso8601String(),
                'expires_at' => $s->expires_at->toIso8601String(),
                'ended_at' => $s->ended_at?->toIso8601String(),
                'open' => $s->isOpen(),
                'views' => (int) ($views[$s->id] ?? 0),
            ]),
            'who' => $everyone ? 'all' : 'mine',
            'canSeeAll' => Gate::forUser($user)->allows(PlatformAbility::VIEW_AUDIT),
            'organizations' => Organization::query()->orderBy('name')->get(['id', 'name', 'code'])
                ->map(fn (Organization $o) => ['id' => $o->id, 'name' => $o->name, 'code' => $o->code])->values(),
            'minutes' => (int) config('crm.support.session_minutes'),
        ]);
    }

    public function store(Request $request, StartSupportSession $start): RedirectResponse
    {
        $data = $request->validate([
            'organization_id' => ['required', 'integer', 'exists:organizations,id'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'ticket_reference' => ['nullable', 'string', 'max:100'],
        ]);

        $organization = Organization::query()->findOrFail($data['organization_id']);
        $session = $start->handle($this->user($request), $organization, $data['reason'], $data['ticket_reference'] ?? null, $request->ip(), $request->userAgent());

        return redirect()->route('platform.support.overview', $session)
            ->with('success', __('Read-only support access opened. The organization has been told, and every page you open is recorded.'));
    }

    public function end(Request $request, SupportSession $supportSession, EndSupportSession $end): RedirectResponse
    {
        abort_unless((int) $supportSession->platform_user_id === (int) $this->user($request)->id, 404);
        $end->handle($supportSession);

        return redirect()->route('platform.support.index')->with('success', __('Support access ended.'));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
