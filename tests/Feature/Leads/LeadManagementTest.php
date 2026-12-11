<?php

namespace Tests\Feature\Leads;

use App\Enums\AssignmentEndReason;
use App\Enums\AssignmentStatus;
use App\Enums\CorrectionStatus;
use App\Enums\CustomFieldType;
use App\Enums\FollowupStatus;
use App\Enums\LeadActivityType;
use App\Enums\LeadAssignmentState;
use App\Enums\LeadStage;
use App\Models\AuditLog;
use App\Models\CustomFieldDefinition;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadAssignment;
use App\Models\LeadCategory;
use App\Models\LeadCorrectionRequest;
use App\Models\LeadFollowup;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Support\CustomFields\LeadCustomValues;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Phase 5: lead list, details, edits by role, closing, deletion, corrections and the
 * OPEN-6 timeline restriction.
 */
class LeadManagementTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $managerA;

    private User $managerB;

    private User $telecaller;

    private Team $teamA;

    private Team $teamB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['default_country' => 'IN']);

        $this->asTenant($this->org, function () {
            $this->admin = User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create();
            $this->managerA = User::factory()->withSystemRole(Role::SALES_MANAGER)->create();
            $this->managerB = User::factory()->withSystemRole(Role::SALES_MANAGER)->create();
            $this->telecaller = User::factory()->withSystemRole(Role::TELECALLER)->create();

            $this->teamA = Team::factory()->create();
            $this->teamB = Team::factory()->create();
            TeamMember::factory()->manager()->create(['team_id' => $this->teamA->id, 'user_id' => $this->managerA->id]);
            TeamMember::factory()->manager()->create(['team_id' => $this->teamB->id, 'user_id' => $this->managerB->id]);
            TeamMember::factory()->create(['team_id' => $this->teamA->id, 'user_id' => $this->telecaller->id]);

            CustomFieldDefinition::query()->create([
                'entity' => 'lead', 'key' => 'mother_tongue', 'label' => 'Mother Tongue', 'type' => CustomFieldType::Select,
                'options' => [['key' => 'marathi', 'label' => 'Marathi', 'archived' => false], ['key' => 'hindi', 'label' => 'Hindi', 'archived' => false]],
                'telecaller_access' => 'edit', 'is_filterable' => true,
            ]);
            CustomFieldDefinition::query()->create([
                'entity' => 'lead', 'key' => 'age', 'label' => 'Age', 'type' => CustomFieldType::Number, 'telecaller_access' => 'read',
            ]);
            CustomFieldDefinition::query()->create([
                'entity' => 'lead', 'key' => 'income', 'label' => 'Income', 'type' => CustomFieldType::Number, 'telecaller_access' => 'hidden',
            ]);
        });
    }

    // ---- helpers --------------------------------------------------------------------------

    private function lead(array $attributes = []): Lead
    {
        return $this->asTenant($this->org, fn () => Lead::factory()->create($attributes));
    }

    private function assign(Lead $lead, User $telecaller, Team $team, ?\DateTimeInterface $expiresAt = null): LeadAssignment
    {
        return $this->asTenant($this->org, function () use ($lead, $telecaller, $team, $expiresAt) {
            $expiresAt ??= now()->addDay();
            $assignment = LeadAssignment::factory()->create([
                'lead_id' => $lead->id, 'assignee_id' => $telecaller->id, 'assigned_by' => $this->admin->id,
                'team_id' => $team->id, 'expires_at' => $expiresAt, 'original_expires_at' => $expiresAt,
            ]);
            $lead->forceFill(['current_assignment_id' => $assignment->id, 'assignment_state' => LeadAssignmentState::Assigned])->save();

            return $assignment;
        });
    }

    private function statusIn(LeadStage $stage): LeadStatus
    {
        return $this->asTenant($this->org, fn () => LeadStatus::query()->where('stage', $stage->value)->where('is_active', true)->orderBy('sort_order')->firstOrFail());
    }

    private function customValue(Lead $lead, string $key): mixed
    {
        return $this->asTenant($this->org, function () use ($lead, $key) {
            $field = CustomFieldDefinition::query()->where('key', $key)->firstOrFail();

            return LeadCustomValues::raw($field, app(LeadCustomValues::class)->of($lead->fresh())->get($field->id));
        });
    }

    /** @return list<int> */
    private function listedIds(User $user, array $query = []): array
    {
        $ids = [];
        $this->actingAs($user)->get(route('leads.index', $query))->assertOk()
            ->assertInertia(function (Assert $page) use (&$ids) {
                $page->component('organization/leads/index');
                $ids = array_column($page->toArray()['props']['leads']['data'], 'id');
            });

        return $ids;
    }

    // ---- list and details -----------------------------------------------------------------

    public function test_the_list_shows_only_visible_leads(): void
    {
        $mine = $this->lead();
        $this->assign($mine, $this->telecaller, $this->teamA);
        $other = $this->lead();

        $this->assertEqualsCanonicalizing([$mine->id, $other->id], $this->listedIds($this->admin));
        $this->assertSame([$mine->id], $this->listedIds($this->telecaller));
        $this->assertSame([$mine->id], $this->listedIds($this->managerA));
        $this->assertSame([], $this->listedIds($this->managerB));
    }

    public function test_filters_search_and_custom_fields(): void
    {
        $asha = $this->lead(['name' => 'Asha Patil', 'mobile_e164' => '+919822011111', 'temperature' => 'hot']);
        $ravi = $this->lead(['name' => 'Ravi Kumar', 'mobile_e164' => '+919822022222']);

        $this->actingAs($this->admin)->put(route('leads.update', $asha), ['custom' => ['mother_tongue' => 'marathi']])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->put(route('leads.update', $ravi), ['custom' => ['mother_tongue' => 'hindi']])->assertSessionHasNoErrors();

        $this->assertSame([$asha->id], $this->listedIds($this->admin, ['q' => 'asha']));
        $this->assertSame([$ravi->id], $this->listedIds($this->admin, ['q' => '98220 22222']));
        $this->assertSame([$asha->id], $this->listedIds($this->admin, ['temperature' => 'hot']));
        $this->assertSame([$ravi->id], $this->listedIds($this->admin, ['temperature' => 'none']));
        $this->assertSame([$ravi->id], $this->listedIds($this->admin, ['cf' => ['mother_tongue' => 'hindi']]));
        $this->assertSame([], $this->listedIds($this->admin, ['state' => 'assigned']));
    }

    public function test_leads_the_user_cannot_see_answer_404(): void
    {
        $lead = $this->lead();
        $other = Organization::factory()->create();
        $foreign = $this->asTenant($other, fn () => Lead::factory()->create());

        $this->actingAs($this->admin)->get(route('leads.show', $lead))->assertOk();
        $this->actingAs($this->telecaller)->get(route('leads.show', $lead))->assertNotFound();
        $this->actingAs($this->managerA)->get(route('leads.show', $lead))->assertNotFound();
        $this->actingAs($this->telecaller)->put(route('leads.update', $lead), ['temperature' => 'hot'])->assertNotFound();
        $this->actingAs($this->telecaller)->post(route('leads.corrections.store', $lead), ['field' => 'name'])->assertNotFound();

        // Another organization's lead does not exist here, even for the admin.
        $this->actingAs($this->admin)->get(route('leads.show', $foreign))->assertNotFound();
        $this->actingAs($this->admin)->put(route('leads.update', $foreign), ['name' => 'X'])->assertNotFound();
        $this->actingAs($this->admin)->delete(route('leads.destroy', $foreign), ['reason' => 'test'])->assertNotFound();
    }

    public function test_telecallers_never_see_hidden_fields(): void
    {
        $lead = $this->lead();
        $this->assign($lead, $this->telecaller, $this->teamA);

        $this->actingAs($this->telecaller)->get(route('leads.show', $lead))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('lead.custom', fn ($custom) => collect($custom)->pluck('key')->all() === ['age', 'mother_tongue'])
                ->where('abilities.identity', false)
                ->where('abilities.status', true)
                ->where('abilities.custom', ['mother_tongue']));

        $this->actingAs($this->admin)->get(route('leads.show', $lead))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('lead.custom', fn ($custom) => count($custom) === 3));
    }

    // ---- create and edit ------------------------------------------------------------------

    public function test_create_rejects_a_duplicate_mobile_including_deleted_leads(): void
    {
        $existing = $this->lead(['mobile_e164' => '+919822011111']);
        $this->asTenant($this->org, fn () => $existing->delete());
        $sourceId = $this->asTenant($this->org, fn () => LeadSource::query()->where('slug', LeadSource::MANUAL_ENTRY)->value('id'));
        $statusId = $this->statusIn(LeadStage::Open)->id;

        $this->actingAs($this->admin)->post(route('leads.store'), [
            'name' => 'Asha', 'mobile' => '98220 11111', 'lead_source_id' => $sourceId, 'lead_status_id' => $statusId,
        ])->assertSessionHasErrors('mobile');

        $this->actingAs($this->admin)->post(route('leads.store'), [
            'name' => 'Ravi', 'mobile' => '98220 22222', 'lead_source_id' => $sourceId, 'lead_status_id' => $statusId,
            'custom' => ['mother_tongue' => 'Hindi', 'income' => '50000'],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $lead = $this->asTenant($this->org, fn () => Lead::query()->where('mobile_e164', '+919822022222')->firstOrFail());
        $this->assertSame((int) $this->admin->id, (int) $lead->created_by);
        $this->assertSame('hindi', $this->customValue($lead, 'mother_tongue'));
        $this->assertTrue($this->asTenant($this->org, fn () => LeadActivity::query()->where('lead_id', $lead->id)->where('type', LeadActivityType::Created->value)->exists()));

        // Telecallers cannot create leads.
        $this->actingAs($this->telecaller)->post(route('leads.store'), [
            'name' => 'X', 'mobile' => '9822033333', 'lead_source_id' => $sourceId, 'lead_status_id' => $statusId,
        ])->assertForbidden();
    }

    public function test_a_working_telecaller_changes_only_working_fields(): void
    {
        $lead = $this->lead(['name' => 'Asha', 'location' => 'Pune']);
        $this->assign($lead, $this->telecaller, $this->teamA);
        $categoryId = $this->asTenant($this->org, fn () => LeadCategory::query()->create(['name' => 'Gold', 'slug' => 'gold'])->id);

        // A crafted request: identity, details, read-only and hidden custom fields are ignored.
        $this->actingAs($this->telecaller)->put(route('leads.update', $lead), [
            'name' => 'Hacked', 'mobile' => '9822099999', 'email' => 'x@example.com', 'location' => 'Mumbai',
            'lead_category_id' => $categoryId, 'temperature' => 'warm',
            'custom' => ['mother_tongue' => 'marathi', 'age' => '40', 'income' => '1'],
        ])->assertSessionHasNoErrors()->assertRedirect(route('leads.show', $lead));

        $fresh = $this->asTenant($this->org, fn () => $lead->fresh());
        $this->assertSame('Asha', $fresh->name);
        $this->assertSame('Pune', $fresh->location);
        $this->assertNull($fresh->lead_category_id);
        $this->assertNotSame('+919822099999', $fresh->mobile_e164);
        $this->assertSame('warm', $fresh->temperature?->value);
        $this->assertSame('marathi', $this->customValue($lead, 'mother_tongue'));
        $this->assertNull($this->customValue($lead, 'age'));
        $this->assertNull($this->customValue($lead, 'income'));

        // Once the assignment expires the telecaller can no longer reach the lead.
        $this->asTenant($this->org, fn () => LeadAssignment::query()->whereKey($fresh->current_assignment_id)->update(['expires_at' => now()->subMinute()]));
        $this->actingAs($this->telecaller)->put(route('leads.update', $lead), ['temperature' => 'hot'])->assertNotFound();
    }

    public function test_identity_changes_are_audited_and_checked_for_duplicates(): void
    {
        $this->lead(['mobile_e164' => '+919822011111']);
        $lead = $this->lead(['name' => 'Ravi']);

        $this->actingAs($this->admin)->put(route('leads.update', $lead), ['mobile' => '9822011111'])->assertSessionHasErrors('mobile');

        $this->actingAs($this->admin)->put(route('leads.update', $lead), ['name' => 'Ravi Kumar', 'mobile' => '+91 98220 33333'])
            ->assertSessionHasNoErrors();

        $fresh = $this->asTenant($this->org, fn () => $lead->fresh());
        $this->assertSame('Ravi Kumar', $fresh->name);
        $this->assertSame('+919822033333', $fresh->mobile_e164);
        $audit = $this->asTenant($this->org, fn () => AuditLog::query()->where('action', 'lead.identity_updated')->where('auditable_id', $lead->id)->firstOrFail());
        $this->assertSame('Ravi', $audit->old_values['name']);
    }

    // ---- closing --------------------------------------------------------------------------

    public function test_converting_closes_the_lead_and_ends_the_telecallers_access(): void
    {
        $lead = $this->lead();
        $assignment = $this->assign($lead, $this->telecaller, $this->teamA);
        $followup = $this->asTenant($this->org, fn () => LeadFollowup::factory()->create(['lead_id' => $lead->id, 'created_by' => $this->telecaller->id]));
        $won = $this->statusIn(LeadStage::Won);

        $this->actingAs($this->telecaller)->put(route('leads.update', $lead), ['lead_status_id' => $won->id])
            ->assertSessionHasNoErrors()->assertRedirect(route('leads.index'));

        $this->asTenant($this->org, function () use ($lead, $assignment, $followup) {
            $fresh = $lead->fresh();
            $this->assertNotNull($fresh->closed_at);
            $this->assertNotNull($fresh->converted_at);
            $this->assertSame(LeadAssignmentState::Closed, $fresh->assignment_state);
            $this->assertNull($fresh->current_assignment_id);

            $assignment->refresh();
            $this->assertNotContains($assignment->status, [AssignmentStatus::Active]);
            $this->assertSame(AssignmentEndReason::LeadConverted, $assignment->end_reason);
            $this->assertSame(FollowupStatus::Cancelled, $followup->fresh()->status);
        });

        $this->actingAs($this->telecaller)->get(route('leads.show', $lead))->assertNotFound();

        // A closed lead keeps its status until it is reopened (Phase 7).
        $this->actingAs($this->admin)->put(route('leads.update', $lead), ['lead_status_id' => $this->statusIn(LeadStage::Open)->id])
            ->assertSessionHasErrors('lead_status_id');
    }

    // ---- delete ---------------------------------------------------------------------------

    public function test_delete_needs_permission_a_reason_and_no_open_assignment(): void
    {
        $assigned = $this->lead();
        $this->assign($assigned, $this->telecaller, $this->teamA);
        $free = $this->lead();

        $this->actingAs($this->managerA)->delete(route('leads.destroy', $assigned), ['reason' => 'Duplicate entry'])->assertForbidden();
        $this->actingAs($this->admin)->delete(route('leads.destroy', $free), [])->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->delete(route('leads.destroy', $assigned), ['reason' => 'Duplicate entry'])->assertSessionHasErrors();
        $this->actingAs($this->admin)->delete(route('leads.destroy', $free), ['reason' => 'Duplicate entry'])->assertRedirect(route('leads.index'));

        $this->asTenant($this->org, function () use ($free, $assigned) {
            $this->assertSoftDeleted('leads', ['id' => $free->id]);
            $this->assertNotSoftDeleted('leads', ['id' => $assigned->id]);
            $this->assertTrue(AuditLog::query()->where('action', 'lead.deleted')->where('auditable_id', $free->id)->exists());
        });
    }

    // ---- corrections ----------------------------------------------------------------------

    public function test_a_correction_goes_from_request_to_approval(): void
    {
        $lead = $this->lead(['name' => 'Asha']);
        $this->assign($lead, $this->telecaller, $this->teamA);

        // Only fields the telecaller cannot edit can be corrected.
        $this->actingAs($this->telecaller)->post(route('leads.corrections.store', $lead), [
            'field' => 'custom:mother_tongue', 'proposed_value' => 'Hindi', 'reason' => 'Customer said so',
        ])->assertSessionHasErrors('field');
        $this->actingAs($this->telecaller)->post(route('leads.corrections.store', $lead), [
            'field' => 'custom:income', 'proposed_value' => '1', 'reason' => 'Customer said so',
        ])->assertSessionHasErrors('field');

        $this->actingAs($this->telecaller)->post(route('leads.corrections.store', $lead), [
            'field' => 'name', 'proposed_value' => 'Asha Patil', 'reason' => 'Spelling from the customer',
        ])->assertSessionHasNoErrors();
        // One pending request per field.
        $this->actingAs($this->telecaller)->post(route('leads.corrections.store', $lead), [
            'field' => 'name', 'proposed_value' => 'Asha P', 'reason' => 'Again',
        ])->assertSessionHasErrors('field');

        $correction = $this->asTenant($this->org, fn () => LeadCorrectionRequest::query()->where('lead_id', $lead->id)->firstOrFail());

        // Manager B does not see the lead, so neither its requests.
        $this->actingAs($this->managerB)->get(route('corrections.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('requests.data', []));
        $this->actingAs($this->managerB)->post(route('corrections.review', $correction), ['decision' => 'approve'])->assertNotFound();
        $this->actingAs($this->telecaller)->post(route('corrections.review', $correction), ['decision' => 'approve'])->assertForbidden();

        $this->actingAs($this->managerA)->get(route('corrections.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('requests.data.0.id', $correction->id)->where('requests.data.0.can_review', true));
        $this->actingAs($this->managerA)->post(route('corrections.review', $correction), ['decision' => 'approve'])->assertSessionHasNoErrors();

        $this->asTenant($this->org, function () use ($lead, $correction) {
            $this->assertSame('Asha Patil', $lead->fresh()->name);
            $this->assertSame(CorrectionStatus::Approved, $correction->fresh()->status);
            $this->assertSame((int) $this->managerA->id, (int) $correction->fresh()->reviewed_by);
            $this->assertTrue(AuditLog::query()->where('action', 'correction.approved')->exists());
        });

        // Already reviewed.
        $this->actingAs($this->admin)->post(route('corrections.review', $correction), ['decision' => 'reject', 'review_note' => 'No'])
            ->assertSessionHasErrors('review_note');
    }

    public function test_a_mobile_correction_is_rechecked_for_duplicates_and_rejection_needs_a_note(): void
    {
        $lead = $this->lead();
        $this->assign($lead, $this->telecaller, $this->teamA);

        $this->actingAs($this->telecaller)->post(route('leads.corrections.store', $lead), [
            'field' => 'mobile', 'proposed_value' => '9822044444', 'reason' => 'Customer gave a new number',
        ])->assertSessionHasNoErrors();
        $correction = $this->asTenant($this->org, fn () => LeadCorrectionRequest::query()->where('lead_id', $lead->id)->firstOrFail());
        $this->assertSame('+919822044444', $correction->proposed_value);

        // Meanwhile another lead got that number: approval fails, the request stays pending.
        $this->lead(['mobile_e164' => '+919822044444']);
        $this->actingAs($this->admin)->post(route('corrections.review', $correction), ['decision' => 'approve'])->assertSessionHasErrors('review_note');
        $this->assertSame(CorrectionStatus::Pending, $this->asTenant($this->org, fn () => $correction->fresh()->status));

        $this->actingAs($this->admin)->post(route('corrections.review', $correction), ['decision' => 'reject'])->assertSessionHasErrors('review_note');
        $this->actingAs($this->admin)->post(route('corrections.review', $correction), ['decision' => 'reject', 'review_note' => 'Number already used'])
            ->assertSessionHasNoErrors();
        $this->assertSame(CorrectionStatus::Rejected, $this->asTenant($this->org, fn () => $correction->fresh()->status));
    }

    public function test_nobody_reviews_their_own_correction(): void
    {
        $lead = $this->lead();
        $correction = $this->asTenant($this->org, function () use ($lead) {
            $request = new LeadCorrectionRequest(['lead_id' => $lead->id, 'field' => 'name', 'current_value' => $lead->name,
                'proposed_value' => 'New', 'reason' => 'Test', 'status' => CorrectionStatus::Pending]);
            $request->requested_by = $this->admin->id;
            $request->save();

            return $request;
        });

        $this->actingAs($this->admin)->post(route('corrections.review', $correction), ['decision' => 'approve'])->assertSessionHasErrors('review_note');
        $this->assertSame(CorrectionStatus::Pending, $this->asTenant($this->org, fn () => $correction->fresh()->status));
    }

    // ---- timeline (OPEN-6) ----------------------------------------------------------------

    public function test_a_past_team_manager_sees_history_only_up_to_the_handover(): void
    {
        $lead = $this->lead();
        $telecallerB = $this->asTenant($this->org, function () {
            $user = User::factory()->withSystemRole(Role::TELECALLER)->create();
            TeamMember::factory()->create(['team_id' => $this->teamB->id, 'user_id' => $user->id]);

            return $user;
        });

        $first = $this->assign($lead, $this->telecaller, $this->teamA);
        $this->asTenant($this->org, function () use ($lead, $first) {
            LeadActivity::query()->forceCreate(['lead_id' => $lead->id, 'user_id' => $this->telecaller->id, 'assignment_id' => $first->id,
                'team_id' => $this->teamA->id, 'type' => LeadActivityType::TemperatureChanged, 'properties' => ['old' => null, 'new' => 'hot'], 'created_at' => now()->subHours(3)]);
            $first->forceFill(['status' => AssignmentStatus::Distributed, 'ended_at' => now()->subHours(2), 'end_reason' => AssignmentEndReason::Reassigned])->save();
        });
        $second = $this->assign($lead, $telecallerB, $this->teamB);
        $this->asTenant($this->org, fn () => LeadActivity::query()->forceCreate(['lead_id' => $lead->id, 'user_id' => $telecallerB->id, 'assignment_id' => $second->id,
            'team_id' => $this->teamB->id, 'type' => LeadActivityType::TemperatureChanged, 'properties' => ['old' => 'hot', 'new' => 'cold'], 'created_at' => now()->subHour()]));

        $timeline = fn (User $user) => $this->actingAs($user)->get(route('leads.show', $lead))->assertOk()->inertiaProps();

        $propsA = $timeline($this->managerA);
        $this->assertTrue($propsA['timelineRestricted']);
        $this->assertSame([$this->telecaller->name], array_column($propsA['timeline']['data'], 'user'));

        $propsB = $timeline($this->managerB);
        $this->assertFalse($propsB['timelineRestricted']);
        $this->assertCount(2, $propsB['timeline']['data']);

        $this->assertCount(2, $timeline($this->admin)['timeline']['data']);
    }
}
