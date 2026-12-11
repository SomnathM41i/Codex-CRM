<?php

use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureOrganizationUser;
use App\Http\Middleware\EnsurePlatformUser;
use App\Http\Middleware\EnterSupportSession;
use App\Http\Middleware\GuardImpersonation;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\PermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Deployment console: no session, no database, no Inertia (works before the first
            // migration). Guarded by CRM_DEPLOY_KEY; see App\Http\Controllers\DeployController.
            Route::middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                SecurityHeaders::class,
            ])->group(base_path('routes/deploy.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);
        $middleware->preventRequestsDuringMaintenance(except: ['deploy', 'deploy/*']);

        // Both run BEFORE route-model binding: a blocked account must not reach any bound model,
        // and the tenant must be known before {lead} etc. resolve through the fail-closed
        // organization scope (otherwise every bound tenant model would 404). Insertion order is
        // kept: EnsureAccountActive, then ResolveTenant, then SubstituteBindings.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureAccountActive::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveTenant::class);

        $middleware->web(append: [
            EnsureAccountActive::class, // deactivated users / suspended organizations are signed out immediately
            ResolveTenant::class, // organization context from the authenticated user (must precede Inertia props)
            GuardImpersonation::class, // "log in as": re-checks the Client Admin behind the session
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            SecurityHeaders::class,
        ]);

        $middleware->alias([
            'organization' => EnsureOrganizationUser::class,
            'platform' => EnsurePlatformUser::class,
            'support' => EnterSupportSession::class,
            'permission' => PermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
