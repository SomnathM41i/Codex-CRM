<?php

namespace Tests\Feature\Followups;

use App\Enums\FollowupStatus;
use App\Enums\LeadActivityType;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadCall;
use App\Models\LeadFollowup;
use App\Models\LeadNote;
use App\Models\LeadStatus;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Notifications\FollowupsDue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Phase 8: calls, immutable notes, follow-ups (schedule / complete / cancel / reschedule),
 * the follow-up work list and reminders.
 */
class CommunicationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $managerA;

    private User $managerB;

    private User $tc1;

    private User $tc2;

    private Team $teamA;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-11 10:00:00'); // 15:30 in Asia/Kolkata

        $this->org = Organization::factory()->create([
            'default_country' => 'IN', 'timezone' => 'Asia/Kolkata',
            'settings' => ['default_assignment_days' => 3, 'expiry_warning_hours' => 24, 'followup_reminder_minutes' => 30],
        ]);

        $this->asTenant($this->org, function () {
            $this->admin = User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create(['name' => 'Admin']);
            $this->managerA = User::factory()->withSystemRole(Role::SALES_MANAGER)->create(['name' => 'Manager A']);
            $this->managerB = User::factory()->withSystemRole(Role::SALES_MANAGER)->create(['name' => 'Manager B']);
            $this->tc1 = User::factory()->withSystemRole(Role::TELECALLER)->create(['name' => 'Tc One']);
            $this->tc2 = User::factory()->withSystemRole(Role::TELECALLER)->create(['name' => 'Tc Two']);

            $this->teamA = Team::factory()->create(['name' => 'Team A']);
            $teamB = Team::factory()->create(['name' => 'Team B']);
            TeamMember::factory()->manager()->create(['team_id' => $this->teamA->id, 'user_id' => $this->managerA->id]);
            TeamMember::factory()->manager()->create(['team_id' => $teamB->id, 'user_id' => $this->managerB->id]);
            TeamMember::factory()->create(['team_id' => $this->teamA->id, 'user_id' => $this->tc1->id]);
            TeamMember::factory()->create(['team_id' => $teamB->id, 'user_id' => $this->tc2->id]);
        });
    }

    private function assigned(User $to, ?Lead $lead = null): Lead
    {
        $lead ??= $this->asTenant($this->org, fn () => Lead::factory()->create());
        $this->actingAs($this->admin)->post(route('assignments.store'), [
            'kind' => 'telecaller', 'source' => 'pool', 'mode' => 'selection',
            'lead_ids' => [$lead->id], 'recipients' => [$to->id], 'days' => 3,
        ])->assertSessionHasNoErrors();

        return $this->fresh($lead);
    }

    private function fresh(Lead $lead): Lead
    {
        return $this->asTenant($this->org, fn () => Lead::query()->findOrFail($lead->id));
    }

    private function schedule(User $actor, Lead $lead, string $local, string $notes = 'Call back')
    {
        return $this->actingAs($actor)->post(route('leads.followups.store', $lead), ['scheduled_at' => $local, 'notes' => $notes]);
    }

    /** @return Collection<int, LeadFollowup> */
    private function followups(Lead $lead)
    {
        return $this->asTenant($this->org, fn () => LeadFollowup::query()->where('lead_id', $lead->id)->orderBy('id')->get());
    }

    // ---- calls ----------------------------------------------------------------------------

    public function test_a_telecaller_logs_a_call_and_schedules_the_next_follow_up(): void
    {
        $lead = $this->assigned($this->tc1);

        $this->actingAs($this->tc1)->post(route('leads.calls.store', $lead), [
            'outcome' => 'interested',
            'called_at' => '2026-12-11T15:00',          // Asia/Kolkata → 09:30 UTC
            'duration_seconds' => 125,
            'customer_response' => 'Wants the premium plan',
            'notes' => 'Send brochure',
            'user_id' => $this->admin->id,             // ignored: the caller is the signed-in user
            'next_followup_at' => '2026-12-12T11:00',   // → 05:30 UTC
            'next_followup_notes' => 'Confirm payment',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->asTenant($this->org, function () use ($lead) {
            $call = LeadCall::query()->where('lead_id', $lead->id)->sole();
            $this->assertSame((int) $this->tc1->id, (int) $call->user_id);
            $this->assertSame('2026-12-11 09:30:00', $call->called_at->utc()->format('Y-m-d H:i:s'));
            $this->assertSame(125, (int) $call->duration_seconds);
            $this->assertSame((int) $lead->current_assignment_id, (int) $call->assignment_id);

            $followup = LeadFollowup::query()->where('lead_id', $lead->id)->sole();
            $this->assertSame('2026-12-12 05:30:00', $followup->scheduled_at->utc()->format('Y-m-d H:i:s'));
            $this->assertSame((int) $this->tc1->id, (int) $followup->assigned_to);
            $this->assertSame((int) $lead->current_assignment_id, (int) $followup->assignment_id);
            $this->assertSame(FollowupStatus::Pending, $followup->status);

            $fresh = Lead::query()->findOrFail($lead->id);
            $this->assertSame('2026-12-11 09:30:00', $fresh->last_contacted_at?->utc()->format('Y-m-d H:i:s'));
            $this->assertSame('2026-12-12 05:30:00', $fresh->next_followup_at?->utc()->format('Y-m-d H:i:s'));

            $types = LeadActivity::query()->where('lead_id', $lead->id)->pluck('type')->map->value->all();
            $this->assertContains(LeadActivityType::CallLogged->value, $types);
            $this->assertContains(LeadActivityType::FollowupScheduled->value, $types);
        });
    }

    public function test_a_late_call_does_not_move_last_contacted_backwards(): void
    {
        $lead = $this->assigned($this->tc1);
        $this->actingAs($this->tc1)->post(route('leads.calls.store', $lead), ['outcome' => 'busy', 'called_at' => '2026-12-11T15:00'])->assertSessionHasNoErrors();
        $this->actingAs($this->tc1)->post(route('leads.calls.store', $lead), ['outcome' => 'answered', 'called_at' => '2026-12-10T12:00'])->assertSessionHasNoErrors();

        $this->assertSame('2026-12-11 09:30:00', $this->fresh($lead)->last_contacted_at?->utc()->format('Y-m-d H:i:s'));
    }

    public function test_call_times_are_validated(): void
    {
        $lead = $this->assigned($this->tc1);
        $post = fn (array $data) => $this->actingAs($this->tc1)->post(route('leads.calls.store', $lead), ['outcome' => 'answered', ...$data]);

        $post(['called_at' => '2026-12-11T18:00'])->assertSessionHasErrors('called_at');            // future
        $post(['called_at' => '2026-10-01T10:00'])->assertSessionHasErrors('called_at');            // beyond max_backdate_days
        $post(['outcome' => 'nonsense'])->assertSessionHasErrors('outcome');
        $post(['next_followup_at' => '2026-12-11T14:00'])->assertSessionHasErrors('next_followup_at'); // in the past
        $post(['next_followup_at' => '2028-01-01T10:00'])->assertSessionHasErrors('next_followup_at'); // too far ahead

        $this->assertSame(0, $this->asTenant($this->org, fn () => LeadCall::query()->count()));
    }

    public function test_who_may_log_activity_on_a_lead(): void
    {
        $lead = $this->assigned($this->tc1);
        $call = ['outcome' => 'answered'];

        $this->actingAs($this->tc2)->post(route('leads.calls.store', $lead), $call)->assertNotFound();       // not their lead
        $this->actingAs($this->managerB)->post(route('leads.notes.store', $lead), ['body' => 'x'])->assertNotFound(); // other team
        $this->actingAs($this->managerA)->post(route('leads.calls.store', $lead), $call)->assertSessionHasNoErrors(); // team manager
        $this->actingAs($this->admin)->post(route('leads.notes.store', $lead), ['body' => 'Admin note'])->assertSessionHasNoErrors();

        // Once the assignment is revoked, the telecaller can no longer write to the lead.
        $this->actingAs($this->managerA)->post(route('leads.assignment.revoke', $lead), ['destination' => 'review', 'reason' => 'Rebalancing'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->tc1)->post(route('leads.calls.store', $lead), $call)->assertNotFound();
        $this->actingAs($this->tc1)->post(route('leads.followups.store', $lead), ['scheduled_at' => '2026-12-12T11:00'])->assertNotFound();

        // Another organization's user cannot reach the lead or its follow-ups at all.
        $other = Organization::factory()->create();
        $outsider = $this->asTenant($other, fn () => User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create());
        $this->actingAs($outsider)->post(route('leads.notes.store', $lead), ['body' => 'x'])->assertNotFound();
    }

    // ---- notes ----------------------------------------------------------------------------

    public function test_notes_are_immutable_and_corrections_are_new_notes(): void
    {
        $lead = $this->assigned($this->tc1);
        $this->actingAs($this->tc1)->post(route('leads.notes.store', $lead), ['body' => 'Budget is 5 lakh'])->assertSessionHasNoErrors();
        $original = $this->asTenant($this->org, fn () => LeadNote::query()->where('lead_id', $lead->id)->sole());

        $this->actingAs($this->tc1)->post(route('leads.notes.store', $lead), ['body' => 'Budget is 3 lakh', 'corrects_note_id' => $original->id])
            ->assertSessionHasNoErrors();

        $this->asTenant($this->org, function () use ($lead, $original) {
            $notes = LeadNote::query()->where('lead_id', $lead->id)->orderBy('id')->get();
            $this->assertCount(2, $notes);
            $this->assertSame('Budget is 5 lakh', $notes[0]->body);
            $this->assertSame((int) $original->id, (int) $notes[1]->corrects_note_id);
            $this->assertTrue(LeadActivity::query()->where('lead_id', $lead->id)->where('type', LeadActivityType::NoteCorrected->value)->exists());
        });

        // A note of another lead cannot be "corrected" through this lead.
        $otherLead = $this->assigned($this->tc1);
        $this->actingAs($this->tc1)->post(route('leads.notes.store', $otherLead), ['body' => 'x', 'corrects_note_id' => $original->id])
            ->assertSessionHasErrors('corrects_note_id');

        $this->actingAs($this->tc1)->post(route('leads.notes.store', $lead), ['body' => '   '])->assertSessionHasErrors('body');
    }

    // ---- follow-ups -----------------------------------------------------------------------

    public function test_follow_ups_complete_cancel_and_reschedule(): void
    {
        $lead = $this->assigned($this->tc1);
        $this->schedule($this->tc1, $lead, '2026-12-12T11:00')->assertSessionHasNoErrors();
        $this->schedule($this->managerA, $lead, '2026-12-14T11:00', 'Manager check')->assertSessionHasNoErrors();
        [$first, $second] = $this->followups($lead)->all();
        $this->assertSame((int) $this->tc1->id, (int) $second->assigned_to); // goes to the telecaller working the lead

        // A call that completes the first follow-up.
        $this->actingAs($this->tc1)->post(route('leads.calls.store', $lead), ['outcome' => 'answered', 'complete_followup_id' => $first->id])
            ->assertSessionHasNoErrors();
        $first = $this->asTenant($this->org, fn () => $first->fresh());
        $this->assertSame(FollowupStatus::Completed, $first->status);
        $this->assertNotNull($first->lead_call_id);
        $this->assertSame('2026-12-14 05:30:00', $this->fresh($lead)->next_followup_at?->utc()->format('Y-m-d H:i:s'));

        // Completing it again is refused.
        $this->actingAs($this->tc1)->post(route('followups.complete', $first))->assertSessionHasErrors('followup');

        // Reschedule: the old one is cancelled as "rescheduled", a new one keeps the notes.
        $this->actingAs($this->tc1)->post(route('followups.reschedule', $second), ['scheduled_at' => '2026-12-13T09:00'])->assertSessionHasNoErrors();
        $all = $this->followups($lead);
        $this->assertSame(FollowupStatus::Cancelled, $all[1]->status);
        $this->assertSame('rescheduled', $all[1]->cancel_reason);
        $this->assertSame('Manager check', $all[2]->notes);
        $this->assertSame('2026-12-13 03:30:00', $this->fresh($lead)->next_followup_at?->utc()->format('Y-m-d H:i:s'));

        $this->actingAs($this->tc1)->post(route('followups.cancel', $all[2]), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->actingAs($this->tc1)->post(route('followups.cancel', $all[2]), ['reason' => 'Customer not reachable'])->assertSessionHasNoErrors();
        $this->assertNull($this->fresh($lead)->next_followup_at);

        // Another telecaller cannot touch this lead's follow-ups.
        $this->actingAs($this->tc2)->post(route('followups.complete', $all[2]))->assertNotFound();
    }

    public function test_follow_ups_cannot_be_scheduled_on_closed_leads(): void
    {
        $lead = $this->assigned($this->tc1);
        $won = $this->asTenant($this->org, fn () => LeadStatus::query()->where('stage', 'won')->firstOrFail());
        $this->actingAs($this->tc1)->put(route('leads.update', $lead), ['lead_status_id' => $won->id])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->post(route('leads.followups.store', $lead), ['scheduled_at' => '2026-12-12T11:00'])
            ->assertSessionHasErrors('scheduled_at');
    }

    public function test_a_pool_follow_up_moves_to_the_telecaller_who_gets_the_lead(): void
    {
        $lead = $this->asTenant($this->org, fn () => Lead::factory()->create());
        $this->schedule($this->admin, $lead, '2026-12-12T11:00')->assertSessionHasNoErrors();
        $this->assertSame((int) $this->admin->id, (int) $this->followups($lead)->sole()->assigned_to);

        $this->assigned($this->tc1, $lead);

        $this->assertSame((int) $this->tc1->id, (int) $this->followups($lead)->sole()->assigned_to);
    }

    public function test_the_follow_up_list_shows_each_user_their_own_work(): void
    {
        $lead1 = $this->assigned($this->tc1);
        $lead2 = $this->assigned($this->tc2);
        $this->schedule($this->tc1, $lead1, '2026-12-11T16:00')->assertSessionHasNoErrors(); // today
        $this->schedule($this->tc1, $lead1, '2026-12-20T16:00')->assertSessionHasNoErrors(); // upcoming
        $this->schedule($this->tc2, $lead2, '2026-12-11T17:00')->assertSessionHasNoErrors();

        Carbon::setTestNow('2026-12-11 10:45:00'); // 16:15 local: the first one is now overdue

        $this->actingAs($this->tc1)->get(route('followups.index', ['tab' => 'overdue']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('organization/followups/index')
                ->where('counts.overdue', 1)->where('counts.today', 0)->where('counts.upcoming', 1)
                ->missing('counts.parked')->where('canSeeOthers', false)
                ->has('followups.data', 1)->where('followups.data.0.lead.id', $lead1->id)->where('followups.data.0.can_act', true));

        // "Everyone" is not available to telecallers: they still only get their own.
        $this->actingAs($this->tc2)->get(route('followups.index', ['tab' => 'today', 'who' => 'all']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('who', 'mine')->has('followups.data', 1)->where('followups.data.0.lead.id', $lead2->id));

        // Manager A sees Team A's follow-ups under "everyone", never Team B's.
        $this->actingAs($this->managerA)->get(route('followups.index', ['tab' => 'upcoming', 'who' => 'all']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('counts.overdue', 1)->where('counts.today', 0)->has('followups.data', 1));
    }

    public function test_parked_follow_ups_go_to_the_reviewers(): void
    {
        $lead = $this->assigned($this->tc1);
        $this->schedule($this->tc1, $lead, '2026-12-16T11:00')->assertSessionHasNoErrors();

        Carbon::setTestNow('2026-12-15 10:00:00'); // the 3-day assignment has expired
        $this->artisan('crm:process-assignments')->assertSuccessful();

        $this->actingAs($this->tc1)->get(route('followups.index', ['tab' => 'upcoming']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('counts.upcoming', 0)->has('followups.data', 0));
        $this->actingAs($this->managerA)->get(route('followups.index', ['tab' => 'parked']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('counts.parked', 1)->has('followups.data', 1));
        $this->actingAs($this->managerB)->get(route('followups.index', ['tab' => 'parked']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('counts.parked', 0));

        // The due reminder goes to Team A's manager, not to the former telecaller.
        Notification::fake();
        Carbon::setTestNow('2026-12-16 05:15:00'); // 15 minutes before
        $this->artisan('crm:send-followup-reminders')->assertSuccessful();
        Notification::assertSentTo($this->managerA, FollowupsDue::class, fn (FollowupsDue $n) => $n->kind === FollowupsDue::DUE_SOON && $n->parked === 1);
        Notification::assertNotSentTo([$this->tc1, $this->managerB, $this->admin], FollowupsDue::class);
    }

    // ---- reminders ------------------------------------------------------------------------

    public function test_reminders_and_overdue_notices_are_sent_once(): void
    {
        $lead = $this->assigned($this->tc1);
        $this->schedule($this->tc1, $lead, '2026-12-11T16:30')->assertSessionHasNoErrors(); // 11:00 UTC
        Notification::fake();

        Carbon::setTestNow('2026-12-11 10:20:00'); // 40 minutes before: outside the 30-minute window
        $this->artisan('crm:send-followup-reminders')->assertSuccessful();
        Notification::assertNothingSent();

        Carbon::setTestNow('2026-12-11 10:35:00');
        $this->artisan('crm:send-followup-reminders')->assertSuccessful();
        $this->artisan('crm:send-followup-reminders')->assertSuccessful();
        Notification::assertSentToTimes($this->tc1, FollowupsDue::class, 1);

        Carbon::setTestNow('2026-12-11 11:20:00'); // past the time and the grace period
        $this->artisan('crm:send-followup-reminders')->assertSuccessful();
        $this->artisan('crm:send-followup-reminders')->assertSuccessful();
        Notification::assertSentToTimes($this->tc1, FollowupsDue::class, 2);
        Notification::assertSentTo($this->tc1, FollowupsDue::class, fn (FollowupsDue $n) => $n->kind === FollowupsDue::OVERDUE);

        $followup = $this->followups($lead)->sole();
        $this->assertNotNull($followup->reminder_sent_at);
        $this->assertNotNull($followup->overdue_notified_at);
    }

    public function test_due_soon_reminders_can_be_turned_off(): void
    {
        $this->org->forceFill(['settings' => [...$this->org->settings, 'followup_reminder_minutes' => 0]])->save();
        $lead = $this->assigned($this->tc1);
        $this->schedule($this->tc1, $lead, '2026-12-11T16:30')->assertSessionHasNoErrors();
        Notification::fake();

        Carbon::setTestNow('2026-12-11 10:50:00');
        $this->artisan('crm:send-followup-reminders')->assertSuccessful();
        Notification::assertNothingSent();
    }

    // ---- lead page ------------------------------------------------------------------------

    public function test_the_lead_page_shows_calls_notes_follow_ups_and_timeline(): void
    {
        $lead = $this->assigned($this->tc1);
        $this->actingAs($this->tc1)->post(route('leads.calls.store', $lead), ['outcome' => 'busy', 'duration_seconds' => 30])->assertSessionHasNoErrors();
        $this->actingAs($this->tc1)->post(route('leads.notes.store', $lead), ['body' => 'Prefers evenings'])->assertSessionHasNoErrors();
        $this->schedule($this->tc1, $lead, '2026-12-12T18:00')->assertSessionHasNoErrors();

        $this->actingAs($this->tc1)->get(route('leads.show', $lead))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('communications.canLog', true)
                ->where('communications.calls.0.outcome', 'busy')
                ->where('communications.calls.0.caller', 'Tc One')
                ->where('communications.notes.0.body', 'Prefers evenings')
                ->has('communications.followups.pending', 1)
                ->where('timeline.data.0.title', 'Scheduled a follow-up for 12 Dec 2026, 6:00 PM'));

        // A manager of another team cannot open it at all.
        $this->actingAs($this->managerB)->get(route('leads.show', $lead))->assertNotFound();
    }
}
