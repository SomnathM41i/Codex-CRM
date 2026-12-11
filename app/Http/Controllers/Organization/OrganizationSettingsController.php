<?php

namespace App\Http\Controllers\Organization;

use App\Actions\Organizations\UpdateOrganization;
use App\Http\Controllers\Controller;
use App\Http\Requests\OrganizationProfileRequest;
use App\Models\Organization;
use App\Support\Validation\FormOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Client Admin's own organization profile and assignment defaults.
 * The organization always comes from the signed-in user, never from the request.
 */
class OrganizationSettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('organization/settings', [
            'organization' => FormOptions::organizationProfile($this->organization($request)),
            'timezones' => FormOptions::timezones(),
            'countries' => FormOptions::countries(),
            'maxAssignmentDays' => (int) config('crm.organization_defaults.max_assignment_days'),
        ]);
    }

    public function update(OrganizationProfileRequest $request, UpdateOrganization $update): RedirectResponse
    {
        $update->handle($this->organization($request), $request->validated());

        return back()->with('success', __('Organization settings saved.'));
    }

    private function organization(Request $request): Organization
    {
        return Organization::query()->findOrFail($request->user()?->organization_id);
    }
}
