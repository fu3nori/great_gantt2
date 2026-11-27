@extends('layouts.app')
@section('title', '事業者の選択')
@section('content')
@php($roleLabels = ['owner' => '代表', 'pm' => 'PM', 'member' => 'メンバー'])
<div class="page-heading mb-4">
    <p class="eyebrow">SELECT ORGANIZATION</p><h1>事業者を選択</h1>
    <p class="text-secondary mb-0">複数の事業者に所属しています。操作する事業者を選んでください。あとからメニューで切り替えられます。</p>
</div>
<div class="row g-3">
@foreach($memberships as $membership)
    <div class="col-xl-4 col-md-6">
        <form method="post" action="{{ route('organizations.select.store') }}" class="h-100">@csrf
            <input type="hidden" name="organization_id" value="{{ $membership->organization_id }}">
            <button class="project-card h-100 w-100 text-start border-0" data-organization-id="{{ $membership->organization_id }}">
                <div class="d-flex justify-content-between align-items-start">
                    <span class="project-icon"><i class="bi bi-building"></i></span>
                    @if((int) $currentOrganizationId === $membership->organization_id)<span class="status-dot"><i></i> 選択中</span>@endif
                </div>
                <span class="project-title d-block">{{ $membership->organization->name }}</span>
                <p class="project-description mb-0">ポジション：{{ $roleLabels[$membership->role] ?? $membership->role }}</p>
            </button>
        </form>
    </div>
@endforeach
</div>
@endsection
