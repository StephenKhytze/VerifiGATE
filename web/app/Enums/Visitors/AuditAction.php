<?php

namespace App\Enums\Visitors;

enum AuditAction: string
{
    case GuardianCreated = 'guardian_created';
    case GuardianUpdated = 'guardian_updated';
    case GuardianDeactivated = 'guardian_deactivated';
    case GuardianReactivated = 'guardian_reactivated';
    case AuthorizationAdded = 'authorization_added';
    case AuthorizationRemoved = 'authorization_removed';

    public function label(): string
    {
        return match ($this) {
            self::GuardianCreated => 'Guardian added',
            self::GuardianUpdated => 'Guardian edited',
            self::GuardianDeactivated => 'Guardian deactivated',
            self::GuardianReactivated => 'Guardian reactivated',
            self::AuthorizationAdded => 'Authorization added',
            self::AuthorizationRemoved => 'Authorization removed',
        };
    }
}
