<?php

namespace App\Http\Controllers\Accounts;

use App\Enums\Accounts\AccountType;
use App\Enums\Accounts\Permission;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Faculty;
use App\Models\User;
use App\Services\Accounts\OwnerSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OwnerController extends Controller
{
    public function index(Request $request, OwnerSearch $owners): JsonResponse
    {
        $viewer = $request->user();

        abort_unless(
            $viewer->hasPermission(Permission::CreateAccounts) || $viewer->hasPermission(Permission::EditAccounts),
            403,
        );

        $validated = $request->validate([
            'type' => ['required', Rule::enum(AccountType::class)],
            'search' => ['nullable', 'string', 'max:100'],
            'for' => ['nullable', 'integer'],
        ]);

        $ignoring = isset($validated['for']) ? User::query()->find($validated['for']) : null;

        $found = $owners->available(
            AccountType::from($validated['type']),
            $validated['search'] ?? null,
            $ignoring,
        );

        return response()->json([
            'data' => $found->map(fn (Faculty|Employee $owner) => [
                'id' => $owner->id,
                'name' => $owner->displayName(),
                'employee_no' => $owner->employee_no,
            ])->values()->all(),
        ]);
    }
}
