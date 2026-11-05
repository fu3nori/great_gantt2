@extends('layouts.app')
@section('title', 'パスワード設定')
@section('content')
<div class="auth-shell auth-shell-compact">
    <section class="auth-intro">
        <div class="brand-mark brand-mark-lg"><i class="bi bi-shield-lock"></i></div>
        <p class="eyebrow mt-4">CREATE YOUR ACCOUNT</p>
        <h1>パスワードを設定</h1>
        <p class="lead">パスワードを設定すると、{{ $invitation->project?->name ?? $invitation->organization->name }} に参加できます。</p>
    </section>

    <section class="auth-card">
        <p class="eyebrow">ACCOUNT SETUP</p>
        <h2>アカウント情報</h2>

        <div class="invitation-summary">
            @if($invitation->name)
                <span>氏名</span><strong>{{ $invitation->name }}</strong>
            @endif
            <span>メールアドレス</span><strong>{{ $invitation->email }}</strong>
            <span>事業者</span><strong>{{ $invitation->organization->name }}</strong>
            <span>プロジェクト</span><strong>{{ $invitation->project?->name ?? '未割当（参加後に追加されます）' }}</strong>
            <span>ポジション</span><strong>{{ $invitation->role === 'pm' ? 'PM' : 'メンバー' }}</strong>
        </div>

        @include('invitations._password_form')

        <a class="btn btn-link w-100 mt-2" href="{{ route('invitations.show', $token) }}">招待内容に戻る</a>
    </section>
</div>
@endsection
