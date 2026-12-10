@extends('layouts.app')
@section('title', 'マニュアル')
@php
    // 画面キャプチャ（左）と解説（右）の組。画像は public/images/manual に縮小して配置している。
    $steps = [
        ['img' => '01-top', 'title' => 'トップページ', 'body' => '<p>Great Gantt のトップページです。初めて利用する場合は、ログインボタンの下にある<strong>「事業者を登録」</strong>をクリックします。</p><p>このマニュアルは<strong>「マニュアル」</strong>ボタンからいつでも開けます。</p>'],
        ['img' => '02-register', 'title' => '事業者登録', 'body' => '<p>事業者と代表者アカウントを同時に作成します。各項目を入力して<strong>「ワークスペースを作成」</strong>をクリックします。</p><dl class="manual-input"><dt>事業者名</dt><dd>テスト</dd><dt>代表者名</dt><dd>テスト太郎</dd><dt>メールアドレス</dt><dd>sample@test.com</dd><dt>パスワード／パスワード確認</dt><dd>passwordtest1234</dd></dl>'],
        ['img' => '03-mypage', 'title' => 'マイページ（HOME）', 'body' => '<p>登録が完了すると、自動的にログインしてマイページ（HOME）が表示されます。</p><p>まだプロジェクトがないので、<strong>「プロジェクト作成」</strong>ボタンをクリックします。上部メニューの「プロジェクト作成」からも作成できます。</p>'],
        ['img' => '04-project-create', 'title' => 'プロジェクト作成', 'body' => '<p>プロジェクトの基本情報とスケジュールを入力します。期間は1ヶ月とします。</p><dl class="manual-input"><dt>プロジェクト名</dt><dd>テストプロジェクト</dd><dt>開始日</dt><dd>2026/12/10</dd><dt>終了予定日</dt><dd>2027/01/09</dd><dt>プロジェクトPM</dt><dd>テスト太郎（自分）</dd></dl><p class="mt-3">入力後、画面下の<strong>「プロジェクト作成」</strong>をクリックします。</p>'],
        ['img' => '05-project-created', 'title' => 'プロジェクト管理ページ', 'body' => '<p>プロジェクトが作成され、プロジェクト管理ページが表示されます。期間・PM・進捗・メンバー数を確認できます。</p><p>タスクを登録するには<strong>「タスク作成」</strong>をクリックします。</p>'],
        ['img' => '06-task-create', 'title' => 'タスクを作成', 'body' => '<p>タスク名・担当者・期間を入力して<strong>「作成」</strong>をクリックします。担当者は自分（テスト太郎）を選びます。</p><p>同じ手順で、次の3つのタスクを1週間ずつ登録します。</p><dl class="manual-input"><dt>設計</dt><dd>2026/12/10 〜 2026/12/16</dd><dt>実装</dt><dd>2026/12/17 〜 2026/12/23</dd><dt>テスト</dt><dd>2026/12/24 〜 2026/12/30</dd></dl>'],
        ['img' => '07-task-list', 'title' => 'タスク一覧', 'body' => '<p>プロジェクト管理ページのタスク一覧に3件のタスクが並びます。ステータスはすべて「着手前」です。</p><p>タスク名をクリックすると、そのタスクのタスク票が開きます。ここでは<strong>「設計」</strong>を開きます。</p>'],
        ['img' => '08-status-in-progress', 'title' => '設計のステータスを「着手中」にする', 'body' => '<p>タスク票の<strong>ステータス</strong>を「着手中」に変更し、<strong>「変更を保存」</strong>をクリックします。</p><p>右下に「タスクを保存しました。」と表示されれば完了です。</p>'],
        ['img' => '09-wbs', 'title' => 'WBSを表示', 'body' => '<p>上部メニューの<strong>「WBS」</strong>をクリックすると、ガントチャート形式のWBSが表示されます。</p><p>各タスクの期間がバーで表示され、設計のステータスが「着手中」になっていることも確認できます。</p>'],
        ['img' => '10-wbs-progress-input', 'title' => 'WBSで進捗率を変更', 'body' => '<p>WBSで<strong>「設計」</strong>の行をクリックして選択すると、上部に編集ツールが表示されます。</p><p><strong>進捗</strong>欄に「100」と入力します。バーの黒いゲージ端をドラッグして進捗を変えることもできます。</p>'],
        ['img' => '11-wbs-progress-saved', 'title' => '進捗率を保存', 'body' => '<p><strong>「保存」</strong>をクリックすると、「WBSを更新しました。」と表示され、設計の進捗が100%になります。</p><p>バー上の黒いゲージが右端まで伸びていることを確認してください。</p>'],
        ['img' => '12-task-completed', 'title' => 'タスク票で「終了」にする', 'body' => '<p>タスク票（設計）に戻り、<strong>ステータス</strong>を「終了」（完了）に変更して<strong>「変更を保存」</strong>をクリックします。</p><p>右上の「現在のステータス」が「終了」に、進捗が100%になっていることを確認します。</p>'],
        ['img' => '13-comment-input', 'title' => 'コメントを入力', 'body' => '<p>タスク票の下部にある<strong>コメント</strong>欄に「完了しました」と入力します。</p>'],
        ['img' => '14-comment-posted', 'title' => 'コメントを登録', 'body' => '<p><strong>「投稿」</strong>をクリックすると、コメントが登録され一覧に表示されます。</p><p>コメントには「返信」を付けて、メンバー同士でやり取りできます。</p>'],
        ['img' => '15-wbs-completed', 'title' => 'WBSで完了を確認', 'body' => '<p>再びWBSに移動し、設計が<strong>100%</strong>・ステータス「終了」になっていることを確認します。</p><p>完了したタスクのバーは水色で表示されます（凡例「完了」）。</p>'],
        ['img' => '16-invite', 'title' => 'ユーザーを招待', 'body' => '<p>プロジェクト管理ページに戻り、タスク一覧の右上にある<strong>「招待」</strong>をクリックします。</p><p>招待するユーザーの氏名・メールアドレス・ポジションを入力し、<strong>「招待メールを送信」</strong>をクリックします。</p><dl class="manual-input"><dt>メールアドレス</dt><dd>sample22@test.com</dd><dt>ポジション</dt><dd>メンバー</dd></dl>'],
        ['img' => '17-invite-sent', 'title' => '招待の確認', 'body' => '<p>招待メールが送信され、プロジェクト管理ページの<strong>「招待承認待ち」</strong>に表示されます。</p><p>招待リンクの有効期限は7日間です。必要に応じて「再送」「取消」ができます。招待されたユーザーがメールのリンクからパスワードを設定すると、参加メンバーに追加されます。</p>'],
    ];
