<?php

namespace App\Http\Requests\Accounts;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class StoreAccountRequest extends AccountRequest
{
    protected function uniqueUsername(): Unique
    {
        return Rule::unique('users', 'username');
    }
}
