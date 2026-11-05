{{-- DBに存在しないユーザー向け: アカウント作成（パスワード設定）と招待承認を同時に行う --}}
<form method="post" action="{{ route('invitations.accept', $token) }}">
    @csrf
    @if(!$invitation->name)
        <label class="form-label" for="name">お名前</label>
        <input class="form-control mb-3" id="name" name="name" value="{{ old('name') }}" maxlength="255" autocomplete="name" required>
    @endif

    <label class="form-label" for="password">パスワード</label>
    <input class="form-control mb-2" id="password" type="password" name="password" minlength="8" autocomplete="new-password" required>
    <p class="form-text mb-3">8文字以上で入力してください。ログイン時は {{ $invitation->email }} とこのパスワードを使用します。</p>

    <label class="form-label" for="password_confirmation">パスワード確認</label>
    <input class="form-control mb-4" id="password_confirmation" type="password" name="password_confirmation" minlength="8" autocomplete="new-password" required>

    <button class="btn btn-primary btn-lg w-100">パスワードを設定して招待を承認</button>
</form>
