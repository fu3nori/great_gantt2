<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function redirectToHome(Request $request): RedirectResponse
    {
        return redirect()->route($request->user() ? 'home' : 'login');
    }

    public function __invoke(Request $request)
    {
        $user = $request->user();
        $query = Project::query()->with(['members.user', 'tasks'])->latest();
        if (! $user->is_system_admin) {
            $ownedOrganizations = $user->organizationMemberships()->where('role', 'owner')->where('status', 'active')->pluck('organization_id');
            $projectIds = $user->projectMemberships()->where('status', 'active')->pluck('project_id');
            $query->where(fn ($q) => $q->whereIn('organization_id', $ownedOrganizations)->orWhereIn('id', $projectIds));
        }

        // プロジェクトが無くても事業者単位でユーザーを招待できるよう、招待可能な事業者を渡す。
        $inviteOrganization = $user->organizationMemberships()
            ->where('status', 'active')
            ->whereIn('role', ['owner', 'pm'])
            ->with('organization')
            ->orderByRaw("CASE WHEN role = 'owner' THEN 0 ELSE 1 END")
            ->first()?->organization;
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
