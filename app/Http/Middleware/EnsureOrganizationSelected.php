<?php

namespace App\Http\Middleware;

use App\Services\CurrentOrganization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 複数事業者に所属するユーザーが事業者を未選択のまま画面へ入らないよう、選択画面へ誘導する。
 */
class EnsureOrganizationSelected
{
    public function __construct(private CurrentOrganization $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $this->current->needsSelection($user)) {
            if ($request->expectsJson()) {
                abort(409, '事業者を選択してください。');
            }
            if ($request->isMethod('GET')) {
                session()->put('url.intended', $request->fullUrl());
            }

            return redirect()->route('organizations.select');
        }

        return $next($request);
    }
}
