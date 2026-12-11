<?php

namespace App\Http\Controllers\Platform;

use App\Actions\Organizations\ChangeOrganizationStatus;
use App\Actions\Organizations\CreateOrganization;
use App\Actions\Organizations\UpdateOrganization;
use App\Http\Controllers\Controller;
use App\Http\Requests\OrganizationProfileRequest;
use App\Http\Requests\Platform\StoreOrganizationRequest;
use App\Http\Requests\ReasonRequest;
use App\Models\BusinessType;
use App\Models\Organization;
use App\Models\User;
use App\Support\Validation\FormOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform management of organizations (tenants). Organization data only: customer records
 * are never loaded here.
 */
class OrganizationController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('platform/organizations/create', [
            'businessTypes' => BusinessType::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'description']),
            'timezones' => FormOptions::timezones(),
            'countries' => FormOptions::countries(),
            'defaults' => [
                'timezone' => config('crm.defaults.timezone'),
                'default_country' => config('crm.defaults.country'),
                'settings' => FormOptions::settings(),
            ],
        ]);
    }

    public function store(StoreOrganizationRequest $request, CreateOrganization $create): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();

        $organization = $create->handle(Arr::except($data, ['admin']), Arr::except($data['admin'], ['password_confirmation']), $actor);

        return redirect()->route('platform.dashboard')
            ->with('success', __(':name was created with its first Client Admin.', ['name' => $organization->name]));
    }

    public function edit(Organization $organization): Response
    {
        return Inertia::render('platform/organizations/edit', [
            'organization' => [
                ...FormOptions::organizationProfile($organization),
                'business_type' => $organization->businessType()->value('name'),
                'suspended_at' => $organization->suspended_at?->toIso8601String(),
            ],
            'timezones' => FormOptions::timezones(),
            'countries' => FormOptions::countries(),
        ]);
    }

    public function update(OrganizationProfileRequest $request, Organization $organization, UpdateOrganization $update): RedirectResponse
    {
        $update->handle($organization, $request->validated());

        return back()->with('success', __('Organization saved.'));
    }

    public function suspend(ReasonRequest $request, Organization $organization, ChangeOrganizationStatus $status): RedirectResponse
    {
        $status->suspend($organization, $request->string('reason')->toString());

        return back()->with('success', __(':name is suspended. Its users were signed out.', ['name' => $organization->name]));
    }

    public function reactivate(ReasonRequest $request, Organization $organization, ChangeOrganizationStatus $status): RedirectResponse
    {
        $status->reactivate($organization, $request->string('reason')->toString());

        return back()->with('success', __(':name is active again.', ['name' => $organization->name]));
    }
}
