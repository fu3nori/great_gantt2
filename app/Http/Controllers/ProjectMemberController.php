<?php

namespace App\Http\Controllers;

use App\Actions\Projects\RemoveProjectMemberAction;
use App\Models\Project;
use App\Models\ProjectMember;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ProjectMemberController extends Controller
{
    /**
     * プロジェクトからメンバーを解任する。担当タスクは「未定」に戻る。
     */
    public function destroy(Request $request, Project $project, ProjectMember $member, RemoveProjectMemberAction $remove)
    {
        $this->authorize('removeMember', [$project, $member]);
        if ($member->user_id === $request->user()->id) {
            throw ValidationException::withMessages(['member' => '自分自身は解任できません。']);
        }

        $name = $member->user?->name ?? 'メンバー';
        $count = $remove->execute($project, $member);
        $message = $name.'さんをプロジェクトから解任しました。'.($count > 0 ? '担当していたタスク'.$count.'件の担当者を未定にしました。' : '');

        return redirect()->route('projects.show', $project)->with('success', $message);
    }
}
