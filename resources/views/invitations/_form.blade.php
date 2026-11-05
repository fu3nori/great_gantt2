{{-- $formId: 入力欄IDの接尾辞 / $canInvitePm: PMを選択肢に出すか --}}
<label class="form-label" for="invite-name-{{ $formId }}">氏名</label>
<input class="form-control" id="invite-name-{{ $formId }}" name="name" value="{{ old('name') }}" maxlength="255" autocomplete="name" required>

<label class="form-label mt-3" for="invite-email-{{ $formId }}">メールアドレス</label>
<input class="form-control" id="invite-email-{{ $formId }}" type="email" name="email" value="{{ old('email') }}" maxlength="254" autocomplete="email" required>

<label class="form-label mt-3" for="invite-role-{{ $formId }}">ポジション</label>
<select class="form-select" id="invite-role-{{ $formId }}" name="role" required>
    <option value="member" @selected(old('role') === 'member')>メンバー</option>
    @if($canInvitePm)<option value="pm" @selected(old('role') === 'pm')>PM</option>@endif
</select>

<p class="date-hint mt-3 mb-0"><i class="bi bi-shield-lock"></i> 招待リンクの有効期限は7日間です。リンクを開いた方だけが参加できます。</p>
