<?php

namespace App\Http\Controllers\Auth;

use App\Concerns\PasswordValidationRules;
use App\Http\Controllers\Controller;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

class ForcedPasswordChangeController extends Controller
{
    use PasswordValidationRules;

    public function edit(): Response
    {
        return Inertia::render('auth/change-password');
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $request->validate([
            'password' => [
                ...$this->passwordRules(),
                function (string $attribute, mixed $value, Closure $fail) use ($user) {
                    if (Hash::check((string) $value, $user->password)) {
                        $fail('Choose a password different from your temporary one.');
                    }
                },
            ],
        ]);

        $user->forceFill([
            'password' => $request->input('password'),
            'must_change_password' => false,
        ])->save();

        return redirect()->intended(config('fortify.home'));
    }
}
