<?php

namespace App\Http\Controllers;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Services\CurrentOrganization;
use Illuminate\Http\Request;

class WbsController extends Controller
{
    /** 表示する最小の日数。 */
    private const MIN_DAYS = 120;

    public function __invoke(Request $request, CurrentOrganization $current)
    {
        $user = $request->user();
        // 「今日」はクライアントの時計ではなくサーバーで決める。画面表示時にこの日付へ自動ジャンプする。
        $today = now()->startOfDay();

        $query = Project::query()->with(['members.user', 'tasks' => fn ($q) => $q->with('assignee')->orderBy('sort_order')->orderBy('id')])->orderBy('name');
        $projects = $current->scopeVisibleProjects($query, $user)->get();
        $tasks = $projects->flatMap(fn (Project $project) => $project->tasks);

        $starts = $projects->pluck('start_date')->merge($tasks->pluck('start_date'))->push($today)->filter();
        $ends = $projects->pluck('end_date')->merge($tasks->pluck('end_date'))->push($today)->filter();
        $min = $starts->sortBy(fn ($date) => $date->timestamp)->first()->copy()->startOfDay()->subDays(7);
        $max = $ends->sortByDesc(fn ($date) => $date->timestamp)->first()->copy()->startOfDay()->addDays(30);
        // Carbon 3 の diffInDays は符号付きのため、必ず「古い日付 → 新しい日付」の向きで比較する。
        if ($min->diffInDays($max) < self::MIN_DAYS - 1) {
            $max = $min->copy()->addDays(self::MIN_DAYS - 1);
        }

        $dates = collect();
        for ($date = $min->copy(); $date->lte($max); $date->addDay()) {
            $dates->push($date->copy());
        }

        return view('wbs.index', compact('projects', 'dates', 'today') + ['statuses' => TaskStatus::cases()]);
    }
}
