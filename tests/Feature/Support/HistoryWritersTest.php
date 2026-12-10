<?php

namespace Tests\Feature\Support;

use App\Enums\LeadActivityType;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\Organization;
use App\Models\Team;
use App\Models\User;
use App\Support\Activity\LeadActivityRecorder;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\Exceptions\TenantMismatchException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HistoryWritersTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_entries_are_tenant_scoped_and_redact_secrets(): void
    {
        [$orgA, $orgB] = Organization::factory()->count(2)->create();

        $this->asTenant($orgA, function () {
            $actor = User::factory()->create();
            $this->actingAs($actor);
            $subject = User::factory()->create();

            $entry = app(AuditLogger::class)->record('user.updated', $subject,
                ['name' => 'Old', 'password' => 'secret-hash'], ['name' => 'New', 'remember_token' => 'x']);

            $this->assertSame($subject->organization_id, $entry->organization_id);
            $this->assertSame($actor->id, $entry->user_id);
            $this->assertSame('user', $entry->auditable_type);
            $this->assertSame(['name' => 'Old'], $entry->old_values);
            $this->assertSame(['name' => 'New'], $entry->new_values);
        });

        app(AuditLogger::class)->record('platform.organization.created', $orgB, organizationId: $orgB->id);

        // An organization sees only its own audit entries; the platform sees all.
        $this->assertSame(1, $this->asTenant($orgA, fn () => AuditLog::query()->count()));
        $this->assertSame(2, AuditLog::query()->count());
    }

    public function test_audit_entries_cannot_be_written_for_another_organization(): void
    {
        [$orgA, $orgB] = Organization::factory()->count(2)->create();

        $this->expectException(TenantMismatchException::class);

        $this->asTenant($orgA, fn () => app(AuditLogger::class)->record('x', organizationId: $orgB->id));
    }

    public function test_timeline_entries_capture_the_assignment_and_team_snapshot(): void
    {
        $org = Organization::factory()->create();

        $this->asTenant($org, function () {
            $team = Team::factory()->create();
            $lead = Lead::factory()->create();
            $assignment = LeadAssignment::factory()->create(['lead_id' => $lead->id, 'team_id' => $team->id]);
            $lead->forceFill(['current_assignment_id' => $assignment->id])->save();

            $activity = app(LeadActivityRecorder::class)->record(
                $lead, LeadActivityType::StatusChanged, properties: ['from' => 'new', 'to' => 'contacted', 'reason' => 'Customer answered'],
            );

            $this->assertSame($assignment->id, $activity->assignment_id);
            $this->assertSame($team->id, $activity->team_id);
            $this->assertSame(LeadActivityType::StatusChanged, $activity->type);
            $this->assertSame('contacted', $activity->properties['to']);
            $this->assertNull($activity->user_id, 'System events have no user');
        });
    }
}
