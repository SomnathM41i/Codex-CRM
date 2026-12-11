<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Queries\Dashboard\DashboardQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardQuery $dashboard): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        // Platform staff have no organization dashboard (and no tenant data).
        if ($user->isPlatformUser()) {
            return redirect()->route('platform.dashboard');
        }

        $timezone = $user->organization->timezone ?? (string) config('app.timezone');

        return Inertia::render('dashboard', $dashboard->for($user, $timezone));
    }
}
