<?php

namespace App\Services\Accounts;

use App\Enums\Accounts\AccountSort;
use App\Enums\Accounts\AccountType;
use Illuminate\Http\Request;

/** The list's search, type filter and sort, cleaned up. Anything invalid falls back to a default. */
final readonly class AccountFilters
{
    public const MAX_SEARCH_LENGTH = 100;

    public const MAX_SEARCH_WORDS = 5;

    public function __construct(
        public ?string $search,
        public ?AccountType $type,
        public AccountSort $sort,
    ) {}

    public static function fromRequest(Request $request): self
    {
        return new self(
            search: self::cleanSearch(self::string($request, 'search')),
            type: AccountType::tryFrom(self::string($request, 'type') ?? ''),
            sort: AccountSort::tryFrom(self::string($request, 'sort') ?? '') ?? AccountSort::Owner,
        );
    }

    /** @return list<string> */
    public function words(): array
    {
        if ($this->search === null) {
            return [];
        }

        return array_slice(explode(' ', $this->search), 0, self::MAX_SEARCH_WORDS);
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

    private static function cleanSearch(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
        $value = preg_replace('/\s+/u', ' ', $value) ?? '';
        $value = trim(mb_substr(trim($value), 0, self::MAX_SEARCH_LENGTH));

        return $value === '' ? null : $value;
    }
}