@endphp
@section('content')
<div id="manual-top" class="manual-header">
    <div>
        <p class="eyebrow">USER MANUAL</p>
        <h1>Great Gantt マニュアル</h1>
        <p class="text-secondary mb-0">事業者登録からプロジェクト作成、タスク管理、WBS、ユーザー招待までの基本的な流れを説明します。</p>
    </div>
    <a href="{{ route('top') }}" class="btn-flat-back" data-manual-back><i class="bi bi-house-door"></i>トップに戻る</a>
</div>

<nav class="manual-toc" aria-label="目次">
    <p class="eyebrow">CONTENTS</p>
    <ol>
        @foreach($steps as $i => $step)
            <li><a href="#step-{{ $i + 1 }}">{{ $step['title'] }}</a></li>
        @endforeach
    </ol>
</nav>

@foreach($steps as $i => $step)
    <section id="step-{{ $i + 1 }}" class="manual-step">
        <a class="manual-shot" href="{{ asset('images/manual/'.$step['img'].'.jpg') }}" target="_blank" rel="noopener">
            <img src="{{ asset('images/manual/'.$step['img'].'.jpg') }}" alt="{{ $step['title'] }}の画面" loading="lazy" width="960">
        </a>
        <div class="manual-text">
            <h2><span>{{ $i + 1 }}</span>{{ $step['title'] }}</h2>
            {!! $step['body'] !!}
        </div>
    </section>
@endforeach

<div class="text-center py-4">
    <a href="{{ route('top') }}" class="btn-flat-back"><i class="bi bi-house-door"></i>トップに戻る</a>
</div>

<a href="{{ route('top') }}" class="btn-flat-top" aria-label="トップに戻る"><i class="bi bi-house-door"></i>トップに戻る</a>
@endsection
