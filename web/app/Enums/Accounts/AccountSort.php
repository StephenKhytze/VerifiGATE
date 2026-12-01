<?php

namespace App\Enums\Accounts;

enum AccountSort: string
{
    case Owner = 'owner';
    case Username = 'username';
    case Type = 'type';
    case Newest = 'newest';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner (A–Z)',
            self::Username => 'Username (A–Z)',
            self::Type => 'Account type',
            self::Newest => 'Newest first',
        };
    }
}
