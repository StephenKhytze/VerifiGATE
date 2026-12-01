<?php

namespace App\Http\Controllers\Accounts;

use App\Enums\Accounts\AccountSort;
use App\Enums\Accounts\AccountType;
use App\Http\Controllers\Controller;
use App\Services\Accounts\AccountFilters;
use App\Services\Accounts\AccountList;
use App\Services\Accounts\ViewerPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function index(Request $request, AccountList $accounts, ViewerPresenter $viewer): Response
    {
        $filters = AccountFilters::fromRequest($request);

        return Inertia::render('accounts/index', [
            'viewer' => $viewer->for($request->user()),
            'accounts' => $accounts->paginate($filters, $request->user()),
            'filters' => $filters->toArray(),
            'options' => [
                'types' => collect(AccountType::cases())
                    ->map(fn (AccountType $type) => ['value' => $type->value, 'label' => $type->label()])
                    ->all(),
                'sorts' => collect(AccountSort::cases())
                    ->map(fn (AccountSort $sort) => ['value' => $sort->value, 'label' => $sort->label()])
                    ->all(),
            ],
        ]);
    }
}
