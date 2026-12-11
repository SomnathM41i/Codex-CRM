<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Auth\Impersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ImpersonationController extends Controller
{
    public function __construct(private readonly Impersonation $impersonation) {}

    /** Client Admin → "Log in as" a staff member ({user} resolves inside the admin's organization only). */
    public function store(Request $request, User $user): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        abort_if($this->impersonation->active($request), 403, __('Return to your own account first.'));

        $refusal = $this->impersonation->refusal($actor, $user);
        if ($refusal !== null) {
            return back()->with('error', $refusal);
        }

        $this->impersonation->start($request, $actor, $user);

        return redirect()->route('dashboard')
            ->with('success', __('You are now logged in as :name.', ['name' => $user->name]));
    }

    /** "Return to my account". */
    public function destroy(Request $request): RedirectResponse
    {
        if (! $this->impersonation->active($request)) {
            return redirect()->route('dashboard');
        }

        if (! $this->impersonation->stop($request)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        return redirect()->route('users.index')->with('success', __('You are back in your own account.'));
    }
}
