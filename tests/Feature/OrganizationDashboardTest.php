<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['is_system_admin' => true]);
    }

    private function organizationWithOwner(string $name): array
    {
        $owner = User::factory()->create(['password' => 'password']);
        $organization = Organization::create(['name' => $name, 'status' => 'active']);
        $organization->members()->create(['user_id' => $owner->id, 'role' => 'owner', 'status' => 'active', 'joined_at' => now()]);

        return [$organization, $owner];
    }

    public function test_owner_is_redirected_to_dashboard_after_login_and_others_to_home(): void
    {
        [$organization, $owner] = $this->organizationWithOwner('A社');
        $member = User::factory()->create(['password' => 'password']);
        $organization->members()->create(['user_id' => $member->id, 'role' => 'member', 'status' => 'active']);

        $this->post(route('login'), ['email' => $owner->email, 'password' => 'password'])
            ->assertRedirect(route('organizations.dashboard', $organization));
        $this->get(route('organizations.dashboard', $organization))->assertOk()->assertSee('ユーザー一覧')->assertSee('<option value="pm"', false);
        $this->post(route('logout'));

        $this->post(route('login'), ['email' => $member->email, 'password' => 'password'])->assertRedirect(route('home'));
        $this->get(route('organizations.dashboard', $organization))->assertForbidden();
    }

    public function test_dashboard_lists_members_ten_per_page(): void
    {
        [$organization, $owner] = $this->organizationWithOwner('A社');
        foreach (User::factory()->count(14)->create() as $user) {
            $organization->members()->create(['user_id' => $user->id, 'role' => 'member', 'status' => 'active']);
        }

        $page1 = $this->actingAs($owner)->get(route('organizations.dashboard', $organization))->assertOk();
        $this->assertCount(10, $page1->viewData('members'));
        $this->assertSame(15, $page1->viewData('members')->total());
        $page1->assertSee('page=2', false);

        $page2 = $this->actingAs($owner)->get(route('organizations.dashboard', [$organization, 'page' => 2]))->assertOk();
        $this->assertCount(5, $page2->viewData('members'));
    }

    public function test_removing_user_from_one_organization_keeps_membership_in_another(): void
    {
        [$orgA, $ownerA] = $this->organizationWithOwner('A社');
        [$orgB] = $this->organizationWithOwner('B社');
        $shared = User::factory()->create(['email' => 'cap.fuminori.usui@gmail.com']);
        $memberA = $orgA->members()->create(['user_id' => $shared->id, 'role' => 'pm', 'status' => 'active']);
        $orgB->members()->create(['user_id' => $shared->id, 'role' => 'member', 'status' => 'active']);

        $projectA = Project::create(['organization_id' => $orgA->id, 'name' => 'A-PJ', 'start_date' => '2026-11-01', 'end_date' => '2026-12-01']);
        $projectB = Project::create(['organization_id' => $orgB->id, 'name' => 'B-PJ', 'start_date' => '2026-11-01', 'end_date' => '2026-12-01']);
        $projectA->members()->create(['user_id' => $shared->id, 'role' => 'pm', 'status' => 'active']);
        $projectB->members()->create(['user_id' => $shared->id, 'role' => 'member', 'status' => 'active']);
        $taskA = $projectA->tasks()->create(['title' => 'A task', 'start_date' => '2026-11-01', 'end_date' => '2026-11-05', 'assignee_id' => $shared->id]);
        $taskB = $projectB->tasks()->create(['title' => 'B task', 'start_date' => '2026-11-01', 'end_date' => '2026-11-05', 'assignee_id' => $shared->id]);
        $pendingA = ProjectInvitation::create(['organization_id' => $orgA->id, 'email' => $shared->email, 'role' => 'member', 'token_hash' => hash('sha256', 'a'), 'expires_at' => now()->addDay()]);

        $this->actingAs($ownerA)->delete(route('organizations.members.destroy', [$orgA, $memberA]))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['id' => $shared->id, 'email' => 'cap.fuminori.usui@gmail.com']);
        $this->assertDatabaseMissing('organization_members', ['organization_id' => $orgA->id, 'user_id' => $shared->id]);
        $this->assertDatabaseHas('organization_members', ['organization_id' => $orgB->id, 'user_id' => $shared->id, 'status' => 'active']);
        $this->assertDatabaseMissing('project_members', ['project_id' => $projectA->id, 'user_id' => $shared->id]);
        $this->assertDatabaseHas('project_members', ['project_id' => $projectB->id, 'user_id' => $shared->id]);
        $this->assertNull($taskA->fresh()->assignee_id);
        $this->assertSame($shared->id, $taskB->fresh()->assignee_id);
        $this->assertNotNull($pendingA->fresh()->revoked_at);
    }

    public function test_user_without_other_organizations_is_deleted_entirely(): void
    {
        [$organization, $owner] = $this->organizationWithOwner('A社');
        $user = User::factory()->create();
        $membership = $organization->members()->create(['user_id' => $user->id, 'role' => 'member', 'status' => 'active']);

        $this->actingAs($owner)->delete(route('organizations.members.destroy', [$organization, $membership]))->assertRedirect();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_owner_cannot_delete_self_other_owner_or_member_of_another_organization(): void
    {
        [$orgA, $ownerA] = $this->organizationWithOwner('A社');
        [$orgB] = $this->organizationWithOwner('B社');
        $selfMembership = $orgA->members()->where('user_id', $ownerA->id)->first();
        $otherOrgMember = $orgB->members()->create(['user_id' => User::factory()->create()->id, 'role' => 'member', 'status' => 'active']);
        $pm = User::factory()->create();
        $pmMembership = $orgA->members()->create(['user_id' => $pm->id, 'role' => 'pm', 'status' => 'active']);

        $this->actingAs($ownerA)->delete(route('organizations.members.destroy', [$orgA, $selfMembership]))->assertSessionHasErrors('member');
        $this->actingAs($ownerA)->delete(route('organizations.members.destroy', [$orgA, $otherOrgMember]))->assertNotFound();
        $this->actingAs($ownerA)->delete(route('organizations.members.destroy', [$orgB, $otherOrgMember]))->assertForbidden();
        $this->actingAs($pm)->delete(route('organizations.members.destroy', [$orgA, $selfMembership]))->assertForbidden();

        $this->assertDatabaseHas('organization_members', ['id' => $selfMembership->id]);
        $this->assertDatabaseHas('organization_members', ['id' => $otherOrgMember->id]);
        $this->assertDatabaseHas('organization_members', ['id' => $pmMembership->id]);
    }
}
