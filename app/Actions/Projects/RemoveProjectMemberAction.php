<?php

namespace App\Actions\Projects;

use App\Events\TaskUpdated;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * プロジェクトからメンバーを解任する。
 * 解任されたメンバーが担当していたタスクは担当者「未定」（assignee_id = null）に戻す。
 * 事業者への所属や他プロジェクトへの参加には影響しない。
 */
class RemoveProjectMemberAction
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @return int 担当者を未定に戻したタスク数
     */
    public function execute(Project $project, ProjectMember $membership): int
    {
        return DB::transaction(function () use ($project, $membership) {
            $user = $membership->user;

            // 論理削除済みも含めて担当を外す。有効なタスクは楽観ロックの版を進め、画面へ変更を配信する。
            $tasks = Task::withTrashed()->where('project_id', $project->id)->where('assignee_id', $membership->user_id)->lockForUpdate()->get();
            foreach ($tasks as $task) {
                $task->assignee_id = null;
                $task->lock_version++;
                $task->save();
                if (! $task->trashed()) {
                    TaskUpdated::dispatch($task);
                }
            }

            if ($user) {
                $project->invitations()
                    ->whereRaw('LOWER(email) = ?', [Str::lower($user->email)])
                    ->whereNull('accepted_at')
                    ->whereNull('revoked_at')
                    ->update(['revoked_at' => now()]);
            }

            $this->audit->record($project, 'project.member_removed', [], [
                'user_id' => $membership->user_id, 'role' => $membership->role, 'unassigned_tasks' => $tasks->count(),
            ]);
            $membership->delete();

            return $tasks->count();
        });
    }
}
