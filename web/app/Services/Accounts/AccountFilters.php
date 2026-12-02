<?php

namespace App\Services\Accounts;

use App\Enums\Accounts\AccountSort;
use App\Enums\Accounts\AccountType;
use App\Support\SearchTerm;
use Illuminate\Http\Request;

/** The list's search, type filter and sort, cleaned up. Anything invalid falls back to a default. */
final readonly class AccountFilters
{
    public function __construct(
        public ?string $search,
        public ?AccountType $type,
        public AccountSort $sort,
    ) {}

    public static function fromRequest(Request $request): self
    {
        return new self(
            search: SearchTerm::clean(self::string($request, 'search')),
            type: AccountType::tryFrom(self::string($request, 'type') ?? ''),
            sort: AccountSort::tryFrom(self::string($request, 'sort') ?? '') ?? AccountSort::Owner,
        );
    }

    /** @return list<string> */
    public function words(): array
    {
        return SearchTerm::words($this->search);
    }

    /** @return array{search: string, type: string|null, sort: string} */
    public function toArray(): array
    {
        return [
            'search' => $this->search ?? '',
            'type' => $this->type?->value,
            'sort' => $this->sort->value,
        ];
    }

    /** A repeated or array parameter (?type[]=x) is treated as missing. */
    private static function string(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) ? $value : null;
    }
}
