<?php

namespace App\Http\Controllers;

use App\Services\CurrentOrganization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function create()
    {
        return view('auth.login');
    }

    public function store(Request $request, CurrentOrganization $current)
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'メールアドレスまたはパスワードが違います。'])->onlyInput('email');
        }
        $request->session()->regenerate();
        $request->session()->forget(CurrentOrganization::SESSION_KEY);

        // 複数事業者に所属している場合は、まず事業者を選択させる（招待リンク等の遷移先は選択後に使う）。
        if ($current->needsSelection($request->user())) {
            return redirect()->route('organizations.select');
        }

        // 代表者（owner）はダッシュボードへ。招待リンク等の遷移先が保存されていればそちらを優先する。
        return redirect()->intended($current->homeUrl($request->user()));
    }

    public function destroy(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
