<?php

namespace App\Enums\Accounts;

enum AuditAction: string
{
    case AccountCreated = 'account.created';
    case AccountEdited = 'account.edited';
    case AccountDeactivated = 'account.deactivated';
    case AccountReactivated = 'account.reactivated';
    case TypeChanged = 'account.type_changed';
    case TemporaryPasswordIssued = 'account.temporary_password_issued';
    case PermissionsChanged = 'permissions.changed';

    public function label(): string
    {
        return match ($this) {
            self::AccountCreated => 'Account created',
            self::AccountEdited => 'Account edited',
            self::AccountDeactivated => 'Account deactivated',
            self::AccountReactivated => 'Account reactivated',
            self::TypeChanged => 'Account type changed',
            self::TemporaryPasswordIssued => 'Temporary password issued',
            self::PermissionsChanged => 'Permissions changed',
        };
    }
}
