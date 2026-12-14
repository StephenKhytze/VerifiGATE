<?php

namespace App\Http\Controllers\Accounts;

use App\Enums\Accounts\AuditAction;
use App\Http\Controllers\Controller;
use App\Services\Accounts\AuditLogList;
use App\Services\Accounts\ViewerPresenter;
use App\Support\SearchTerm;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(Request $request, AuditLogList $entries, ViewerPresenter $viewer): Response
    {
        $action = AuditAction::tryFrom($this->queryString($request, 'action') ?? '');
        $search = SearchTerm::clean($this->queryString($request, 'search'));

        return Inertia::render('accounts/audit-log', [
            'viewer' => $viewer->for($request->user()),
            'entries' => $entries->paginate($action, $search),
            'filters' => ['action' => $action?->value, 'search' => $search ?? ''],
            'options' => [
                'actions' => collect(AuditAction::cases())
                    ->map(fn (AuditAction $case) => ['value' => $case->value, 'label' => $case->label()])
                    ->all(),
            ],
        ]);
    }

    /** A repeated or array parameter (?action[]=x) is treated as missing. */
    private function queryString(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) ? $value : null;
    }
}
