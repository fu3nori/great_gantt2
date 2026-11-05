<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectInvitation;
use App\Models\User;
use App\Notifications\ProjectInvitationNotification;
use App\Notifications\TaskCommentPostedNotification;
use App\Notifications\TaskProgressChangedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class GanttWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function initializeSystem(): User
    {
        return User::factory()->create(['is_system_admin' => true]);
    }

    private function workspace(): array
    {
        $systemAdmin = $this->initializeSystem();
        $owner = User::factory()->create();
        $pm = User::factory()->create();
        $member = User::factory()->create();
        $organization = Organization::create(['name' => 'Test Inc.', 'status' => 'active']);
        foreach ([[$owner, 'owner'], [$pm, 'pm'], [$member, 'member']] as [$user, $role]) {
            $organization->members()->create(['user_id' => $user->id, 'role' => $role, 'status' => 'active', 'joined_at' => now()]);
        }
        $project = Project::create(['organization_id' => $organization->id, 'name' => 'Alpha', 'start_date' => '2026-08-01', 'end_date' => '2026-10-01', 'created_by' => $owner->id]);
        foreach ([[$owner, 'pm'], [$pm, 'pm'], [$member, 'member']] as [$user, $role]) {
            $project->members()->create(['user_id' => $user->id, 'role' => $role, 'status' => 'active', 'joined_at' => now()]);
        }

        return compact('systemAdmin', 'owner', 'pm', 'member', 'organization', 'project');
    }

    public function test_owner_registration_creates_organization_membership(): void
    {
        $this->initializeSystem();
        $this->post('/register-owner', ['name' => 'Owner', 'email' => 'owner@example.com', 'organization_name' => 'Acme', 'password' => 'password', 'password_confirmation' => 'password'])->assertRedirect(route('home'));
        $this->assertDatabaseHas('organization_members', ['role' => 'owner', 'status' => 'active']);
    }

    public function test_initial_setup_registers_the_system_administrator(): void
    {
        $this->get('/')->assertRedirect(route('setup.admin.create'));
        $this->get(route('setup.admin.create'))->assertOk()->assertSee('システム管理者登録');

        $this->post(route('setup.admin.store'), [
            'name' => 'Initial Admin',
            'email' => 'initial-admin@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('admin.index'));

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'email' => 'initial-admin@example.com',
            'is_system_admin' => true,
            'status' => 'active',
        ]);
        $this->get(route('setup.admin.create'))->assertRedirect(route('home'));
    }

    public function test_project_can_have_multiple_pms_without_pm_id(): void
    {
        ['owner' => $owner,'pm' => $pm] = $this->workspace();
        $this->actingAs($owner)->post(route('projects.store'), ['name' => 'Bravo', 'start_date' => '2026-09-01', 'end_date' => '2026-11-01', 'pm_user_ids' => [$owner->id, $pm->id]])->assertRedirect();
        $project = Project::where('name', 'Bravo')->firstOrFail();
        $this->assertSame(2, $project->members()->where('role', 'pm')->count());
        $this->assertFalse(\Schema::hasColumn('projects', 'pm_id'));
    }

    public function test_member_cannot_delete_project_but_owner_soft_deletes_it(): void
    {
        ['owner' => $owner,'member' => $member,'project' => $project] = $this->workspace();
        $this->actingAs($member)->delete(route('projects.destroy', $project))->assertForbidden();
        $this->actingAs($owner)->delete(route('projects.destroy', $project))->assertRedirect(route('home'));
        $this->assertSoftDeleted($project);
    }

    public function test_task_rejects_outside_assignee_and_invalid_dates(): void
    {
        ['member' => $member,'project' => $project] = $this->workspace();
        $outsider = User::factory()->create();
        $this->actingAs($member)->post(route('tasks.store', $project), ['title' => 'Invalid', 'assignee_id' => $outsider->id, 'start_date' => '2026-09-10', 'end_date' => '2026-09-01', 'progress' => 0, 'status' => 'not_started'])->assertSessionHasErrors(['assignee_id', 'end_date']);
    }

    public function test_optimistic_lock_conflict_returns_409(): void
    {
        ['member' => $member,'project' => $project] = $this->workspace();
        $task = $project->tasks()->create(['title' => 'Task', 'start_date' => '2026-09-01', 'end_date' => '2026-09-05', 'created_by' => $member->id]);
        $this->actingAs($member)->patchJson(route('tasks.update', [$project, $task]), ['progress' => 50, 'lock_version' => 0])->assertOk()->assertJsonPath('task.lock_version', 1);
        $this->actingAs($member)->patchJson(route('tasks.update', [$project, $task]), ['progress' => 60, 'lock_version' => 0])->assertStatus(409)->assertJsonPath('task.lock_version', 1);
    }

    public function test_progress_and_comment_notifications_are_queued_for_project_members(): void
    {
        Notification::fake();
        ['owner' => $owner,'member' => $member,'project' => $project] = $this->workspace();
        $task = $project->tasks()->create(['title' => 'Notify', 'start_date' => '2026-09-01', 'end_date' => '2026-09-05', 'created_by' => $owner->id]);
        $this->actingAs($owner)->patchJson(route('tasks.update', [$project, $task]), ['progress' => 75, 'lock_version' => 0])->assertOk();
        Notification::assertSentTo($member, TaskProgressChangedNotification::class);
        $this->actingAs($owner)->post(route('comments.store', [$project, $task]), ['body' => 'レビューをお願いします'])->assertRedirect();
        Notification::assertSentTo($member, TaskCommentPostedNotification::class);
    }

    public function test_completed_status_sets_progress_to_100(): void
    {
        ['member' => $member,'project' => $project] = $this->workspace();
        $task = $project->tasks()->create(['title' => 'Done', 'start_date' => '2026-09-01', 'end_date' => '2026-09-05', 'progress' => 30, 'created_by' => $member->id]);
        $this->actingAs($member)->patchJson(route('tasks.update', [$project, $task]), ['status' => 'completed', 'lock_version' => 0])
            ->assertOk()
            ->assertJsonPath('task.status', 'completed')
            ->assertJsonPath('status_label', TaskStatus::Completed->label());
        $this->assertSame(100, $task->fresh()->progress);
        $this->assertSame(TaskStatus::Completed, $task->fresh()->status);
    }

    public function test_invitation_rejects_expired_and_accepts_valid_hashed_token(): void
    {
        ['owner' => $owner,'organization' => $organization,'project' => $project] = $this->workspace();
        $token = 'known-secure-token';
        ProjectInvitation::create(['organization_id' => $organization->id, 'project_id' => $project->id, 'invited_by' => $owner->id, 'email' => 'new@example.com', 'role' => 'member', 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addHour()]);
        $this->get(route('invitations.show', $token))
            ->assertOk()
            ->assertSee('name="password"', false)
            ->assertSee('name="password_confirmation"', false);
        $this->get(route('invitations.password', $token))
            ->assertOk()
            ->assertSee('パスワードを設定')
            ->assertSee('name="password"', false);
        $this->post(route('invitations.accept', $token), ['name' => 'New User', 'password' => 'password', 'password_confirmation' => 'password'])->assertRedirect(route('home'));
        $this->assertDatabaseHas('project_members', ['project_id' => $project->id, 'role' => 'member']);
        $expired = 'expired-token';
        ProjectInvitation::create(['organization_id' => $organization->id, 'project_id' => $project->id, 'email' => 'old@example.com', 'role' => 'member', 'token_hash' => hash('sha256', $expired), 'expires_at' => now()->subMinute()]);
        $this->get(route('invitations.show', $expired))->assertStatus(410);
    }

    public function test_home_invitation_form_stores_name_and_position_and_sends_mail(): void
    {
        Notification::fake();
        ['owner' => $owner, 'project' => $project] = $this->workspace();

        $this->actingAs($owner)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('aria-label="Alphaへユーザーを招待"', false)
            ->assertSee('氏名')
            ->assertSee('メールアドレス')
            ->assertSee('ポジション');

        $this->actingAs($owner)
            ->post(route('projects.invitations.store', $project), [
                'name' => '招待 太郎',
                'email' => 'INVITED@example.com',
                'role' => 'pm',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $invitation = ProjectInvitation::where('email', 'invited@example.com')->firstOrFail();
        $this->assertSame('招待 太郎', $invitation->name);
        $this->assertSame('pm', $invitation->role);
        $this->assertNotSame('', $invitation->token_hash);
        Notification::assertSentOnDemand(ProjectInvitationNotification::class, function ($notification, $channels, $notifiable) use ($invitation) {
            $mail = $notification->toMail($notifiable);

            return $notifiable->routes['mail'] === 'invited@example.com'
                && $notification->invitation->is($invitation)
                && $mail->greeting === '招待 太郎 様'
                && str_contains($mail->actionUrl, '/invitations/');
        });
    }

    public function test_invitation_rejects_existing_member_and_duplicate_pending_invitation(): void
    {
        Notification::fake();
        ['owner' => $owner, 'member' => $member, 'project' => $project] = $this->workspace();

        $this->actingAs($owner)
            ->from(route('home'))
            ->post(route('projects.invitations.store', $project), [
                'name' => $member->name,
                'email' => $member->email,
                'role' => 'member',
            ])
            ->assertRedirect(route('home'))
            ->assertSessionHasErrors('email');

        $payload = ['name' => '重複 花子', 'email' => 'duplicate@example.com', 'role' => 'member'];
        $this->actingAs($owner)->post(route('projects.invitations.store', $project), $payload)->assertSessionHasNoErrors();
        $this->actingAs($owner)
            ->from(route('home'))
            ->post(route('projects.invitations.store', $project), $payload)
            ->assertRedirect(route('home'))
            ->assertSessionHasErrors('email');
        $this->assertSame(1, ProjectInvitation::where('email', 'duplicate@example.com')->count());
    }

    public function test_new_user_accepts_with_invited_name_and_existing_user_returns_to_invitation_after_login(): void
    {
        ['owner' => $owner, 'organization' => $organization, 'project' => $project] = $this->workspace();
        $newToken = 'new-user-token';
        ProjectInvitation::create([
            'organization_id' => $organization->id,
            'project_id' => $project->id,
            'invited_by' => $owner->id,
            'email' => 'named@example.com',
            'name' => '招待時の氏名',
            'role' => 'member',
            'token_hash' => hash('sha256', $newToken),
            'expires_at' => now()->addHour(),
        ]);

        $this->get(route('invitations.show', $newToken))
            ->assertOk()
            ->assertSee('招待時の氏名')
            ->assertSee('name="password"', false)
            ->assertDontSee('name="name"', false);
        $this->get(route('invitations.password', $newToken))
            ->assertOk()
            ->assertSee('招待時の氏名')
            ->assertSee('name="password_confirmation"', false);
        $this->post(route('invitations.accept', $newToken), [
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('home'));
        $this->assertDatabaseHas('users', ['email' => 'named@example.com', 'name' => '招待時の氏名']);

        $existing = User::factory()->create(['email' => 'existing-invite@example.com', 'password' => 'password']);
        $existingToken = 'existing-user-token';
        ProjectInvitation::create([
            'organization_id' => $organization->id,
            'project_id' => $project->id,
            'invited_by' => $owner->id,
            'email' => $existing->email,
            'name' => '入力された別名',
            'role' => 'member',
            'token_hash' => hash('sha256', $existingToken),
            'expires_at' => now()->addHour(),
        ]);

        $this->post(route('logout'));
        $invitationUrl = route('invitations.show', $existingToken);
        $this->get($invitationUrl)->assertOk()->assertSessionHas('url.intended', $invitationUrl);
        $this->get(route('invitations.password', $existingToken))->assertRedirect($invitationUrl);
        $this->post(route('login'), ['email' => $existing->email, 'password' => 'password'])->assertRedirect($invitationUrl);
        $this->post(route('invitations.accept', $existingToken))->assertRedirect(route('home'));
        $this->assertDatabaseHas('project_members', ['project_id' => $project->id, 'user_id' => $existing->id, 'role' => 'member']);
        $this->assertSame($existing->name, $existing->fresh()->name);
    }

    public function test_primary_gui_pages_render_with_shared_project_data(): void
    {
        ['owner' => $owner,'project' => $project] = $this->workspace();
        $task = $project->tasks()->create(['title' => 'Rendered task', 'start_date' => now()->subDay(), 'end_date' => now()->addDays(3), 'progress' => 40, 'status' => 'in_progress', 'created_by' => $owner->id]);
        $this->actingAs($owner)->get(route('top'))->assertRedirect(route('home'));
        $this->actingAs($owner)->get(route('home'))->assertOk()->assertSee('Alpha')->assertSee('40%');
        $this->actingAs($owner)->get(route('projects.show', $project))->assertOk()->assertSee('Rendered task');
        $this->actingAs($owner)->get(route('tasks.show', [$project, $task]))
            ->assertOk()
            ->assertSee('Rendered task')
            ->assertSee('現在のステータス')
            ->assertSee(TaskStatus::InProgress->label())
            ->assertSee('data-task-status-badge', false)
            ->assertSee('コメント');
        $this->actingAs($owner)->get(route('wbs'))->assertOk()->assertSee('WBS / ガントチャート')->assertSee('Rendered task')->assertSee('TODAY')->assertSee('scrollPrevDay')->assertSee('scrollNextDay')->assertSee('data-date="2026-10-01"', false)->assertSee('data-project-url="'.route('projects.show', $project).'"', false)->assertSee('data-delete-url="'.route('projects.destroy', $project).'"', false);
    }

    public function test_only_system_admin_can_restore_soft_deleted_data(): void
    {
        ['member' => $member, 'project' => $project] = $this->workspace();
        $project->delete();
        $admin = User::factory()->create(['is_system_admin' => true]);
        $this->actingAs($member)->get(route('admin.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.index'))->assertOk()->assertSee('Alpha');
        $this->actingAs($admin)->patch(route('admin.trash.restore', ['project', $project->id]))->assertRedirect();
        $this->assertNotSoftDeleted($project);
    }

    public function test_system_admin_can_list_suspend_and_reactivate_every_organization(): void
    {
        [
            'systemAdmin' => $systemAdmin,
            'member' => $member,
            'organization' => $organization,
        ] = $this->workspace();
        $otherOrganization = Organization::create(['name' => 'Other Inc.', 'status' => 'active']);

        $this->actingAs($systemAdmin)
            ->get(route('admin.index'))
            ->assertOk()
            ->assertSee($organization->name)
            ->assertSee($otherOrganization->name);

        $this->actingAs($member)
            ->patch(route('admin.organizations.status', $organization))
            ->assertForbidden();
        $this->assertSame('active', $organization->fresh()->status);

        $this->actingAs($systemAdmin)
            ->patch(route('admin.organizations.status', $organization))
            ->assertRedirect();
        $this->assertSame('suspended', $organization->fresh()->status);

        $suspendedLog = ActivityLog::query()->where('action', 'organization.suspended')->firstOrFail();
        $this->assertSame($systemAdmin->id, $suspendedLog->user_id);
        $this->assertSame($organization->id, $suspendedLog->organization_id);
        $this->assertSame(['status' => ['before' => 'active', 'after' => 'suspended']], $suspendedLog->changes);

        $this->actingAs($systemAdmin)
            ->patch(route('admin.organizations.status', $organization))
            ->assertRedirect();
        $this->assertSame('active', $organization->fresh()->status);

        $reactivatedLog = ActivityLog::query()->where('action', 'organization.reactivated')->firstOrFail();
        $this->assertSame($organization->id, $reactivatedLog->organization_id);
        $this->assertSame(['status' => ['before' => 'suspended', 'after' => 'active']], $reactivatedLog->changes);
    }

    public function test_invitation_can_be_revoked_and_resent_with_a_new_hash(): void
    {
        Notification::fake();
        ['owner' => $owner, 'organization' => $organization, 'project' => $project] = $this->workspace();
        $invitation = ProjectInvitation::create(['organization_id' => $organization->id, 'project_id' => $project->id, 'invited_by' => $owner->id, 'email' => 'invite@example.com', 'role' => 'member', 'token_hash' => hash('sha256', 'first'), 'expires_at' => now()->addHour()]);
        $this->actingAs($owner)->delete(route('projects.invitations.revoke', [$project, $invitation]))->assertRedirect();
        $this->assertNotNull($invitation->fresh()->revoked_at);
        $oldHash = $invitation->token_hash;
        $this->actingAs($owner)->patch(route('projects.invitations.resend', [$project, $invitation]))->assertRedirect();
        $this->assertNull($invitation->fresh()->revoked_at);
        $this->assertNotSame($oldHash, $invitation->fresh()->token_hash);
    }

    public function test_owner_can_invite_user_from_home_right_after_registration_without_project(): void
    {
        Notification::fake();
        $this->initializeSystem();
        $this->post('/register-owner', ['name' => 'Owner', 'email' => 'fresh-owner@example.com', 'organization_name' => 'Fresh Inc.', 'password' => 'password', 'password_confirmation' => 'password'])->assertRedirect(route('home'));
        $organization = Organization::where('name', 'Fresh Inc.')->firstOrFail();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('ユーザー招待')
            ->assertSee(route('organizations.invitations.store', $organization), false)
            ->assertSee('<option value="pm"', false);

        $this->post(route('organizations.invitations.store', $organization), ['name' => '未割当 太郎', 'email' => 'Unassigned@example.com', 'role' => 'member'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $invitation = ProjectInvitation::where('email', 'unassigned@example.com')->firstOrFail();
        $this->assertNull($invitation->project_id);
        $this->assertSame($organization->id, $invitation->organization_id);
        Notification::assertSentOnDemand(ProjectInvitationNotification::class, function ($notification, $channels, $notifiable) {
            $mail = $notification->toMail($notifiable);

            return $mail->subject === '【Great Gantt】事業者への招待' && str_contains(implode('', $mail->introLines), 'Fresh Inc.');
        });

        $this->get(route('home'))->assertSee('unassigned@example.com');
        $this->post(route('organizations.invitations.store', $organization), ['name' => '未割当 太郎', 'email' => 'unassigned@example.com', 'role' => 'member'])
            ->assertSessionHasErrors('email');

        $this->patch(route('organizations.invitations.resend', [$organization, $invitation]))->assertRedirect();
        $this->delete(route('organizations.invitations.revoke', [$organization, $invitation]))->assertRedirect();
        $this->assertNotNull($invitation->fresh()->revoked_at);
    }

    public function test_new_user_sets_password_on_approval_screen_for_organization_invitation_and_can_log_in(): void
    {
        ['owner' => $owner, 'organization' => $organization] = $this->workspace();
        $token = 'organization-token';
        ProjectInvitation::create(['organization_id' => $organization->id, 'project_id' => null, 'invited_by' => $owner->id, 'email' => 'nopj@example.com', 'name' => '未割当 花子', 'role' => 'pm', 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay()]);

        $this->get(route('invitations.show', $token))
            ->assertOk()
            ->assertSee($organization->name)
            ->assertSee('未割当（参加後に追加されます）')
            ->assertSee('name="password"', false);

        $this->post(route('invitations.accept', $token), ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->assertDatabaseMissing('users', ['email' => 'nopj@example.com']);

        $this->post(route('invitations.accept', $token), ['password' => 'secret-pass', 'password_confirmation' => 'secret-pass'])->assertRedirect(route('home'));
        $user = User::where('email', 'nopj@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('organization_members', ['organization_id' => $organization->id, 'user_id' => $user->id, 'role' => 'pm', 'status' => 'active']);
        $this->assertDatabaseMissing('project_members', ['user_id' => $user->id]);
        $this->get(route('home'))->assertOk();

        $this->post(route('logout'));
        $this->post(route('login'), ['email' => 'nopj@example.com', 'password' => 'secret-pass'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->get(route('invitations.show', $token))->assertStatus(410);
    }

    public function test_new_user_invitation_switches_account_when_someone_else_is_logged_in(): void
    {
        ['owner' => $owner, 'organization' => $organization, 'project' => $project] = $this->workspace();
        $token = 'switch-token';
        ProjectInvitation::create(['organization_id' => $organization->id, 'project_id' => $project->id, 'invited_by' => $owner->id, 'email' => 'switch@example.com', 'name' => '切替 次郎', 'role' => 'member', 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay()]);

        $this->actingAs($owner)->get(route('invitations.show', $token))->assertOk()->assertSee('name="password"', false);
        $this->actingAs($owner)->post(route('invitations.accept', $token), ['password' => 'password', 'password_confirmation' => 'password'])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs(User::where('email', 'switch@example.com')->firstOrFail());
    }

    public function test_organization_invitation_permissions(): void
    {
        Notification::fake();
        ['pm' => $pm, 'member' => $member, 'organization' => $organization] = $this->workspace();
        $other = Organization::create(['name' => 'Other Inc.', 'status' => 'active']);
        $payload = ['name' => '権限 確認', 'email' => 'perm@example.com', 'role' => 'member'];

        $this->actingAs($member)->get(route('home'))->assertOk()->assertDontSee('organizationInviteModal');
        $this->actingAs($member)->post(route('organizations.invitations.store', $organization), $payload)->assertForbidden();
        $this->actingAs($pm)->post(route('organizations.invitations.store', $organization), ['role' => 'pm'] + $payload)->assertForbidden();
        $this->actingAs($pm)->post(route('organizations.invitations.store', $other), $payload)->assertForbidden();
        $this->actingAs($pm)->post(route('organizations.invitations.store', $organization), $payload)->assertSessionHasNoErrors();
        $this->actingAs($pm)->post(route('organizations.invitations.store', $organization), ['email' => $member->email, 'name' => 'x', 'role' => 'member'])->assertSessionHasErrors('email');
    }
}
