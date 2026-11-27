<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\CurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function redirectToHome(Request $request): RedirectResponse
    {
        return redirect()->route($request->user() ? 'home' : 'login');
    }

    public function __invoke(Request $request, CurrentOrganization $current)
    {
        $user = $request->user();
        // 選択中の事業者のプロジェクトだけを表示する。
        $query = $current->scopeVisibleProjects(Project::query()->with(['members.user', 'tasks'])->latest(), $user);

        // プロジェクトが無くても事業者単位でユーザーを招待できるよう、選択中の事業者を渡す（owner / pm のみ）。
        $membership = $current->membership($user);
        $inviteOrganization = $membership && in_array($membership->role, ['owner', 'pm'], true) ? $membership->organization : null;
        $organizationInvitations = $inviteOrganization
            ? $inviteOrganization->invitations()->whereNull('project_id')->whereNull('accepted_at')->latest()->get()
            : collect();

        return view('home', [
            'projects' => $query->get(),
            'inviteOrganization' => $inviteOrganization,
            'organizationInvitations' => $organizationInvitations,
        ]);
    }
}
