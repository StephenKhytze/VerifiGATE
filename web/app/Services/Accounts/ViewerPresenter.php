<?php

namespace App\Services\Accounts;

use App\Enums\Accounts\AccountType;
use App\Models\User;

class ViewerPresenter
{
    /**
     * The layout only has an admin and a faculty menu, so guards get the admin one.
     * Pass $role to show a specific menu, as the dashboards do.
     *
     * @return array{name: string, title: string, role: 'admin'|'faculty'}
     */
    public function for(User $user, ?string $role = null): array
    {
        return [
            'name' => $user->name,
            'title' => $user->account_type->label(),
            'role' => $role ?? ($user->account_type === AccountType::Faculty ? 'faculty' : 'admin'),
        ];
    }
}
