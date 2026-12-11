<?php

namespace App\Services\Accounts;

use App\Enums\Accounts\AccountType;
use App\Enums\Accounts\Permission;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PermissionResolver
{
    /** Shipped default for a role, from config. @return Collection<int, Permission> */
    public function baseline(AccountType $type): Collection
    {
        $keys = config("verifigate.accounts.role_defaults.{$type->value}", []);

        if (in_array('*', $keys, true)) {
            return collect(Permission::cases());
        }

        return collect($keys)
            ->map(fn (string $key) => Permission::tryFrom($key))
            ->filter()
            ->values();
    }

    /** Baseline plus role-level edits. @return Collection<int, Permission> */
    public function roleDefaults(AccountType $type): Collection
    {
        $edits = DB::table('role_permissions')
            ->where('account_type', $type->value)
            ->pluck('allowed', 'permission');

        return $this->apply($this->baseline($type), $edits);
    }

    /** Per-user differences. @return Collection<string, int|bool> */
    public function overrides(User $user): Collection
    {
        return DB::table('user_permissions')
            ->where('user_id', $user->id)
            ->pluck('allowed', 'permission');
    }

    /** What the user can actually do. @return Collection<int, Permission> */
    public function effective(User $user): Collection
    {
        return $this->apply($this->roleDefaults($user->account_type), $this->overrides($user));
    }

    /**
     * @param  Collection<int, Permission>  $permissions
     * @param  Collection<string, int|bool>  $edits
     * @return Collection<int, Permission>
     */
    private function apply(Collection $permissions, Collection $edits): Collection
    {
        $granted = $permissions->map(fn (Permission $p) => $p->value)->all();

        foreach ($edits as $key => $allowed) {
            $granted = $allowed
                ? array_values(array_unique([...$granted, $key]))
                : array_values(array_diff($granted, [$key]));
        }

        return collect(Permission::cases())
            ->filter(fn (Permission $p) => in_array($p->value, $granted, true))
            ->values();
    }
}
