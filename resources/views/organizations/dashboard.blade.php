@extends('layouts.app')
@section('title', 'ダッシュボード')
@section('content')
@php($roleLabels = ['owner' => '代表', 'pm' => 'PM', 'member' => 'メンバー'])
<div class="page-heading d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div><p class="eyebrow">OWNER DASHBOARD</p><h1>{{ $organization->name }}</h1><p class="text-secondary mb-0">事業者に所属するユーザーの招待・削除を行います。</p></div>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#dashboardInviteModal"><i class="bi bi-person-plus me-1"></i> ユーザー招待</button>
        <a class="btn btn-outline-primary" href="{{ route('home') }}"><i class="bi bi-grid-1x2 me-1"></i> プロジェクト一覧</a>
    </div>
</div>

<div class="content-panel">
    <div class="panel-heading"><div><p class="eyebrow">MEMBERS</p><h3>ユーザー一覧 <span>{{ $members->total() }}</span></h3></div></div>
    @if($members->isEmpty())
        <div class="empty-table"><i class="bi bi-people"></i><p class="mb-0 mt-2">ユーザーがいません。</p></div>
    @else
    <div class="table-responsive"><table class="table task-table align-middle"><thead><tr><th>氏名</th><th>メールアドレス</th><th>ポジション</th><th>状態</th><th>参加日</th><th></th></tr></thead><tbody>
    @foreach($members as $member)<tr>
        <td>{{ $member->user->name }}</td>
        <td>{{ $member->user->email }}</td>
        <td>{{ $roleLabels[$member->role] ?? $member->role }}</td>
        <td>{{ $member->status === 'active' ? '有効' : $member->status }}</td>
        <td>{{ $member->joined_at?->format('Y/m/d') ?? '—' }}</td>
        <td class="text-end">
            @if($member->role !== 'owner' && $member->user_id !== auth()->id())
            <form method="post" action="{{ route('organizations.members.destroy', [$organization, $member]) }}" onsubmit="return confirm(@js($member->user->name.'さんを'.$organization->name."から削除しますか？\n他の事業者での所属には影響しません。"))">
                @csrf @method('DELETE')
                <input type="hidden" name="page" value="{{ $members->currentPage() }}">
                <button class="btn btn-sm btn-outline-danger"><i class="bi bi-person-x"></i> 削除</button>
            </form>
            @endif
        </td>
    </tr>@endforeach
    </tbody></table></div>
    @if($members->hasPages())<div class="px-3 pt-3">{{ $members->links() }}</div>@endif
    @endif
</div>

@if($invitations->isNotEmpty())
<div class="content-panel mt-4"><div class="panel-heading"><div><p class="eyebrow">PENDING INVITATIONS</p><h3>招待承認待ち <span>{{ $invitations->count() }}</span></h3></div></div>
<div class="table-responsive"><table class="table task-table align-middle"><thead><tr><th>氏名</th><th>メールアドレス</th><th>ポジション</th><th>有効期限</th><th></th></tr></thead><tbody>
@foreach($invitations as $invitation)<tr>
    <td>{{ $invitation->name }}</td><td>{{ $invitation->email }}</td><td>{{ $roleLabels[$invitation->role] ?? $invitation->role }}</td>
    <td>{{ $invitation->expires_at->format('Y/m/d H:i') }}{{ $invitation->expires_at->isPast() ? '（期限切れ）' : '' }}</td>
    <td><div class="d-flex gap-1 justify-content-end">
        <form method="post" action="{{ route('organizations.invitations.resend', [$organization, $invitation]) }}">@csrf @method('PATCH')<button class="btn btn-sm btn-light"><i class="bi bi-arrow-repeat"></i> 再送</button></form>
        <form method="post" action="{{ route('organizations.invitations.revoke', [$organization, $invitation]) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">取消</button></form>
    </div></td>
</tr>@endforeach
</tbody></table></div></div>
@endif

<div class="modal fade" id="dashboardInviteModal" tabindex="-1" aria-labelledby="dashboardInviteModalLabel">
    <div class="modal-dialog"><form class="modal-content" method="post" action="{{ route('organizations.invitations.store', $organization) }}">@csrf
        <div class="modal-header"><div><p class="eyebrow">INVITE USER</p><h4 class="modal-title" id="dashboardInviteModalLabel">{{ $organization->name }}へユーザーを招待</h4></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="閉じる"></button></div>
        <div class="modal-body">@include('invitations._form', ['formId' => 'dashboard', 'canInvitePm' => true])</div>
        <div class="modal-footer"><button class="btn btn-primary"><i class="bi bi-send"></i> 招待メールを送信</button></div>
    </form></div>
</div>
@endsection
