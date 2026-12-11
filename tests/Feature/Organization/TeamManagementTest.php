<?php

namespace Tests\Feature\Organization;

use App\Enums\TeamMemberRole;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamManagementTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();
        $this->admin = User::factory()->forOrganization($this->org)->withSystemRole(Role::CLIENT_ADMIN)->create();
    }

    public function test_teams_are_created_and_staffed(): void
    {
        $this->actingAs($this->admin)->post(route('teams.store'), ['name' => 'North', 'is_active' => true])->assertSessionHasNoErrors();
        $team = $this->asTenant($this->org, fn () => Team::query()->where('name', 'North')->firstOrFail());

        $manager = User::factory()->forOrganization($this->org)->withSystemRole(Role::SALES_MANAGER)->create();
        $telecaller = User::factory()->forOrganization($this->org)->withSystemRole(Role::TELECALLER)->create();

        $this->actingAs($this->admin)->post(route('teams.members.store', $team), ['user_id' => $manager->id, 'member_role' => 'manager'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('teams.members.store', $team), ['user_id' => $telecaller->id, 'member_role' => 'telecaller'])->assertSessionHasNoErrors();

        $this->asTenant($this->org, function () use ($team, $manager, $telecaller) {
            $this->assertSame([$team->id], $manager->managedTeamIds());
            $this->assertSame($team->id, $telecaller->activeTelecallerTeamId());
        });

        $this->actingAs($this->admin)->get(route('teams.show', $team))->assertOk();
        $this->actingAs($this->admin)->get(route('teams.index'))->assertOk();
    }

    public function test_adding_a_telecaller_to_another_team_moves_them_and_keeps_history(): void
    {
        [$north, $south] = $this->asTenant($this->org, fn () => [Team::factory()->create(), Team::factory()->create()]);
        $telecaller = User::factory()->forOrganization($this->org)->withSystemRole(Role::TELECALLER)->create();

        $this->actingAs($this->admin)->post(route('teams.members.store', $north), ['user_id' => $telecaller->id, 'member_role' => 'telecaller']);
        $this->actingAs($this->admin)->post(route('teams.members.store', $south), ['user_id' => $telecaller->id, 'member_role' => 'telecaller'])
            ->assertSessionHas('success', fn (string $m) => str_contains($m, 'moved from'));

        $this->asTenant($this->org, function () use ($north, $south, $telecaller) {
            $this->assertSame($south->id, $telecaller->activeTelecallerTeamId());
            $old = TeamMember::query()->where('team_id', $north->id)->where('user_id', $telecaller->id)->firstOrFail();
            $this->assertNotNull($old->left_at);
            $this->assertSame($this->admin->id, $old->removed_by);
        });
    }

    public function test_membership_requires_a_suitable_active_person_of_this_organization(): void
    {
        $team = $this->asTenant($this->org, fn () => Team::factory()->create());
        $manager = User::factory()->forOrganization($this->org)->withSystemRole(Role::SALES_MANAGER)->create();
        $outsider = User::factory()->withSystemRole(Role::TELECALLER)->create();
        $inactive = User::factory()->forOrganization($this->org)->withSystemRole(Role::TELECALLER)->inactive()->create();

        // A manager's role cannot work leads, so they cannot be a telecaller member.
        $this->actingAs($this->admin)->post(route('teams.members.store', $team), ['user_id' => $manager->id, 'member_role' => 'telecaller'])->assertSessionHasErrors('user_id');
        $this->actingAs($this->admin)->post(route('teams.members.store', $team), ['user_id' => $outsider->id, 'member_role' => 'telecaller'])->assertSessionHasErrors('user_id');
        $this->actingAs($this->admin)->post(route('teams.members.store', $team), ['user_id' => $inactive->id, 'member_role' => 'telecaller'])->assertSessionHasErrors('user_id');

        // Already a member.
        $this->actingAs($this->admin)->post(route('teams.members.store', $team), ['user_id' => $manager->id, 'member_role' => 'manager'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('teams.members.store', $team), ['user_id' => $manager->id, 'member_role' => 'manager'])->assertSessionHasErrors('user_id');
    }

    public function test_removing_a_member_closes_the_membership(): void
    {
        $team = $this->asTenant($this->org, fn () => Team::factory()->create());
        $member = $this->asTenant($this->org, fn () => TeamMember::factory()->create([
            'team_id' => $team->id,
            'user_id' => User::factory()->forOrganization($this->org)->withSystemRole(Role::TELECALLER)->create()->id,
            'member_role' => TeamMemberRole::Telecaller,
        ]));

        $this->actingAs($this->admin)->delete(route('teams.members.destroy', ['team' => $team, 'member' => $member]))->assertSessionHasNoErrors();
        $this->assertNotNull($this->asTenant($this->org, fn () => $member->fresh()->left_at));

        // A membership of another team cannot be removed through this team's URL.
        $other = $this->asTenant($this->org, fn () => Team::factory()->create());
        $this->actingAs($this->admin)->delete(route('teams.members.destroy', ['team' => $other, 'member' => $member]))->assertNotFound();
    }

    public function test_inactive_teams_take_no_new_members(): void
    {
        $team = $this->asTenant($this->org, fn () => Team::factory()->create(['is_active' => false]));
        $telecaller = User::factory()->forOrganization($this->org)->withSystemRole(Role::TELECALLER)->create();

        $this->actingAs($this->admin)->post(route('teams.members.store', $team), ['user_id' => $telecaller->id, 'member_role' => 'telecaller'])->assertSessionHasErrors('user_id');
    }

    public function test_managers_can_view_teams_but_not_change_them(): void
    {
        $team = $this->asTenant($this->org, fn () => Team::factory()->create());
        $manager = User::factory()->forOrganization($this->org)->withSystemRole(Role::SALES_MANAGER)->create();

        $this->actingAs($manager)->get(route('teams.show', $team))->assertOk();
        $this->actingAs($manager)->post(route('teams.store'), ['name' => 'Mine'])->assertForbidden();
        $this->actingAs($manager)->post(route('teams.members.store', $team), ['user_id' => $manager->id, 'member_role' => 'manager'])->assertForbidden();
    }

    public function test_team_names_are_unique_per_organization_only(): void
    {
        $this->asTenant(Organization::factory()->create(), fn () => Team::factory()->create(['name' => 'North']));

        $this->actingAs($this->admin)->post(route('teams.store'), ['name' => 'North'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('teams.store'), ['name' => 'North'])->assertSessionHasErrors('name');
    }

    public function test_another_organizations_team_is_not_found(): void
    {
        $foreign = $this->asTenant(Organization::factory()->create(), fn () => Team::factory()->create());

        $this->actingAs($this->admin)->get(route('teams.show', $foreign))->assertNotFound();
    }
}
