<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * WBSに表示されるプロジェクトの範囲。
 * 事業者代表（owner）は事業者内の全プロジェクト、PM・メンバーは自分が参加しているプロジェクトのみ。
 */
class WbsVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_wbs_shows_only_assigned_projects_to_pm_and_member_and_all_to_owner(): void
    {
        User::factory()->create(['is_system_admin' => true]);
        $organization = Organization::create(['name' => 'A社', 'status' => 'active']);
        [$owner, $pm, $member] = User::factory()->count(3)->create()->all();
        foreach ([[$owner, 'owner'], [$pm, 'pm'], [$member, 'member']] as [$user, $role]) {
            $organization->members()->create(['user_id' => $user->id, 'role' => $role, 'status' => 'active']);
        }
        $make = fn (string $name) => Project::create(['organization_id' => $organization->id, 'name' => $name, 'start_date' => now()->subDay(), 'end_date' => now()->addDays(10)]);
        $pmProject = $make('PM-Project');
        $memberProject = $make('Member-Project');
        $make('Nobody-Project');
        $pmProject->members()->create(['user_id' => $pm->id, 'role' => 'pm', 'status' => 'active']);
        $memberProject->members()->create(['user_id' => $member->id, 'role' => 'member', 'status' => 'active']);

        $this->actingAs($pm)->get(route('wbs'))->assertOk()
            ->assertSee('PM-Project')->assertDontSee('Member-Project')->assertDontSee('Nobody-Project');
        $this->actingAs($member)->get(route('wbs'))->assertOk()
            ->assertSee('Member-Project')->assertDontSee('PM-Project')->assertDontSee('Nobody-Project');
        $this->actingAs($owner)->get(route('wbs'))->assertOk()
            ->assertSee('PM-Project')->assertSee('Member-Project')->assertSee('Nobody-Project');

        // 解任されたらWBSにも表示されなくなる。
        $memberProject->members()->where('user_id', $member->id)->delete();
        $this->actingAs($member)->get(route('wbs'))->assertOk()->assertDontSee('Member-Project');
    }
}
