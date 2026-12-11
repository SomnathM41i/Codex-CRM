<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Auth\Impersonation;
use App\Support\Permissions\PlatformAbility;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * Permissions are sent only so the UI can hide what a user cannot use: every route and
     * record is still authorized on the server.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => $user instanceof User ? $this->authProps($user) : ['user' => null],
            'organization' => $user instanceof User ? $this->organizationProps($user) : null,
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'warning' => $request->session()->get('warning'),
            ],
            'notifications' => $user instanceof User
                ? ['unread' => $user->unreadNotifications()->count(), 'poll' => (int) config('crm.notifications.poll_seconds')]
                : null,
            'impersonation' => $user instanceof User && $request->hasSession() && $request->session()->has(Impersonation::SESSION_KEY)
                ? ['impersonator' => User::query()->withoutGlobalScopes()->whereKey((int) $request->session()->get(Impersonation::SESSION_KEY))->value('name'), 'user' => $user->name]
                : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * Explicit user fields only (never the whole model).
     *
     * @return array<string, mixed>
     */
    private function authProps(User $user): array
    {
        $inOwnOrganization = $user->organization_id !== null
            && $this->tenant->id() === (int) $user->organization_id;

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
                'created_at' => $user->created_at?->toIso8601String(),
                'updated_at' => $user->updated_at?->toIso8601String(),
            ],
            'kind' => $user->isPlatformUser() ? 'platform' : 'organization',
            'roles' => $inOwnOrganization ? $user->getRoleNames()->values()->all() : [],
            'permissions' => $inOwnOrganization
                ? $user->getAllPermissions()->pluck('name')->sort()->values()->all()
                : [],
            'platformAbilities' => $user->isPlatformUser()
                ? array_values(array_filter(PlatformAbility::all(), fn (string $ability) => Gate::forUser($user)->allows($ability)))
                : [],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function organizationProps(User $user): ?array
    {
        $organization = $user->organization_id !== null ? $user->organization : null;

        return $organization === null ? null : [
            'id' => $organization->id,
            'name' => $organization->name,
            'code' => $organization->code,
            'timezone' => $organization->timezone,
        ];
    }
}
