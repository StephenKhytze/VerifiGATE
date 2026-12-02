<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Http\Requests\Accounts\UpdateAccountPermissionsRequest;
use App\Models\User;
use App\Services\Accounts\PermissionEditor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AccountPermissionController extends Controller
{
    public function show(Request $request, User $user, PermissionEditor $editor): JsonResponse
    {
        return response()->json($editor->state($request->user(), $user));
    }

    public function update(UpdateAccountPermissionsRequest $request, User $user, PermissionEditor $editor): RedirectResponse
    {
        $editor->update($request->user(), $user, $request->validated('permissions'));

        return back();
    }
}
