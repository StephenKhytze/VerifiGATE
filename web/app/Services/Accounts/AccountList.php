<?php

namespace App\Services\Accounts;

use App\Enums\Accounts\AccountSort;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use App\Support\SearchTerm;

class AccountList
{
    /** Columns the search looks at. A fixed list: user input is only ever a bound value. */
    private const SEARCH_COLUMNS = [
        'users.username',
        'users.name',
        'faculties.last_name',
        'faculties.first_name',
        'faculties.middle_name',
        'employees.last_name',
        'employees.first_name',
        'employees.middle_name',
    ];

    /** Owner name for sorting; accounts without an owner use their own name, as displayed. */
    private const OWNER_LAST = 'COALESCE(faculties.last_name, employees.last_name, users.name)';

    private const OWNER_FIRST = "COALESCE(faculties.first_name, employees.first_name, '')";

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|null>}
     */
    public function paginate(AccountFilters $filters, User $viewer, int $perPage = 10): array
    {
        $page = $this->query($filters)->paginate($perPage);

        if ($page->lastPage() > 0 && $page->currentPage() > $page->lastPage()) {
            $page = $this->query($filters)->paginate($perPage, page: $page->lastPage());
        }

        return [
            'data' => $page->getCollection()
                ->map(fn (User $user) => $this->row($user, $viewer))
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

    private function query(AccountFilters $filters): Builder
    {
        $query = User::query()
            ->select('users.*')
            ->leftJoin('faculties', function (JoinClause $join) {
                $join->on('faculties.id', '=', 'users.owner_id')
                    ->where('users.owner_type', '=', 'faculty');
            })
            ->leftJoin('employees', function (JoinClause $join) {
                $join->on('employees.id', '=', 'users.owner_id')
                    ->where('users.owner_type', '=', 'employee');
            })
            ->with('owner');

        if ($filters->type !== null) {
            $query->where('users.account_type', $filters->type->value);
        }

        foreach ($filters->words() as $word) {
            $like = SearchTerm::like($word);

            $query->where(function (Builder $group) use ($like) {
                foreach (self::SEARCH_COLUMNS as $column) {
                    $group->orWhere($column, 'like', $like);
                }
            });
        }

        return $this->sorted($query, $filters->sort);
    }

    private function sorted(Builder $query, AccountSort $sort): Builder
    {
        match ($sort) {
            AccountSort::Owner => $query
                ->orderByRaw(self::OWNER_LAST)
                ->orderByRaw(self::OWNER_FIRST),
            AccountSort::Username => $query->orderBy('users.username'),
            AccountSort::Type => $query
                ->orderBy('users.account_type')
                ->orderByRaw(self::OWNER_LAST)
                ->orderByRaw(self::OWNER_FIRST),
            AccountSort::Newest => $query->orderByDesc('users.created_at'),
        };

        return $query->orderBy('users.id', $sort === AccountSort::Newest ? 'desc' : 'asc');
    }

    /** @return array<string, mixed> */
    private function row(User $user, User $viewer): array
    {
        return [
            'id' => $user->id,
            'username' => $user->username,
            'owner' => $user->ownerName(),
            'owner_id' => $user->owner_id,
            'account_type' => $user->account_type->value,
            'is_active' => $user->isActive(),
            'is_self' => $user->is($viewer),
        ];
    }
}
