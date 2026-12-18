<?php

namespace App\Services\Pickup;

use App\Support\SearchTerm;
use Illuminate\Http\Request;

/** The student list's search and level filter, cleaned up. Anything invalid falls back to a default. */
final readonly class StudentPickupFilters
{
    public function __construct(
        public ?string $search,
        public ?string $level,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $level = self::string($request, 'level');

        return new self(
            search: SearchTerm::clean(self::string($request, 'search')),
            level: $level !== null && in_array($level, (array) config('verifigate.pickup.eligible_levels'), true)
                ? $level
                : null,
        );
    }

    /** @return list<string> */
    public function words(): array
    {
        return SearchTerm::words($this->search);
    }

    /** @return array{search: string, level: string|null} */
    public function toArray(): array
    {
        return ['search' => $this->search ?? '', 'level' => $this->level];
    }

    /** A repeated or array parameter (?level[]=x) is treated as missing. */
    private static function string(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) ? $value : null;
    }
}
