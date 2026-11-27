<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Services\CurrentOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class OrganizationSelectionTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['is_system_admin' => true]);
        $this->orgA = Organization::create(['name' => 'A社', 'status' => 'active']);
        $this->orgB = Organization::create(['name' => 'B社', 'status' => 'active']);
    }

    private function join(User $user, Organization $organization, string $role): void
    {
        $organization->members()->create(['user_id' => $user->id, 'role' => $role, 'status' => 'active', 'joined_at' => now()]);
    }

    private function project(Organization $organization, string $name, ?User $member = null): Project
    {
        $project = Project::create(['organization_id' => $organization->id, 'name' => $name, 'start_date' => now()->subDays(3), 'end_date' => now()->addDays(10)]);
        if ($member) {
            $project->members()->create(['user_id' => $member->id, 'role' => 'member', 'status' => 'active']);
        }

        return $project;
    }

    public function test_user_in_multiple_organizations_selects_one_after_login(): void
    {
        $user = User::factory()->create(['password' => 'password']);
        $this->join($user, $this->orgA, 'owner');
        $this->join($user, $this->orgB, 'member');

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('organizations.select'));
        $this->get(route('home'))->assertRedirect(route('organizations.select'));
        $this->get(route('wbs'))->assertRedirect(route('organizations.select'));
        $this->get(route('organizations.select'))->assertOk()->assertSee('A社')->assertSee('B社')->assertSee('代表')->assertSee('メンバー');

        // owner の事業者を選ぶとダッシュボード、member の事業者を選ぶと HOME（直前に開こうとした WBS が優先）。
        $this->post(route('organizations.select.store'), ['organization_id' => $this->orgA->id])->assertRedirect(route('wbs'));
        $this->assertSame($this->orgA->id, session(CurrentOrganization::SESSION_KEY));
        $this->post(route('organizations.select.store'), ['organization_id' => $this->orgA->id])->assertRedirect(route('organizations.dashboard', $this->orgA));
        $this->post(route('organizations.select.store'), ['organization_id' => $this->orgB->id])->assertRedirect(route('home'));
        $this->get(route('home'))->assertOk()->assertSee('事業者を切り替え')->assertSee('B社');
    }

    public function test_user_in_single_organization_skips_selection(): void
    {
        $pm = User::factory()->create(['password' => 'password']);
        $this->join($pm, $this->orgA, 'pm');

        $this->post(route('login'), ['email' => $pm->email, 'password' => 'password'])->assertRedirect(route('home'));
        $this->get(route('home'))->assertOk()->assertDontSee('事業者を切り替え');
        $this->get(route('organizations.select'))->assertRedirect(route('home'));
    }

    public function test_cannot_select_organization_user_does_not_belong_to(): void
    {
        $user = User::factory()->create();
        $this->join($user, $this->orgA, 'member');
        $this->join($user, $this->orgB, 'member');
        $outsider = Organization::create(['name' => 'C社', 'status' => 'active']);

        $this->actingAs($user)->post(route('organizations.select.store'), ['organization_id' => $outsider->id])->assertForbidden();
        $this->assertNull(session(CurrentOrganization::SESSION_KEY));
    }

    public function test_home_and_wbs_show_only_projects_of_selected_organization(): void
    {
        $user = User::factory()->create();
        $this->join($user, $this->orgA, 'pm');
        $this->join($user, $this->orgB, 'owner');
        $this->project($this->orgA, 'A-Project', $user);
        $this->project($this->orgA, 'A-Hidden');
        $this->project($this->orgB, 'B-Project');

        $this->actingAs($user)->post(route('organizations.select.store'), ['organization_id' => $this->orgA->id]);
        $this->get(route('home'))->assertOk()->assertSee('A-Project')->assertDontSee('A-Hidden')->assertDontSee('B-Project');
        $this->get(route('wbs'))->assertOk()->assertSee('A-Project')->assertDontSee('B-Project');

        // B社では owner なので、参加していないプロジェクトも含め B社のプロジェクトだけが見える。
        $this->post(route('organizations.select.store'), ['organization_id' => $this->orgB->id]);
        $this->get(route('home'))->assertOk()->assertSee('B-Project')->assertDontSee('A-Project');
    }

    public function test_wbs_marks_server_today_and_includes_it_even_for_old_projects(): void
    {
        Carbon::setTestNow('2026-11-27 10:00:00');
        $owner = User::factory()->create();
        $this->join($owner, $this->orgA, 'owner');
        Project::create(['organization_id' => $this->orgA->id, 'name' => 'Old', 'start_date' => '2026-01-01', 'end_date' => '2026-02-01']);

        $this->actingAs($owner)->get(route('wbs'))
            ->assertOk()
            ->assertSee('data-today="2026-11-27"', false)
            ->assertSeeInOrder(['data-date="2026-11-27"', 'aria-label="今日"'], false)
            ->assertSee('TODAY');
        Carbon::setTestNow();
    }
}
