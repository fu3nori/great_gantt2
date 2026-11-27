<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectMemberRemovalTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Project $project;

    private User $owner;

    private User $pm;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['is_system_admin' => true]);
        $this->organization = Organization::create(['name' => 'A社', 'status' => 'active']);
        [$this->owner, $this->pm, $this->member] = User::factory()->count(3)->create()->all();
        foreach ([[$this->owner, 'owner'], [$this->pm, 'pm'], [$this->member, 'member']] as [$user, $role]) {
            $this->organization->members()->create(['user_id' => $user->id, 'role' => $role, 'status' => 'active']);
        }
        $this->project = Project::create(['organization_id' => $this->organization->id, 'name' => 'Alpha', 'start_date' => '2026-11-01', 'end_date' => '2026-12-31']);
        foreach ([[$this->pm, 'pm'], [$this->member, 'member']] as [$user, $role]) {
            $this->project->members()->create(['user_id' => $user->id, 'role' => $role, 'status' => 'active']);
        }
    }

    private function membership(User $user)
    {
        return $this->project->members()->where('user_id', $user->id)->firstOrFail();
    }

    public function test_task_can_be_created_and_updated_with_undecided_assignee(): void
    {
        $this->actingAs($this->pm)->post(route('tasks.store', $this->project), [
            'title' => '担当未定タスク', 'assignee_id' => '', 'start_date' => '2026-11-10', 'end_date' => '2026-11-12', 'progress' => 0, 'status' => 'not_started',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $task = $this->project->tasks()->where('title', '担当未定タスク')->firstOrFail();
        $this->assertNull($task->assignee_id);

        $task->update(['assignee_id' => $this->member->id]);
        $this->actingAs($this->pm)->patchJson(route('tasks.update', [$this->project, $task]), ['assignee_id' => null, 'lock_version' => $task->lock_version])->assertOk();
        $this->assertNull($task->fresh()->assignee_id);

        $this->actingAs($this->pm)->get(route('projects.show', $this->project))->assertOk()->assertSee('<option value="">未定</option>', false)->assertSee('未定');
    }

    public function test_pm_removes_member_and_their_tasks_become_undecided(): void
    {
        $mine = $this->project->tasks()->create(['title' => 'Mine', 'start_date' => '2026-11-01', 'end_date' => '2026-11-05', 'assignee_id' => $this->member->id]);
        $pmTask = $this->project->tasks()->create(['title' => 'PM task', 'start_date' => '2026-11-01', 'end_date' => '2026-11-05', 'assignee_id' => $this->pm->id]);
        $other = Project::create(['organization_id' => $this->organization->id, 'name' => 'Beta', 'start_date' => '2026-11-01', 'end_date' => '2026-12-31']);
        $other->members()->create(['user_id' => $this->member->id, 'role' => 'member', 'status' => 'active']);
        $otherTask = $other->tasks()->create(['title' => 'Other', 'start_date' => '2026-11-01', 'end_date' => '2026-11-05', 'assignee_id' => $this->member->id]);
        $invitation = ProjectInvitation::create(['organization_id' => $this->organization->id, 'project_id' => $this->project->id, 'email' => $this->member->email, 'role' => 'member', 'token_hash' => hash('sha256', 'x'), 'expires_at' => now()->addDay()]);

        $this->actingAs($this->pm)->get(route('projects.show', $this->project))->assertOk()->assertSee('参加メンバー')->assertSee(route('projects.members.destroy', [$this->project, $this->membership($this->member)]), false);
        $this->actingAs($this->pm)->delete(route('projects.members.destroy', [$this->project, $this->membership($this->member)]))
            ->assertRedirect(route('projects.show', $this->project))->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('project_members', ['project_id' => $this->project->id, 'user_id' => $this->member->id]);
        $this->assertNull($mine->fresh()->assignee_id);
        $this->assertSame(1, $mine->fresh()->lock_version);
        $this->assertSame($this->pm->id, $pmTask->fresh()->assignee_id);
        // 他プロジェクトと事業者への所属はそのまま。
        $this->assertSame($this->member->id, $otherTask->fresh()->assignee_id);
        $this->assertDatabaseHas('project_members', ['project_id' => $other->id, 'user_id' => $this->member->id]);
        $this->assertDatabaseHas('organization_members', ['organization_id' => $this->organization->id, 'user_id' => $this->member->id]);
        $this->assertNotNull($invitation->fresh()->revoked_at);
    }

    public function test_only_owner_can_remove_pm_and_members_cannot_remove_anyone(): void
    {
        $second = User::factory()->create();
        $this->organization->members()->create(['user_id' => $second->id, 'role' => 'pm', 'status' => 'active']);
        $this->project->members()->create(['user_id' => $second->id, 'role' => 'pm', 'status' => 'active']);

        $this->actingAs($this->member)->delete(route('projects.members.destroy', [$this->project, $this->membership($this->pm)]))->assertForbidden();
        $this->actingAs($this->pm)->delete(route('projects.members.destroy', [$this->project, $this->membership($second)]))->assertForbidden();
        $this->actingAs($this->pm)->delete(route('projects.members.destroy', [$this->project, $this->membership($this->pm)]))->assertForbidden();

        $this->actingAs($this->owner)->delete(route('projects.members.destroy', [$this->project, $this->membership($second)]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('project_members', ['project_id' => $this->project->id, 'user_id' => $second->id]);
    }

    public function test_pm_cannot_remove_self_or_member_of_another_project(): void
    {
        $other = Project::create(['organization_id' => $this->organization->id, 'name' => 'Beta', 'start_date' => '2026-11-01', 'end_date' => '2026-12-31']);
        $otherMembership = $other->members()->create(['user_id' => $this->member->id, 'role' => 'member', 'status' => 'active']);
        $ownerAsMember = $this->project->members()->create(['user_id' => $this->owner->id, 'role' => 'member', 'status' => 'active']);

        $this->actingAs($this->owner)->delete(route('projects.members.destroy', [$this->project, $ownerAsMember]))->assertSessionHasErrors('member');
        $this->actingAs($this->pm)->delete(route('projects.members.destroy', [$this->project, $otherMembership]))->assertNotFound();
        $this->assertDatabaseHas('project_members', ['id' => $otherMembership->id]);
        $this->assertDatabaseHas('project_members', ['id' => $ownerAsMember->id]);
    }
}
