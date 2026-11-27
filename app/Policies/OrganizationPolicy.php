<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;

class OrganizationPolicy
{
    /**
     * 事業者レベル（プロジェクト未指定）でメンバーを招待できるか。
     * 代表者（owner）と事業者所属のPMが対象。
     */
    public function inviteMember(User $user, Organization $organization): bool
    {
        return $this->hasRole($user, $organization, ['owner', 'pm']);
    }

    /**
     * 事業者レベルでPMを招待できるのは代表者（owner）のみ。
     */
    public function invitePm(User $user, Organization $organization): bool
    {
        return $this->hasRole($user, $organization, ['owner']);
    }

    /**
     * ダッシュボードの閲覧・ユーザー削除ができるのは代表者（owner）のみ。
     */
    public function manageMembers(User $user, Organization $organization): bool
    {
        return $this->hasRole($user, $organization, ['owner']);
    }

    private function hasRole(User $user, Organization $organization, array $roles): bool
    {
        return $user->organizationMemberships()
            ->where('organization_id', $organization->id)
            ->whereIn('role', $roles)
            ->where('status', 'active')
            ->exists();
    }
}
