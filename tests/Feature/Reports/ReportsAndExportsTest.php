<?php

namespace Tests\Feature\Reports;

use App\Enums\ExportStatus;
use App\Enums\LeadStage;
use App\Jobs\Exports\GenerateLeadExport;
use App\Models\AuditLog;
use App\Models\DataExport;
use App\Models\Lead;
use App\Models\LeadStatus;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Phase 9: role dashboards, reports (organization / team / own) and logged exports (decision M).
 */
class ReportsAndExportsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $managerA;

    private User $tc1;

    private User $tc2;

    private Team $teamA;

    private Team $teamB;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-11 10:00:00'); // 15:30 in Asia/Kolkata
        Storage::fake('local');

        $this->org = Organization::factory()->create([
            'default_country' => 'IN', 'timezone' => 'Asia/Kolkata',
            'settings' => ['default_assignment_days' => 3, 'expiry_warning_hours' => 24, 'followup_reminder_minutes' => 30],
        ]);

        $this->asTenant($this->org, function () {
            $this->admin = User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create(['name' => 'Admin']);
            $this->managerA = User::factory()->withSystemRole(Role::SALES_MANAGER)->create(['name' => 'Manager A']);
            $managerB = User::factory()->withSystemRole(Role::SALES_MANAGER)->create(['name' => 'Manager B']);
            $this->tc1 = User::factory()->withSystemRole(Role::TELECALLER)->create(['name' => 'Tc One']);
            $this->tc2 = User::factory()->withSystemRole(Role::TELECALLER)->create(['name' => 'Tc Two']);

            $this->teamA = Team::factory()->create(['name' => 'Team A']);
            $this->teamB = Team::factory()->create(['name' => 'Team B']);
            TeamMember::factory()->manager()->create(['team_id' => $this->teamA->id, 'user_id' => $this->managerA->id]);
            TeamMember::factory()->manager()->create(['team_id' => $this->teamB->id, 'user_id' => $managerB->id]);
            TeamMember::factory()->create(['team_id' => $this->teamA->id, 'user_id' => $this->tc1->id]);
            TeamMember::factory()->create(['team_id' => $this->teamB->id, 'user_id' => $this->tc2->id]);
        });
    }

    private function assigned(User $to, array $attributes = []): Lead
    {
        $lead = $this->asTenant($this->org, fn () => Lead::factory()->create($attributes));
        $this->actingAs($this->admin)->post(route('assignments.store'), [
            'kind' => 'telecaller', 'source' => 'pool', 'mode' => 'selection',
            'lead_ids' => [$lead->id], 'recipients' => [$to->id], 'days' => 3,
        ])->assertSessionHasNoErrors();

        return $this->asTenant($this->org, fn () => Lead::query()->findOrFail($lead->id));
    }

    private function logCall(User $caller, Lead $lead, string $outcome = 'answered', int $seconds = 60): void
    {
        $this->actingAs($caller)->post(route('leads.calls.store', $lead), [
            'outcome' => $outcome, 'called_at' => '2026-12-11T15:00', 'duration_seconds' => $seconds,
        ])->assertSessionHasNoErrors();
    }

    private function convert(User $actor, Lead $lead): void
    {
        $won = $this->asTenant($this->org, fn () => LeadStatus::query()->where('stage', LeadStage::Won->value)->firstOrFail());
        $this->actingAs($actor)->put(route('leads.update', $lead), ['lead_status_id' => $won->id])->assertSessionHasNoErrors();
    }

    /** Two telecallers in two teams, with calls and one conversion by Tc One. */
    private function activity(): void
    {
        $a1 = $this->assigned($this->tc1);
        $a2 = $this->assigned($this->tc1);
        $b1 = $this->assigned($this->tc2);
        $this->logCall($this->tc1, $a1, 'interested', 120);
        $this->logCall($this->tc1, $a2, 'not_answered', 0);
        $this->logCall($this->tc2, $b1, 'answered', 30);
        $this->convert($this->tc1, $a1);
    }

    private function row(array $rows, User $user): ?array
    {
        return collect($rows)->firstWhere('user_id', $user->id);
    }

    // ---- reports --------------------------------------------------------------------------

    public function test_the_admin_report_covers_everyone_and_credits_the_conversion_to_the_telecaller(): void
    {
        $this->activity();

        $this->actingAs($this->admin)->get(route('reports.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('organization/reports/index')
                ->where('level', 'organization')
                ->where('period.from', '2026-12-01')->where('period.to', '2026-12-11')
                ->where('performance.totals.calls', 3)
                ->where('performance.totals.connected', 2)
                ->where('performance.totals.talk_seconds', 150)
                ->where('performance.totals.assigned', 3)
                ->where('performance.totals.converted', 1)
                ->where('pipeline.total', 3)
                ->where('pipeline.stages.won', 1)
                ->where('canExport', true)
                ->where('performance.rows', function ($rows) {
                    $tc1 = $this->row($rows->all(), $this->tc1);
                    $tc2 = $this->row($rows->all(), $this->tc2);

                    return $tc1['calls'] === 2 && $tc1['converted'] === 1 && $tc1['assigned'] === 2
                        && $tc2['calls'] === 1 && $tc2['converted'] === 0;
                }));
    }

    public function test_a_manager_sees_only_work_done_for_their_teams_and_cannot_pick_another_team(): void
    {
        $this->activity();

        $check = fn (Assert $page) => $page->where('level', 'team')
            ->where('performance.totals.calls', 2)
            ->where('performance.totals.converted', 1)
            ->where('pipeline.total', 2)
            ->where('teams', fn ($teams) => collect($teams)->pluck('id')->all() === [$this->teamA->id])
            ->where('performance.rows', fn ($rows) => $this->row($rows->all(), $this->tc2) === null);

        $this->actingAs($this->managerA)->get(route('reports.index'))->assertOk()->assertInertia($check);
        // Team B's id from the query string is ignored: the scope stays the manager's own teams.
        $this->actingAs($this->managerA)->get(route('reports.index', ['team' => $this->teamB->id]))->assertOk()
            ->assertInertia(fn (Assert $page) => $check($page)->where('team', null));
    }

    public function test_a_telecaller_sees_only_their_own_numbers_and_no_pipeline(): void
    {
        $this->activity();

        $this->actingAs($this->tc2)->get(route('reports.index', ['team' => $this->teamA->id]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('level', 'own')
                ->where('pipeline', null)
                ->where('teams', [])
                ->where('canExport', false)
                ->where('performance.totals.calls', 1)
                ->where('performance.rows', fn ($rows) => count($rows) === 1 && $rows[0]['user_id'] === $this->tc2->id));
    }

    public function test_the_report_period_follows_the_organization_timezone_and_is_limited(): void
    {
        $this->activity(); // calls at 15:00 IST on 11 Dec

        $this->actingAs($this->admin)->get(route('reports.index', ['from' => '2026-12-12', 'to' => '2026-12-12']))
            ->assertInertia(fn (Assert $page) => $page->where('performance.totals.calls', 0));
        $this->actingAs($this->admin)->get(route('reports.index', ['from' => '2026-12-11', 'to' => '2026-12-11']))
            ->assertInertia(fn (Assert $page) => $page->where('performance.totals.calls', 3));
        $this->actingAs($this->admin)->get(route('reports.index', ['from' => '2020-01-01', 'to' => '2026-12-11']))
            ->assertInertia(fn (Assert $page) => $page->where('period.clamped', true)->where('period.from', '2025-12-11'));
        $this->actingAs($this->admin)->get(route('reports.index', ['from' => 'nonsense', 'to' => '2026-02-31']))
            ->assertInertia(fn (Assert $page) => $page->where('period.from', '2026-12-01')->where('period.to', '2026-12-11'));
    }

    public function test_the_report_csv_is_permissioned_and_logged(): void
    {
        $this->activity();

        $this->actingAs($this->tc1)->get(route('reports.export'))->assertForbidden();

        $response = $this->actingAs($this->managerA)->get(route('reports.export'));
        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('Tc One', $csv);
        $this->assertStringNotContainsString('Tc Two', $csv);

        $this->asTenant($this->org, function () {
            $export = DataExport::query()->sole();
            $this->assertSame('performance_report', $export->type);
            $this->assertSame((int) $this->managerA->id, (int) $export->requested_by);
            $this->assertTrue(AuditLog::query()->where('action', 'export.downloaded')->where('auditable_id', $export->id)->exists());
        });
    }

    // ---- dashboard ------------------------------------------------------------------------

    public function test_the_dashboard_shows_each_role_its_own_blocks(): void
    {
        $this->activity();
        $lead = $this->assigned($this->tc1);
        $this->actingAs($this->tc1)->post(route('leads.followups.store', $lead), ['scheduled_at' => '2026-12-11T18:00', 'notes' => 'Later today']);

        $this->actingAs($this->tc1)->get(route('dashboard'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('team', null)
                ->where('queues.reviews', null)
                ->where('work.activeLeads', 2) // a1 was converted
                ->where('work.dueToday', 1)
                ->where('work.overdue', 0)
                ->where('work.today.calls', 2)
                ->where('work.month.converted', 1));

        $this->actingAs($this->managerA)->get(route('dashboard'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('work', null)
                ->where('team.level', 'team')
                ->where('team.today.calls', 2)
                ->where('team.month.converted', 1)
                ->where('team.leaders.0.user_id', $this->tc1->id)
                ->where('queues.reviews', 0));

        $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('team.level', 'organization')->where('team.today.calls', 3)->where('team.newLeads', 4));
    }

    // ---- exports --------------------------------------------------------------------------

    public function test_telecallers_cannot_export(): void
    {
        $this->assigned($this->tc1);

        $this->actingAs($this->tc1)->get(route('exports.index'))->assertForbidden();
        $this->actingAs($this->tc1)->post(route('exports.store'), ['format' => 'csv'])->assertForbidden();
        $this->actingAs($this->tc1)->get(route('leads.index'))->assertInertia(fn (Assert $page) => $page->where('export', null));
        $this->asTenant($this->org, fn () => $this->assertSame(0, DataExport::query()->count()));
    }

    public function test_an_admin_exports_filtered_leads_and_only_they_can_download_it(): void
    {
        $this->asTenant($this->org, function () {
            Lead::factory()->create(['name' => '=HYPERLINK("http://evil")', 'temperature' => 'hot']);
            Lead::factory()->create(['name' => 'Cold lead', 'temperature' => 'cold']);
        });

        $this->actingAs($this->admin)->get(route('leads.index'))->assertInertia(fn (Assert $page) => $page->where('export', 'organization'));
        $this->actingAs($this->admin)->post(route('exports.store'), [
            'format' => 'csv', 'filters' => ['temperature' => ['hot'], 'page' => 3, 'organization_id' => 999],
        ])->assertSessionHasNoErrors()->assertRedirect(route('exports.index'));

        $export = $this->asTenant($this->org, fn () => DataExport::query()->sole());
        $this->assertSame(ExportStatus::Completed, $export->status);
        $this->assertSame(1, (int) $export->row_count);
        $this->assertSame(['temperature' => ['hot']], $export->filters['filters']);
        $this->assertNotNull($export->expires_at);
        Storage::disk('local')->assertExists($export->file_path);

        $csv = Storage::disk('local')->get($export->file_path);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('Cold lead', $csv);

        // Another user of the same organization, even one who may export: as if it did not exist.
        $this->actingAs($this->managerA)->get(route('exports.download', $export))->assertNotFound();

        $this->actingAs($this->admin)->get(route('exports.download', $export))->assertOk();
        $this->asTenant($this->org, function () use ($export) {
            $this->assertSame(1, (int) DataExport::query()->findOrFail($export->id)->download_count);
            foreach (['export.requested', 'export.completed', 'export.downloaded'] as $action) {
                $this->assertTrue(AuditLog::query()->where('action', $action)->where('auditable_id', $export->id)->exists(), $action);
            }
        });

        // Another organization's admin gets a 404 too.
        $other = Organization::factory()->create();
        $otherAdmin = $this->asTenant($other, fn () => User::factory()->withSystemRole(Role::CLIENT_ADMIN)->create());
        $this->actingAs($otherAdmin)->get(route('exports.download', $export))->assertNotFound();
    }

    public function test_a_manager_export_is_limited_to_their_teams(): void
    {
        $this->assigned($this->tc1, ['name' => 'Team A lead']);
        $this->assigned($this->tc2, ['name' => 'Team B lead']);
        $this->asTenant($this->org, fn () => Lead::factory()->create(['name' => 'Pool lead']));

        $this->actingAs($this->managerA)->post(route('exports.store'), ['format' => 'xlsx'])->assertSessionHasNoErrors();

        $export = $this->asTenant($this->org, fn () => DataExport::query()->sole());
        $this->assertSame('team', $export->scope->value);
        $this->assertSame(1, (int) $export->row_count);
        $this->assertStringEndsWith('.xlsx', $export->file_path);
    }

    public function test_export_limits_are_enforced(): void
    {
        $this->asTenant($this->org, fn () => Lead::factory()->count(3)->create());
        config(['crm.exports.max_rows' => 2]);

        $this->actingAs($this->admin)->post(route('exports.store'), ['format' => 'csv'])->assertSessionHasErrors('export');
        $this->actingAs($this->admin)->post(route('exports.store'), ['format' => 'csv', 'filters' => ['q' => 'no such lead']])->assertSessionHasErrors('export');
        $this->actingAs($this->admin)->post(route('exports.store'), ['format' => 'pdf'])->assertSessionHasErrors('format');
        $this->asTenant($this->org, fn () => $this->assertSame(0, DataExport::query()->count()));

        config(['crm.exports.max_rows' => 100]);
        Queue::fake();
        $this->actingAs($this->admin)->post(route('exports.store'), ['format' => 'csv'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('exports.store'), ['format' => 'csv'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('exports.store'), ['format' => 'csv'])->assertSessionHasErrors('export');
        Queue::assertPushed(GenerateLeadExport::class, 2);
    }

    public function test_an_export_is_not_built_when_the_requester_lost_access_meanwhile(): void
    {
        $this->asTenant($this->org, fn () => Lead::factory()->create());
        Queue::fake();
        $this->actingAs($this->admin)->post(route('exports.store'), ['format' => 'csv'])->assertSessionHasNoErrors();
        $export = $this->asTenant($this->org, fn () => DataExport::query()->sole());

        $this->asTenant($this->org, fn () => User::query()->whereKey($this->admin->id)->update(['status' => 'inactive']));
        // As the worker runs it: inside the export's organization (WithTenantContext middleware).
        $this->asTenant($this->org, fn () => app()->call([new GenerateLeadExport((int) $this->org->id, (int) $export->id), 'handle']));

        $this->asTenant($this->org, function () use ($export) {
            $fresh = DataExport::query()->findOrFail($export->id);
            $this->assertSame(ExportStatus::Failed, $fresh->status);
            $this->assertNull($fresh->file_path);
        });
    }

    public function test_expired_export_files_are_deleted_and_no_longer_downloadable(): void
    {
        $this->asTenant($this->org, fn () => Lead::factory()->create());
        $this->actingAs($this->admin)->post(route('exports.store'), ['format' => 'csv']);
        $export = $this->asTenant($this->org, fn () => DataExport::query()->sole());

        Carbon::setTestNow(now()->addHours((int) config('crm.exports.expires_hours') + 1));
        $this->actingAs($this->admin)->get(route('exports.download', $export))->assertRedirect(route('exports.index'));

        $this->artisan('crm:prune-exports')->assertSuccessful();
        Storage::disk('local')->assertMissing($export->file_path);
        $this->asTenant($this->org, fn () => $this->assertSame(ExportStatus::Expired, DataExport::query()->findOrFail($export->id)->status));
    }
}
