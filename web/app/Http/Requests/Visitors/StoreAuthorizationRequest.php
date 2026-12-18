<?php

namespace App\Http\Requests\Visitors;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAuthorizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // the routes carry can:visitors.manage
    }

    protected function prepareForValidation(): void
    {
        $relationship = $this->input('relationship');

        $this->merge([
            'relationship' => is_string($relationship) && trim($relationship) === '' ? null : $relationship,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'guardian_id' => ['required', 'integer', Rule::exists('guardians', 'id')],
            'relationship' => ['nullable', 'string', 'max:50'],
        ];
    }
}
