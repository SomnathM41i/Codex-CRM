<?php

namespace Tests\Feature\Database;

use App\Enums\AssignmentStatus;
use App\Enums\CustomFieldType;
use App\Enums\FollowupStatus;
use App\Enums\LeadActivityType;
use App\Enums\ReviewStatus;
use App\Enums\ReviewTrigger;
use App\Models\BusinessType;
use App\Models\CustomFieldDefinition;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadAssignment;
use App\Models\LeadCall;
use App\Models\LeadCustomFieldValue;
use App\Models\LeadFollowup;
use App\Models\LeadFollowupTransfer;
use App\Models\LeadNote;
use App\Models\LeadReview;
use App\Models\Organization;
use App\Models\Team;
use App\Models\User;
use App\Support\Activity\LeadActivityRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class RelationshipsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        $type = BusinessType::factory()->create(['default_custom_fields' => [
            ['key' => 'age', 'label' => 'Age', 'type' => 'number'],
        ]]);
        $this->org = Organization::factory()->create(['business_type_id' => $type->id]);
    }

    public function test_the_reassignment_chain_keeps_history_on_the_lead(): void
    {
        $this->asTenant($this->org, function () {
            $team = Team::factory()->create();
            [$rahul, $amit, $manager] = User::factory()->count(3)->create();
            $lead = Lead::factory()->create();

            // Rahul's assignment expires and goes to review…
            $first = LeadAssignment::factory()->create([
                'lead_id' => $lead->id, 'assignee_id' => $rahul->id, 'team_id' => $team->id,
                'status' => AssignmentStatus::ExpiredPendingReview,
            ]);
            $review = LeadReview::query()->create([
                'lead_id' => $lead->id, 'assignment_id' => $first->id, 'trigger' => ReviewTrigger::Expired,
                'team_id' => $team->id, 'previous_user_id' => $rahul->id, 'status' => ReviewStatus::Pending,
            ]);

            // Rahul's communication belongs to the lead.
            $call = LeadCall::factory()->create(['lead_id' => $lead->id, 'assignment_id' => $first->id, 'user_id' => $rahul->id]);
            $note = LeadNote::factory()->create(['lead_id' => $lead->id, 'assignment_id' => $first->id, 'user_id' => $rahul->id]);
            $followup = LeadFollowup::factory()->create([
                'lead_id' => $lead->id, 'origin_assignment_id' => $first->id, 'assignment_id' => $first->id,
                'created_by' => $rahul->id, 'assigned_to' => $rahul->id,
            ]);

            // …the manager reassigns to Amit.
            $first->update(['status' => AssignmentStatus::ExpiredReviewed]);
            $second = LeadAssignment::factory()->create([
                'lead_id' => $lead->id, 'assignee_id' => $amit->id, 'assigned_by' => $manager->id,
                'team_id' => $team->id, 'previous_assignment_id' => $first->id, 'review_id' => $review->id,
            ]);
            $review->update(['status' => ReviewStatus::Reassigned, 'new_assignment_id' => $second->id, 'decided_by' => $manager->id]);
            $lead->forceFill(['current_assignment_id' => $second->id])->save();

            $followup->update(['assigned_to' => $amit->id, 'assignment_id' => $second->id]);
            LeadFollowupTransfer::query()->create([
                'followup_id' => $followup->id, 'lead_id' => $lead->id, 'from_user_id' => $rahul->id,
                'to_user_id' => $amit->id, 'from_assignment_id' => $first->id, 'to_assignment_id' => $second->id,
                'review_id' => $review->id, 'transferred_by' => $manager->id, 'transferred_at' => now(),
            ]);

            $lead->refresh()->load(['currentAssignment', 'assignments', 'calls', 'notes', 'pendingFollowups']);

            $this->assertSame($second->id, $lead->currentAssignment->id);
            $this->assertSame($first->id, $second->previous()->first()->id);
            $this->assertSame($review->id, $second->review()->first()->id);
            $this->assertCount(2, $lead->assignments);
            // history stays on the lead, authored by Rahul — nothing copied
            $this->assertSame([$call->id], $lead->calls->pluck('id')->all());
            $this->assertSame($rahul->id, $lead->notes->first()->user_id);
            // the follow-up moved responsibility but kept its origin, creator and date
            $moved = $lead->pendingFollowups->first();
            $this->assertSame($amit->id, $moved->assigned_to);
            $this->assertSame($rahul->id, $moved->created_by);
            $this->assertSame($first->id, $moved->origin_assignment_id);
            $this->assertTrue($moved->scheduled_at->equalTo($followup->scheduled_at));
            $this->assertSame(1, $moved->transfers()->count());
        });
    }

    public function test_access_is_decided_by_the_clock_not_by_the_scheduler(): void
    {
        $this->asTenant($this->org, function () {
            $assignment = LeadAssignment::factory()->create(['expires_at' => now()->addMinute()]);
            $this->assertTrue($assignment->grantsAccessNow());

            $this->travel(2)->minutes();

            // Still 'active' in the database (scheduler not yet run) but no longer grants access.
            $this->assertSame(AssignmentStatus::Active, $assignment->fresh()->status);
            $this->assertFalse($assignment->fresh()->grantsAccessNow());
            $this->assertSame(0, LeadAssignment::query()->grantingAccess()->count());
        });
    }

    public function test_overdue_is_computed_from_pending_followups(): void
    {
        $this->asTenant($this->org, function () {
            $late = LeadFollowup::factory()->create(['scheduled_at' => now()->subHour()]);
            $future = LeadFollowup::factory()->create(['scheduled_at' => now()->addHour()]);
            $done = LeadFollowup::factory()->create(['scheduled_at' => now()->subHour(), 'status' => FollowupStatus::Completed]);

            $this->assertTrue($late->isOverdue());
            $this->assertFalse($future->isOverdue());
            $this->assertFalse($done->isOverdue());
            $this->assertSame([$late->id], LeadFollowup::query()->overdue()->pluck('id')->all());
        });
    }

    public function test_custom_field_values_are_typed(): void
    {
        $this->asTenant($this->org, function () {
            $age = CustomFieldDefinition::query()->where('key', 'age')->firstOrFail();
            $this->assertSame(CustomFieldType::Number, $age->type);

            $lead = Lead::factory()->create();
            $value = LeadCustomFieldValue::query()->create(['lead_id' => $lead->id, 'field_id' => $age->id, 'value_number' => 29]);

            $this->assertEquals(29, $value->load('field')->value());
            $this->assertSame(1, $lead->customFieldValues()->count());
            $this->assertSame(1, LeadCustomFieldValue::query()->where('field_id', $age->id)->whereBetween('value_number', [25, 30])->count());
        });
    }

    public function test_notes_and_timeline_entries_are_append_only(): void
    {
        $this->asTenant($this->org, function () {
            $note = LeadNote::factory()->create();
            $correction = LeadNote::factory()->create(['lead_id' => $note->lead_id, 'corrects_note_id' => $note->id]);
            $this->assertSame([$correction->id], $note->corrections()->pluck('id')->all());

            $activity = app(LeadActivityRecorder::class)->record($note->lead, LeadActivityType::NoteAdded, $note);

            foreach ([fn () => $note->update(['body' => 'rewritten']), fn () => $note->delete(),
                fn () => $activity->update(['type' => LeadActivityType::Deleted]), fn () => $activity->delete()] as $attempt) {
                try {
                    $attempt();
                    $this->fail('Append-only record was modified.');
                } catch (LogicException) {
                    // expected
                }
            }

            $this->assertSame('note_added', LeadActivity::query()->firstOrFail()->getRawOriginal('type'));
            $this->assertSame('lead_note', $activity->subject_type);
        });
    }
}
