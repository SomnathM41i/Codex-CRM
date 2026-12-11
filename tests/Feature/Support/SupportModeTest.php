<?php

namespace Tests\Feature\Support;

use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Role;
use App\Models\SupportSession;
use App\Models\User;
use App\Notifications\SupportAccessStarted;
use App\Support\Tenancy\Exceptions\ReadOnlyTenantContextException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Phase 10: platform support access (decision N) — read-only, time-limited, audited.
 */
class SupportModeTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $platform;

    private Lead $lead;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-11 10:00:00');
        config(['crm.security.platform_requires_two_factor' => false]);

        $this->platform = User::factory()->platformAdmin()->create(['name' => 'Codex Staff']);
        $this->org = Organization::factory()->create(['default_country' => 'IN', 'timezone' => 'Asia/Kolkata']);
        $this->asTenant($this->org, function () {
            $this->admin = User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create(['name' => 'Admin']);
            $this->lead = Lead::factory()->create(['name' => 'Asha', 'mobile_e164' => '+919822011111', 'email' => 'asha@example.com']);
        });
    }

    private function start(?User $as = null): SupportSession
    {
        $this->actingAs($as ?? $this->platform)->post(route('platform.support.store'), [
            'organization_id' => $this->org->id, 'reason' => 'Ticket 42: import keeps failing', 'ticket_reference' => 'T-42',
        ])->assertSessionHasNoErrors();

        return SupportSession::query()->latest('id')->firstOrFail();
    }

    public function test_starting_support_access_is_audited_and_the_organization_is_told(): void
    {
        Notification::fake();
        $session = $this->start();

        $this->assertSame((int) $this->org->id, (int) $session->organization_id);
        $this->assertTrue($session->expires_at->equalTo(now()->addMinutes(60)));
        $this->assertTrue(AuditLog::query()->where('action', 'support.started')->where('organization_id', $this->org->id)->exists());

        // Always e-mailed, even after the admin turned e-mail off for it.
        Notification::assertSentTo($this->admin, SupportAccessStarted::class, fn ($n, array $channels) => in_array('mail', $channels, true));
    }

    public function test_organization_staff_cannot_open_support_access(): void
    {
        $this->actingAs($this->admin)->get(route('platform.support.index'))->assertForbidden();
        $this->actingAs($this->admin)->post(route('platform.support.store'), ['organization_id' => $this->org->id, 'reason' => 'Let me in please'])->assertForbidden();
        $this->assertSame(0, SupportSession::query()->count());
    }

    public function test_support_views_are_read_only_masked_and_every_view_is_audited(): void
    {
        $session = $this->start();

        $this->actingAs($this->platform)->get(route('platform.support.overview', $session))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('platform/support/show')->where('section', 'overview')
                ->where('counts.leads', 1)->where('support.id', $session->id));
        $this->actingAs($this->platform)->get(route('platform.support.users', $session))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('users.0.name', 'Admin')->where('users.0.roles.0', 'Client Admin'));
        $this->actingAs($this->platform)->get(route('platform.support.activity', $session))->assertOk();

        $this->actingAs($this->platform)->get(route('platform.support.lead', [$session, 'q' => '98220 11111']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('lead.id', $this->lead->id)
                ->where('lead.mobile', '+91••••••1111')
                ->where('lead.email', 'a•••@example.com'));

        $views = AuditLog::query()->where('action', 'support.viewed')->where('support_session_id', $session->id)->get();
        $this->assertCount(4, $views);
        $this->assertTrue($views->every(fn (AuditLog $l) => (int) $l->organization_id === (int) $this->org->id));

        // The organization's admin sees the access in their own audit log, as "Codex support".
        $this->actingAs($this->admin)->get(route('audit-log.index', ['action' => 'support.']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('logs.data.0.actor', 'Codex support'));
    }

    public function test_writes_are_impossible_in_support_mode(): void
    {
        $session = $this->start();

        $this->actingAs($this->platform)->post(route('platform.support.overview', $session))->assertStatus(405);
        $this->actingAs($this->platform)->get(route('leads.index'))->assertForbidden();
        // No organization context outside support views: the lead cannot even be found.
        $this->actingAs($this->platform)->get(route('leads.show', $this->lead))->assertNotFound();

        $tenant = app(TenantContext::class);
        $tenant->set($this->org, readOnly: true, supportSessionId: $session->id);
        try {
            $this->assertFalse(Gate::forUser($this->admin)->allows('update', $this->lead));
            $this->expectException(ReadOnlyTenantContextException::class);
            Lead::query()->findOrFail($this->lead->id)->forceFill(['name' => 'Changed'])->save();
        } finally {
            $tenant->clear();
        }
    }

    public function test_only_the_opener_can_use_a_session_and_only_while_it_is_open(): void
    {
        $session = $this->start();
        $colleague = User::factory()->platformAdmin()->create();

        $this->actingAs($colleague)->get(route('platform.support.overview', $session))->assertNotFound();
        $this->actingAs($colleague)->post(route('platform.support.end', $session))->assertNotFound();

        Carbon::setTestNow(now()->addMinutes(61));
        $this->actingAs($this->platform)->get(route('platform.support.overview', $session))->assertRedirect(route('platform.support.index'));
        Carbon::setTestNow('2026-12-11 10:00:00');

        $this->actingAs($this->platform)->post(route('platform.support.end', $session))->assertRedirect(route('platform.support.index'));
        $this->assertNotNull($session->fresh()->ended_at);
        $this->actingAs($this->platform)->get(route('platform.support.overview', $session))->assertRedirect(route('platform.support.index'));
        $this->assertTrue(AuditLog::query()->where('action', 'support.ended')->exists());
    }

    public function test_opening_a_new_session_ends_the_previous_one(): void
    {
        $first = $this->start();
        $second = $this->start();

        $this->assertNotNull($first->fresh()->ended_at);
        $this->assertTrue($second->fresh()->isOpen());
        $this->actingAs($this->platform)->get(route('platform.support.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('platform/support/index')->has('sessions.data', 2));
    }
}
