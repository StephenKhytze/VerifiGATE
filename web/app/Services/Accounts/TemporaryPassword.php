<?php

namespace App\Services\Accounts;

use Random\Engine\Secure;
use Random\Randomizer;

/** Generates one-time passwords like K7mp-Qx4r-Tz9w for new and reset accounts. */
class TemporaryPassword
{
    // Look-alike characters (I, O, l, 0, 1) are left out so it is easy to read out or type.
    private const UPPER = 'ABCDEFGHJKLMNPQRSTUVWXYZ';

    private const LOWER = 'abcdefghijkmnopqrstuvwxyz';

    private const DIGITS = '23456789';

    public function generate(): string
    {
        $random = new Randomizer(new Secure);

        $characters = [
            $this->pick($random, self::UPPER),
            $this->pick($random, self::LOWER),
            $this->pick($random, self::DIGITS),
        ];

        $all = self::UPPER.self::LOWER.self::DIGITS;

        while (count($characters) < 12) {
            $characters[] = $this->pick($random, $all);
        }

        return implode('-', str_split(implode('', $random->shuffleArray($characters)), 4));
    }

    private function pick(Randomizer $random, string $set): string
    {
        return $set[$random->getInt(0, strlen($set) - 1)];
    }
}
