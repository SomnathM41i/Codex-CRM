<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Organizations\CreateOrganization;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterOrganizationRequest;
use App\Models\BusinessType;
use App\Models\Organization;
use App\Models\User;
use App\Support\Validation\FormOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public sign-up: the organization and its Client Admin are created and active immediately (no
 * platform approval). The admin is signed in and must verify their email before the CRM opens.
 */
class OrganizationRegistrationController extends Controller
{
    public function create(): Response
    {
        abort_unless(config('crm.registration.enabled'), 404);

        return Inertia::render('auth/register-organization', [
            'businessTypes' => BusinessType::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'description']),
            'timezones' => FormOptions::timezones(),
            'countries' => FormOptions::countries(),
            'defaults' => [
                'timezone' => config('crm.defaults.timezone'),
                'default_country' => config('crm.defaults.country'),
            ],
        ]);
    }

    public function store(RegisterOrganizationRequest $request, CreateOrganization $create): RedirectResponse
    {
        abort_unless(config('crm.registration.enabled'), 404);

        $data = $request->validated();
        $admin = Arr::except($data['admin'], ['password_confirmation']);

        $organization = $create->handle([
            ...Arr::only($data, ['name', 'phone', 'address', 'timezone', 'default_country']),
            'email' => $admin['email'],
            'code' => $this->uniqueCode((string) $data['name']),
            'business_type_id' => (int) $data['business_type_id'],
            'settings' => FormOptions::settings(),
        ], $admin, actor: null, adminEmailVerified: false);

        $user = User::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->getKey())
            ->where('email', $admin['email'])
            ->firstOrFail();

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $user->sendEmailVerificationNotification();

        return redirect()->route('verification.notice');
    }

    /** Organization code from the name (e.g. "Shubh Vivah Pune" → SHUBHVIVAHPU), made unique. */
    private function uniqueCode(string $name): string
    {
        $base = substr(preg_replace('/[^A-Z0-9]/', '', strtoupper(Str::ascii($name))) ?: 'ORG', 0, 12);
        $code = $base;

        while (Organization::query()->withTrashed()->where('code', $code)->exists()) {
            $code = $base.'-'.strtoupper(Str::random(4));
        }

        return $code;
    }
}
