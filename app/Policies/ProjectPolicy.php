<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Services\CurrentOrganization;

class ProjectPolicy
{
    public function view(User $user, Project $project): bool
    {
        return $this->owner($user, $project) || $this->member($user, $project);
    }

    public function create(User $user): bool
    {
        // 選択中の事業者で owner / pm の場合のみ作成できる。
        return in_array(app(CurrentOrganization::class)->role($user), ['owner', 'pm'], true);
    }

    public function update(User $user, Project $project): bool
    {
        return $this->owner($user, $project) || $this->pm($user, $project);
    }

    public function delete(User $user, Project $project): bool
    {
        return $this->update($user, $project);
    }

    public function inviteMember(User $user, Project $project): bool
    {
        return $this->update($user, $project);
    }

    /**
     * メンバーを解任できるのは事業者代表（owner）とプロジェクトのPM。
     * PMを解任できるのは owner のみ（PMの招待と同じ権限）。
     */
    public function removeMember(User $user, Project $project, ProjectMember $member): bool
    {
        if ($member->project_id !== $project->id) {
            return false;
        }

        return $member->role === 'pm' ? $this->owner($user, $project) : $this->update($user, $project);
    }

    public function invitePm(User $user, Project $project): bool
    {
        return $this->owner($user, $project);
    }

    private function owner(User $user, Project $project): bool
    {
        return $user->organizationMemberships()->where('organization_id', $project->organization_id)->where('role', 'owner')->where('status', 'active')->exists();
    }

    private function pm(User $user, Project $project): bool
    {
        return $user->projectMemberships()->where('project_id', $project->id)->where('role', 'pm')->where('status', 'active')->exists();
    }

    private function member(User $user, Project $project): bool
    {
        return $user->projectMemberships()->where('project_id', $project->id)->where('status', 'active')->exists();
    }
}
