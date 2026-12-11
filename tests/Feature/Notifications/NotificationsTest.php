<?php

namespace Tests\Feature\Notifications;

use App\Models\Lead;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Notifications\ExportFinished;
use App\Notifications\LeadsAssigned;
use App\Notifications\ReviewsWaiting;
use App\Support\Notifications\NotificationTypes;
use App\Support\Notifications\Notify;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Phase 10: in-app notifications (bell, page), e-mail choices, new notification events.
 */
class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $manager;

    private User $tc;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-11 10:00:00');

        $this->org = Organization::factory()->create(['default_country' => 'IN', 'timezone' => 'Asia/Kolkata']);
        $this->asTenant($this->org, function () {
            $this->admin = User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create(['name' => 'Admin']);
            $this->manager = User::factory()->withSystemRole(Role::SALES_MANAGER)->create(['name' => 'Manager']);
            $this->tc = User::factory()->withSystemRole(Role::TELECALLER)->create(['name' => 'Tc']);
            $team = Team::factory()->create();
            TeamMember::factory()->manager()->create(['team_id' => $team->id, 'user_id' => $this->manager->id]);
            TeamMember::factory()->create(['team_id' => $team->id, 'user_id' => $this->tc->id]);
        });
    }

    private function assign(int $count = 2): array
    {
        $leads = $this->asTenant($this->org, fn () => Lead::factory()->count($count)->create());
        $this->actingAs($this->admin)->post(route('assignments.store'), [
            'kind' => 'telecaller', 'source' => 'pool', 'mode' => 'selection',
            'lead_ids' => $leads->modelKeys(), 'recipients' => [$this->tc->id], 'days' => 3,
        ])->assertSessionHasNoErrors();

        return $leads->modelKeys();
    }

    public function test_one_grouped_notification_per_assignment_action_in_app_and_by_email(): void
    {
        Notification::fake();
        $this->assign(3);

        Notification::assertSentTo($this->tc, LeadsAssigned::class, function (LeadsAssigned $n, array $channels) {
            return $n->count === 3 && $n->by === 'Admin' && $channels === ['database', 'mail'];
        });
        Notification::assertSentToTimes($this->tc, LeadsAssigned::class, 1);
        Notification::assertNotSentTo($this->admin, LeadsAssigned::class);
    }

    public function test_e_mail_can_be_turned_off_per_type_but_not_for_support_access(): void
    {
        $this->actingAs($this->tc)->get(route('notification-settings.edit'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('settings/notifications')
                ->where('types.0.type', NotificationTypes::LEADS_ASSIGNED)->where('types.0.mail', true));

        $this->actingAs($this->tc)->put(route('notification-settings.update'), ['mail' => [
            NotificationTypes::LEADS_ASSIGNED => false, NotificationTypes::SUPPORT_ACCESS => false, 'made_up' => true,
        ]])->assertSessionHasNoErrors();

        $this->assertSame(['mail' => [NotificationTypes::LEADS_ASSIGNED => false]], $this->tc->fresh()->notification_preferences);

        Notification::fake();
        $this->assign(1);
        Notification::assertSentTo($this->tc, LeadsAssigned::class, fn ($n, array $channels) => $channels === ['database']);
    }

    public function test_the_bell_shows_only_my_notifications_and_opening_marks_them_read(): void
    {
        $this->assign(2);
        $mine = $this->tc->notifications()->sole();
        $this->assertSame(NotificationTypes::LEADS_ASSIGNED, $mine->data['type']);

        $this->actingAs($this->tc)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('notifications.unread', 1));

        $this->actingAs($this->tc)->getJson(route('notifications.summary'))->assertOk()
            ->assertJsonPath('unread', 1)
            ->assertJsonPath('items.0.title', '2 leads were assigned to you')
            ->assertJsonPath('items.0.read', false);

        // Someone else's notification: 404, and it stays unread.
        $this->actingAs($this->manager)->get(route('notifications.open', $mine->id))->assertNotFound();
        $this->actingAs($this->manager)->getJson(route('notifications.summary'))->assertJsonPath('unread', 0)->assertJsonCount(0, 'items');
        $this->assertNull($mine->fresh()->read_at);

        $this->actingAs($this->tc)->get(route('notifications.open', $mine->id))->assertRedirect(route('leads.index'));
        $this->assertNotNull($mine->fresh()->read_at);

        $this->actingAs($this->tc)->get(route('notifications.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('notifications/index')->where('unread', 0)->has('notifications.data', 1));
    }

    public function test_mark_all_read(): void
    {
        $this->assign(1);
        $this->assign(1);
        $this->assertSame(2, $this->tc->unreadNotifications()->count());

        $this->actingAs($this->tc)->post(route('notifications.read-all'))->assertRedirect();
        $this->assertSame(0, $this->tc->unreadNotifications()->count());
    }

    public function test_reviewers_are_told_once_about_leads_entering_the_review_queue(): void
    {
        [$lead] = $this->assign(1);
        $lead = $this->asTenant($this->org, fn () => Lead::query()->findOrFail($lead));
        $this->actingAs($this->manager)->post(route('leads.assignment.revoke', $lead), ['reason' => 'Not calling', 'destination' => 'review'])->assertSessionHasNoErrors();

        Notification::fake();
        $this->artisan('crm:send-review-alerts')->assertSuccessful();
        Notification::assertSentTo($this->manager, ReviewsWaiting::class, fn (ReviewsWaiting $n) => $n->count === 1);
        Notification::assertNotSentTo($this->admin, ReviewsWaiting::class); // the team has a manager

        $this->artisan('crm:send-review-alerts')->assertSuccessful();
        Notification::assertSentToTimes($this->manager, ReviewsWaiting::class, 1);
    }

    public function test_the_requester_is_told_when_an_export_is_ready(): void
    {
        Storage::fake('local');
        $this->asTenant($this->org, fn () => Lead::factory()->create());
        Notification::fake();

        $this->actingAs($this->admin)->post(route('exports.store'), ['format' => 'csv'])->assertSessionHasNoErrors();

        Notification::assertSentTo($this->admin, ExportFinished::class, fn (ExportFinished $n) => ! $n->failed && $n->rows === 1);
    }

    public function test_sending_a_notification_keeps_the_callers_tenant_context(): void
    {
        $this->asTenant($this->org, function () {
            Notify::users($this->tc->id, new LeadsAssigned((int) $this->org->id, 1, 'telecaller', 'Admin', 3));
            $this->assertSame((int) $this->org->id, app(TenantContext::class)->id());
        });
        $this->assertSame(1, $this->tc->notifications()->count());
    }

    public function test_old_notifications_are_pruned(): void
    {
        $this->assign(1);
        $this->assign(1);
        $old = $this->tc->notifications()->latest('created_at')->first();
        DatabaseNotification::query()->whereKey($old->id)->update(['read_at' => now()->subDays(100)]);

        $this->artisan('crm:prune-notifications')->assertSuccessful();
        $this->assertSame(1, $this->tc->notifications()->count());
    }
}
