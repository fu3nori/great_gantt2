<?php

namespace App\Http\Controllers;

use App\Actions\Organizations\RemoveOrganizationMemberAction;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Services\CurrentOrganization;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * 事業者代表（owner）向けダッシュボード。ユーザーの招待・一覧・削除を行う。
 */
class OrganizationDashboardController extends Controller
{
    public function show(Request $request, Organization $organization, CurrentOrganization $current)
    {
        $this->authorize('manageMembers', $organization);
        // 開いた事業者のダッシュボードを、そのまま操作対象の事業者にする。
        $current->select($request->user(), $organization->id);

        $members = $organization->members()
            ->with('user')
            ->orderByRaw("CASE role WHEN 'owner' THEN 0 WHEN 'pm' THEN 1 ELSE 2 END")
            ->orderBy('id')
            ->paginate(10)
            ->withQueryString();
        // 削除で最終ページが空になった場合は、存在する最後のページへ戻す。
        if ($members->isEmpty() && $members->currentPage() > 1) {
            return redirect()->route('organizations.dashboard', [$organization, 'page' => max($members->lastPage(), 1)]);
        }

        $invitations = $organization->invitations()
            ->whereNull('project_id')
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->latest()
            ->get();

        return view('organizations.dashboard', compact('organization', 'members', 'invitations'));
    }

    public function destroyMember(Request $request, Organization $organization, OrganizationMember $member, RemoveOrganizationMemberAction $remove)
    {
        $this->authorize('manageMembers', $organization);

        if ($member->user_id === $request->user()->id) {
            throw ValidationException::withMessages(['member' => '自分自身は削除できません。']);
        }
        if ($member->role === 'owner') {
            throw ValidationException::withMessages(['member' => '代表者（owner）は削除できません。']);
        }

        $name = $member->user->name;
        $remove->execute($organization, $member);

        return redirect()
            ->route('organizations.dashboard', [$organization, 'page' => $request->integer('page', 1)])
            ->with('success', $name.'さんを'.$organization->name.'から削除しました。');
    }
}
