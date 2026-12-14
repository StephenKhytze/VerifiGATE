<?php

namespace App\Http\Controllers\Accounts;

use App\Enums\Accounts\AccountSort;
use App\Enums\Accounts\AccountType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Accounts\StoreAccountRequest;
use App\Http\Requests\Accounts\UpdateAccountRequest;
use App\Models\User;
use App\Services\Accounts\AccountFilters;
use App\Services\Accounts\AccountList;
use App\Services\Accounts\AccountManager;
use App\Services\Accounts\ViewerPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function index(Request $request, AccountList $accounts, ViewerPresenter $viewer): Response
    {
        return $this->page($request, $accounts, $viewer);
    }

    public function store(
        StoreAccountRequest $request,
        AccountManager $manager,
        AccountList $accounts,
        ViewerPresenter $viewer,
    ): Response {
        $created = $manager->create($request->user(), $request->payload());

        return $this->page($request, $accounts, $viewer, [
            'username' => $created['user']->username,
            'password' => $created['temporary_password'],
        ]);
    }

    public function update(UpdateAccountRequest $request, User $user, AccountManager $manager): RedirectResponse
    {
        $manager->update($request->user(), $user, $request->payload());

        return back();
    }

    public function resetPassword(
        Request $request,
        User $user,
        AccountManager $manager,
        AccountList $accounts,
        ViewerPresenter $viewer,
    ): Response {
        $password = $manager->resetPassword($request->user(), $user);

        return $this->page($request, $accounts, $viewer, [
            'username' => $user->username,
            'password' => $password,
        ]);
    }

    public function deactivate(Request $request, User $user, AccountManager $manager): RedirectResponse
    {
        $manager->deactivate($request->user(), $user);

        return back();
    }

    public function reactivate(Request $request, User $user, AccountManager $manager): RedirectResponse
    {
        $manager->reactivate($request->user(), $user);

        return back();
    }

    /**
     * The accounts page. $credentials is a one-time password to show once; it lives only in
     * this response and is never kept in the session.
     *
     * @param  array{username: string|null, password: string}|null  $credentials
     */
    private function page(Request $request, AccountList $accounts, ViewerPresenter $viewer, ?array $credentials = null): Response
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
            'credentials' => $credentials,
        ]);
    }
}
