<?php

namespace App\Providers;

use App\Models\User;
use App\Services\CurrentOrganization;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // 「いま操作している事業者」はリクエスト単位で解決する。
        $this->app->scoped(CurrentOrganization::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();
        Gate::before(fn (User $user) => $user->is_system_admin ? true : null);
    }
}
