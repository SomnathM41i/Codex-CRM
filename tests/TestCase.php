<?php

namespace Tests;

use App\Models\Organization;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function skipUnlessFortifyFeature(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    protected function tenant(): TenantContext
    {
        return $this->app->make(TenantContext::class);
    }

    /**
     * Run a callback as the given organization (restores the previous context afterwards).
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    protected function asTenant(Organization $organization, Closure $callback): mixed
    {
        return $this->tenant()->runAs($organization, $callback);
    }
}
