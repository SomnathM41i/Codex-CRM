<?php

namespace App\Http\Controllers;

use App\Enums\LeadAssignmentState;
use App\Models\User;
use App\Queries\VisibleLeadsQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, VisibleLeadsQuery $visibleLeads): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        // Platform staff have no organization dashboard (and no tenant data).
        if ($user->isPlatformUser()) {
            return redirect()->route('platform.dashboard');
        }

        $byState = $visibleLeads->for($user)
            ->toBase()
            ->selectRaw('assignment_state, count(*) as total')
            ->groupBy('assignment_state')
            ->pluck('total', 'assignment_state');

        return Inertia::render('dashboard', [
            'leadSummary' => [
                'scope' => $visibleLeads->scope($user)->value,
                'total' => (int) $byState->sum(),
                'byState' => collect(LeadAssignmentState::cases())
                    ->map(fn (LeadAssignmentState $state) => [
                        'state' => $state->value,
                        'label' => $state->label(),
                        'total' => (int) ($byState[$state->value] ?? 0),
                    ])->values(),
            ],
        ]);
    }
}
