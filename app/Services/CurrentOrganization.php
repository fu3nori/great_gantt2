<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * ログイン中ユーザーが「いま操作している事業者」をセッションで管理する。
 * 複数事業者に所属するユーザーはログイン後に選択し、1社のみの場合は自動で決まる。
 */
class CurrentOrganization
{
    public const SESSION_KEY = 'current_organization_id';

    /** 同一リクエスト内での再計算を避けるキャッシュ（リクエスト・ユーザー・セッション値が同じ場合のみ有効）。 */
    private ?string $cacheKey = null;

    private ?object $cachedRequest = null;

    private ?OrganizationMember $resolved = null;

    /**
     * 選択可能な所属（有効な所属かつ有効な事業者）。
     *
     * @return Collection<int, OrganizationMember>
     */
    public function selectableMemberships(User $user): Collection
    {
        return $user->organizationMemberships()
            ->where('status', 'active')
            ->whereHas('organization', fn ($query) => $query->where('status', 'active'))
            ->with('organization')
            ->orderBy('id')
            ->get();
    }

    /**
     * 現在の事業者への所属。未選択または無効になっていれば、1社のみの場合に限り自動で選択する。
     */
    public function membership(?User $user = null): ?OrganizationMember
    {
        $user ??= auth()->user();
        if (! $user) {
            return null;
        }
        if ($this->cachedRequest === request() && $this->cacheKey === $this->key($user)) {
            return $this->resolved;
        }

        $memberships = $this->selectableMemberships($user);
        $membership = $memberships->firstWhere('organization_id', session(self::SESSION_KEY));
        if (! $membership && $memberships->count() === 1) {
            $membership = $memberships->first();
            session([self::SESSION_KEY => $membership->organization_id]);
        }
        if (! $membership) {
            session()->forget(self::SESSION_KEY);
        }

        $this->remember($user, $membership);

        return $membership;
    }

    public function organization(?User $user = null): ?Organization
    {
        return $this->membership($user)?->organization;
    }

    public function role(?User $user = null): ?string
    {
        return $this->membership($user)?->role;
    }

    /**
     * 選択が必要か（複数事業者に所属し、まだ有効な事業者を選んでいない）。
     */
    public function needsSelection(User $user): bool
    {
        return ! $user->is_system_admin && $this->membership($user) === null && $this->selectableMemberships($user)->count() > 1;
    }

    public function select(User $user, int $organizationId): bool
    {
        $membership = $this->selectableMemberships($user)->firstWhere('organization_id', $organizationId);
        if (! $membership) {
            return false;
        }
        session([self::SESSION_KEY => $organizationId]);
        $this->remember($user, $membership);

        return true;
    }

    /**
     * 事業者が決まった後の既定の遷移先。代表者はダッシュボード、それ以外は HOME。
     */
    public function homeUrl(User $user): string
    {
        $membership = $this->membership($user);

        return $membership?->role === 'owner'
            ? route('organizations.dashboard', $membership->organization_id)
            : route('home');
    }

    /**
     * プロジェクト一覧を、現在の事業者内でユーザーが閲覧できるものに絞り込む。
     * 代表者は事業者内の全プロジェクト、それ以外は参加中のプロジェクトのみ。システム管理者は絞り込まない。
     */
    public function scopeVisibleProjects(Builder $query, User $user): Builder
    {
        if ($user->is_system_admin) {
            return $query;
        }
        $membership = $this->membership($user);
        if (! $membership) {
            return $query->whereRaw('1 = 0');
        }
        $query->where('organization_id', $membership->organization_id);
        if ($membership->role !== 'owner') {
            $query->whereIn('id', $user->projectMemberships()->where('status', 'active')->select('project_id'));
        }

        return $query;
    }

    private function remember(User $user, ?OrganizationMember $membership): void
    {
        $this->resolved = $membership;
        $this->cacheKey = $this->key($user);
        $this->cachedRequest = request();
    }

    private function key(User $user): string
    {
        return $user->id.':'.session(self::SESSION_KEY);
    }
}
