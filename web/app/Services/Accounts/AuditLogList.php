<?php

namespace App\Services\Accounts;

use App\Enums\Accounts\AuditAction;
use App\Models\AccountAuditLog;
use App\Support\SchoolClock;
use App\Support\SearchTerm;
use Illuminate\Database\Eloquent\Builder;

class AuditLogList
{
    public function __construct(private AuditDetails $details) {}

    /**
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|null>}
     */
    public function paginate(?AuditAction $action, ?string $search, int $perPage = 20): array
    {
        $page = $this->query($action, $search)->paginate($perPage);

        if ($page->lastPage() > 0 && $page->currentPage() > $page->lastPage()) {
            $page = $this->query($action, $search)->paginate($perPage, page: $page->lastPage());
        }

        return [
            'data' => $page->getCollection()
                ->map(fn (AccountAuditLog $log) => $this->row($log))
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

    private function query(?AuditAction $action, ?string $search): Builder
    {
        $query = AccountAuditLog::query();

        if ($action !== null) {
            $query->where('action', $action->value);
        }

        foreach (SearchTerm::words($search) as $word) {
            $like = SearchTerm::like($word);

            $query->where(function (Builder $group) use ($like) {
                $group->where('actor_label', 'like', $like)
                    ->orWhere('subject_label', 'like', $like);
            });
        }

        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    /** @return array<string, mixed> */
    private function row(AccountAuditLog $log): array
    {
        return [
            'id' => $log->id,
            'when' => SchoolClock::local($log->created_at)->format('M j, Y g:i A'),
            'actor' => $log->actor_label,
            'action' => $log->action->value,
            'action_label' => $log->action->label(),
            'subject' => $log->subject_label,
            'details' => $this->details->lines($log),
        ];
    }
}
