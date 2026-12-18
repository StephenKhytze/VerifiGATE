<?php

namespace App\Services\Pickup;

use App\Enums\Visitors\GuardianSort;
use App\Enums\Visitors\GuardianStatus;
use App\Models\Guardian;
use App\Services\Notifications\PhoneMask;
use App\Support\SearchTerm;
use Illuminate\Database\Eloquent\Builder;

class GuardianList
{
    /** A fixed list of columns: user input is only ever a bound value. The mobile number is not searchable. */
    private const SEARCH_COLUMNS = ['last_name', 'first_name', 'middle_name', 'external_ref'];

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|null>}
     */
    public function paginate(GuardianFilters $filters, bool $withNumber, int $perPage = 10): array
    {
        $page = $this->query($filters)->paginate($perPage);

        if ($page->lastPage() > 0 && $page->currentPage() > $page->lastPage()) {
            $page = $this->query($filters)->paginate($perPage, page: $page->lastPage());
        }

        return [
            'data' => $page->getCollection()
                ->map(fn (Guardian $guardian) => $this->row($guardian, $withNumber))
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
            ],
        ];
    }

    private function query(GuardianFilters $filters): Builder
    {
        $query = Guardian::query()->withCount([
            'pickupAuthorizations as authorizations_count' => fn ($q) => $q->where('is_active', true),
        ]);

        if ($filters->status !== null) {
            $query->where('is_active', $filters->status === GuardianStatus::Active);
        }

        foreach ($filters->words() as $word) {
            $like = SearchTerm::like($word);

            $query->where(function (Builder $group) use ($like) {
                foreach (self::SEARCH_COLUMNS as $column) {
                    $group->orWhere($column, 'like', $like);
                }
            });
        }

        match ($filters->sort) {
            GuardianSort::Name => $query->orderBy('last_name')->orderBy('first_name')->orderBy('id'),
            GuardianSort::Newest => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        return $query;
    }

    /** @return array<string, mixed> */
    private function row(Guardian $guardian, bool $withNumber): array
    {
        $number = trim((string) $guardian->mobile_number);

        $row = [
            'id' => $guardian->id,
            'name' => $guardian->displayName(),
            'last_name' => $guardian->last_name,
            'first_name' => $guardian->first_name,
            'middle_name' => $guardian->middle_name,
            'suffix' => $guardian->suffix,
            'external_ref' => $guardian->external_ref,
            'mobile_hint' => $number === '' ? null : PhoneMask::hint($number),
            'students' => (int) $guardian->authorizations_count,
            'is_active' => (bool) $guardian->is_active,
        ];

        return $withNumber ? $row + ['mobile_number' => $guardian->mobile_number] : $row;
    }
}
