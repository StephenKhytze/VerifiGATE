<?php

namespace App\Http\Requests\Visitors;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class StoreGuardianRequest extends GuardianRequest
{
    protected function uniqueExternalRef(): Unique
    {
        return Rule::unique('guardians', 'external_ref');
    }
}
