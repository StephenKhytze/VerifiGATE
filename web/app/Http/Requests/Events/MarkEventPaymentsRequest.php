<?php

namespace App\Http\Requests\Events;

use Illuminate\Foundation\Http\FormRequest;

class MarkEventPaymentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'student_ids' => ['required', 'array', 'min:1', 'max:500'],
            'student_ids.*' => ['required', 'integer', 'exists:students,id'],
            'is_paid' => ['required', 'boolean'],
        ];
    }
}
