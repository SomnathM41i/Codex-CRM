<?php

namespace App\Providers;

use App\Models;
use App\Support\Permissions\PlatformAbility;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One tenant context per request / per queue worker process.
        $this->app->singleton(TenantContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureTenancy();
        $this->configureMorphMap();
        PlatformAbility::register();

        // Support mode (decision N): in a read-only tenant context every ability except viewing
        // and the platform's own abilities is denied, whatever the policy would say.
        Gate::before(function (mixed $user, string $ability): ?bool {
            return app(TenantContext::class)->isReadOnly()
                && ! str_starts_with($ability, 'view')
                && ! str_starts_with($ability, 'platform.')
                ? false : null;
        });
    }

    /**
     * Queue workers are long-running and process many organizations' jobs: never let one
     * job's tenant context leak into the next (TenantAware jobs set their own context).
     */
    protected function configureTenancy(): void
    {
        // Not for "sync" jobs: they run inside the caller (e.g. a notification stored during a
        // request) and must not wipe the caller's context; TenantAware jobs restore it themselves.
        Event::listen(JobProcessing::class, fn (JobProcessing $event) => $event->connectionName === 'sync' ? null : app(TenantContext::class)->clear());
        Event::listen(JobProcessed::class, fn (JobProcessed $event) => $event->connectionName === 'sync' ? null : app(TenantContext::class)->clear());
    }

    /**
     * Store short, stable names instead of PHP class names in polymorphic columns
     * (timeline subjects, audit records, Spatie pivots, notifications).
     */
    protected function configureMorphMap(): void
    {
        Relation::enforceMorphMap([
            'user' => Models\User::class,
            'organization' => Models\Organization::class,
            'business_type' => Models\BusinessType::class,
            'role' => Models\Role::class,
            'permission' => Models\Permission::class,
            'support_session' => Models\SupportSession::class,
            'team' => Models\Team::class,
            'team_member' => Models\TeamMember::class,
            'lead' => Models\Lead::class,
            'lead_status' => Models\LeadStatus::class,
            'lead_source' => Models\LeadSource::class,
            'lead_category' => Models\LeadCategory::class,
            'custom_field_definition' => Models\CustomFieldDefinition::class,
            'lead_import' => Models\LeadImport::class,
            'lead_assignment' => Models\LeadAssignment::class,
            'lead_assignment_batch' => Models\LeadAssignmentBatch::class,
            'lead_review' => Models\LeadReview::class,
            'lead_call' => Models\LeadCall::class,
            'lead_note' => Models\LeadNote::class,
            'lead_followup' => Models\LeadFollowup::class,
            'lead_correction_request' => Models\LeadCorrectionRequest::class,
            'data_export' => Models\DataExport::class,
        ]);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Outside production: fail loudly on lazy loading (N+1), unknown attributes and
        // mass-assignment of non-fillable attributes.
        Model::shouldBeStrict(! app()->isProduction());

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
