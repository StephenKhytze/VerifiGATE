<?php

namespace App\Services\Accounts;

use App\Enums\Accounts\AccountType;
use App\Models\Employee;
use App\Models\Faculty;
use App\Models\User;
use App\Support\SearchTerm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class OwnerSearch
{
    /** Columns the search looks at. A fixed list: user input is only ever a bound value. */
    private const SEARCH_COLUMNS = ['last_name', 'first_name', 'middle_name', 'employee_no'];

    /**
     * Active owners of the right kind that have no account yet.
     * Pass the account being edited so its current owner stays available.
     *
     * @return Collection<int, Faculty|Employee>
     */
    public function available(AccountType $type, ?string $term, ?User $ignoring = null, int $limit = 20): Collection
    {
        $query = $this->base($type, $ignoring);

        foreach (SearchTerm::words(SearchTerm::clean($term)) as $word) {
            $like = SearchTerm::like($word);

            $query->where(function (Builder $group) use ($like) {
                foreach (self::SEARCH_COLUMNS as $column) {
                    $group->orWhere($column, 'like', $like);
                }
            });
        }

        return $query->orderBy('last_name')->orderBy('first_name')->orderBy('id')->limit($limit)->get();
    }

    /** One owner, but only when it is available for that account type. */
    public function find(AccountType $type, int $id, ?User $ignoring = null): Faculty|Employee|null
    {
        return $this->base($type, $ignoring)->whereKey($id)->first();
    }

    private function base(AccountType $type, ?User $ignoring): Builder
    {
        $model = $type === AccountType::Faculty ? Faculty::class : Employee::class;

        $taken = User::query()
            ->where('owner_type', $type->ownerKey())
            ->whereNotNull('owner_id');

        if ($ignoring !== null) {
            $taken->whereKeyNot($ignoring->id);
        }

        return $model::query()
            ->where('status', 'active')
            ->whereNotIn('id', $taken->select('owner_id'));
    }
}
