<?php

namespace App\Http\Requests\Accounts;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class UpdateAccountRequest extends AccountRequest
{
    protected function uniqueUsername(): Unique
    {
        return Rule::unique('users', 'username')->ignore($this->route('user'));
    }
}
