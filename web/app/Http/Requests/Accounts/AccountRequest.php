<?php

namespace App\Http\Requests\Accounts;

use App\Enums\Accounts\AccountType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

abstract class AccountRequest extends FormRequest
{
    /** The route's can: middleware decides who may call this. */
    public function authorize(): bool
    {
        return true;
    }

    /** The unique rule for the username; editing ignores the account itself. */
    abstract protected function uniqueUsername(): Unique;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'username' => [
                'required', 'string', 'min:3', 'max:50',
                'regex:/^[A-Za-z0-9._-]+$/',
                $this->uniqueUsername(),
            ],
            'account_type' => ['required', Rule::enum(AccountType::class)],
            'owner_id' => ['required', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'username.regex' => 'Use letters, numbers, dots, underscores and hyphens only.',
        ];
    }

    /** @return array{username: string, account_type: AccountType, owner_id: int} */
    public function payload(): array
    {
        $data = $this->validated();

        return [
            'username' => $data['username'],
            'account_type' => AccountType::from($data['account_type']),
            'owner_id' => (int) $data['owner_id'],
        ];
    }
}
