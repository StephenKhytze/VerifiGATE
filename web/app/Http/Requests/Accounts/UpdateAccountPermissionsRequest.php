<?php

namespace App\Http\Requests\Accounts;

use App\Enums\Accounts\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAccountPermissionsRequest extends FormRequest
{
    /** The route's can: middleware decides who may call this. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::enum(Permission::class), 'distinct'],
        ];
    }
}
