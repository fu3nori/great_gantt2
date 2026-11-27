<?php

namespace App\Actions\Organizations;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * 事業者からユーザーを削除する。
 *
 * users は「メールアドレス＝1アカウント」で全事業者共通のため、削除対象はこの事業者への所属
 * （organization_members）と、この事業者のプロジェクトへの参加・担当だけに限定する。
 * 他事業者の所属は一切変更しない。どの事業者にも所属しなくなった場合のみ users 行を削除する。
 */
class RemoveOrganizationMemberAction
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @return bool users 行まで削除した場合は true
     */
    public function execute(Organization $organization, OrganizationMember $membership): bool
    {
        return DB::transaction(function () use ($organization, $membership) {
            $user = User::lockForUpdate()->findOrFail($membership->user_id);
            // 論理削除済みプロジェクトも復元時に矛盾しないよう対象に含める。
            $projectIds = Project::withTrashed()->where('organization_id', $organization->id)->pluck('id');

            ProjectMember::whereIn('project_id', $projectIds)->where('user_id', $user->id)->delete();
            Task::withTrashed()->whereIn('project_id', $projectIds)->where('assignee_id', $user->id)->update(['assignee_id' => null]);
            $organization->invitations()
                ->whereRaw('LOWER(email) = ?', [Str::lower($user->email)])
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $this->audit->record($organization, 'organization.member_removed', [], [
                'user_id' => $user->id, 'email' => $user->email, 'role' => $membership->role,
            ]);
            $membership->delete();

            $hasOtherOrganizations = $user->organizationMemberships()->exists();
            if (! $hasOtherOrganizations && ! $user->is_system_admin) {
                $user->delete();

                return true;
            }

            return false;
        });
    }
}
