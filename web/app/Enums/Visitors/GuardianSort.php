<?php

namespace App\Enums\Visitors;

enum GuardianSort: string
{
    case Name = 'name';
    case Newest = 'newest';

    public function label(): string
    {
        return match ($this) {
            self::Name => 'Name',
            self::Newest => 'Newest',
        };
    }
}
