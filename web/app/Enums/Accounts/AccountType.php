<?php

namespace App\Enums\Accounts;

enum AccountType: string
{
    case Admin = 'admin';
    case Faculty = 'faculty';
    case Guard = 'guard';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** Morph-map key of the kind of record that owns this type of account. */
    public function ownerKey(): string
    {
        return match ($this) {
            self::Faculty => 'faculty',
            self::Admin, self::Guard => 'employee',
        };
    }
}
