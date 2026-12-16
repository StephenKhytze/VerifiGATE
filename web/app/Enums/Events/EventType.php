<?php

namespace App\Enums\Events;

enum EventType: string
{
    case Major = 'major';
    case Department = 'department';

    public function label(): string
    {
        return match ($this) {
            self::Major => 'Major Event',
            self::Department => 'Department Event',
        };
    }
}
