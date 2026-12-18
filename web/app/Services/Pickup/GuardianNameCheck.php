<?php

namespace App\Services\Pickup;

use App\Models\Guardian;
use App\Services\IdScan\Names;

/**
 * The gate matches a visitor to a guardian by first and last name only, so two active guardians
 * with very similar names could never be told apart. This finds such a clash.
 */
final class GuardianNameCheck
{
    public function conflict(string $first, string $last, ?int $exceptId = null): ?Guardian
    {
        $min = (float) config('verifigate.thresholds.guardian_min');
        $needle = "{$first} {$last}";

        return Guardian::query()
            ->where('is_active', true)
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->get()
            ->first(fn (Guardian $guardian) => Names::ratio($needle, "{$guardian->first_name} {$guardian->last_name}") >= $min);
    }
}
