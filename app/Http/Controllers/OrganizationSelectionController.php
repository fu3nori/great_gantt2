<?php

namespace App\Http\Controllers;

use App\Services\CurrentOrganization;
use Illuminate\Http\Request;

/**
 * ログイン後、複数の事業者に所属するユーザーが操作対象の事業者を選ぶ。
 */
class OrganizationSelectionController extends Controller
{
    public function create(Request $request, CurrentOrganization $current)
    {
        $memberships = $current->selectableMemberships($request->user());
        if ($memberships->count() <= 1 && ! $request->user()->is_system_admin) {
            return redirect($current->homeUrl($request->user()));
        }

        return view('organizations.select', [
            'memberships' => $memberships,
            'currentOrganizationId' => session(CurrentOrganization::SESSION_KEY),
        ]);
    }

    public function store(Request $request, CurrentOrganization $current)
    {
        $data = $request->validate(['organization_id' => ['required', 'integer']], [], ['organization_id' => '事業者']);
        abort_unless($current->select($request->user(), (int) $data['organization_id']), 403, 'この事業者は選択できません。');

        $organization = $current->organization($request->user());

        return redirect()->intended($current->homeUrl($request->user()))
            ->with('success', $organization->name.'を選択しました。');
    }
}
