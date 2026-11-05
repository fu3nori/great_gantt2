@extends('layouts.app')
@section('title', $invitation->project ? 'プロジェクト招待' : '事業者招待')
@section('content')
@php($position = $invitation->role === 'pm' ? 'PM' : 'メンバー')
<div class="auth-shell auth-shell-compact">
    <section class="auth-intro">
        <div class="brand-mark brand-mark-lg"><i class="bi bi-envelope-paper-heart"></i></div>
        <p class="eyebrow mt-4">YOU ARE INVITED</p>
        <h1>{{ $invitation->project?->name ?? $invitation->organization->name }}</h1>
        <p class="lead">{{ $invitation->inviter?->name }} さんから {{ $position }} として招待されています。</p>
    </section>

    <section class="auth-card">
        <p class="eyebrow">{{ $invitation->project ? 'JOIN PROJECT' : 'JOIN ORGANIZATION' }}</p>
        <h2>招待を承認</h2>
        <div class="invitation-summary">
            @if($invitation->name)<span>氏名</span><strong>{{ $invitation->name }}</strong>@endif
            <span>事業者</span><strong>{{ $invitation->organization->name }}</strong>
            <span>プロジェクト</span><strong>{{ $invitation->project?->name ?? '未割当（参加後に追加されます）' }}</strong>
            <span>ポジション</span><strong>{{ $position }}</strong>
            <span>招待先</span><strong>{{ $invitation->email }}</strong>
            <span>有効期限</span><strong>{{ $invitation->expires_at->format('Y/m/d H:i') }}</strong>
        </div>

        @if($existingUser)
            @auth
                @if(Str::lower(auth()->user()->email) === Str::lower($invitation->email))
                    <form method="post" action="{{ route('invitations.accept', $token) }}">@csrf<button class="btn btn-primary btn-lg w-100">招待を承認</button></form>
                @else
                    <div class="alert alert-warning">{{ $invitation->email }} のアカウントでログインしてください。</div>
                @endif
            @else
                <a class="btn btn-primary btn-lg w-100" href="{{ route('login') }}">ログインして承認</a>
            @endauth
        @else
            @auth
                <div class="alert alert-info">現在 {{ auth()->user()->email }} でログイン中です。承認すると {{ $invitation->email }} の新しいアカウントでログインし直します。</div>
            @endauth
            <p class="text-muted mb-3">新しいアカウントのパスワードを設定して参加してください。</p>
            @include('invitations._password_form')
        @endif
    </section>
</div>
@endsection
