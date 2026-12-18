<?php

namespace App\Services\Pickup;

use App\Enums\Visitors\GuardianSort;
use App\Enums\Visitors\GuardianStatus;
use App\Support\SearchTerm;
use Illuminate\Http\Request;

/** The guardians list's search, status filter and sort, cleaned up. Anything invalid falls back to a default. */
final readonly class GuardianFilters
{
    public function __construct(
        public ?string $search,
        public ?GuardianStatus $status,
        public GuardianSort $sort,
    ) {}

    public static function fromRequest(Request $request): self
    {
        return new self(
            search: SearchTerm::clean(self::string($request, 'search')),
            status: GuardianStatus::tryFrom(self::string($request, 'status') ?? ''),
            sort: GuardianSort::tryFrom(self::string($request, 'sort') ?? '') ?? GuardianSort::Name,
        );
    }

    /** @return list<string> */
    public function words(): array
    {
        return SearchTerm::words($this->search);
    }

    /** @return array{search: string, status: string|null, sort: string} */
    public function toArray(): array
    {
        return [
            'search' => $this->search ?? '',
            'status' => $this->status?->value,
            'sort' => $this->sort->value,
        ];
    }

    /** A repeated or array parameter (?status[]=x) is treated as missing. */
    private static function string(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) ? $value : null;
    }
}
