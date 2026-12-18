<?php

namespace App\Http\Requests\Visitors;

use App\Models\Guardian;
use App\Services\Pickup\GuardianNameCheck;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\Validator;

abstract class GuardianRequest extends FormRequest
{
    abstract protected function uniqueExternalRef(): Unique;

    public function authorize(): bool
    {
        return true;   // the routes carry can:visitors.manage
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'last_name' => $this->upper($this->input('last_name')),
            'first_name' => $this->upper($this->input('first_name')),
            'middle_name' => $this->upper($this->input('middle_name')),
            'suffix' => $this->upper($this->input('suffix')),
            'mobile_number' => $this->digits($this->input('mobile_number')),
            'external_ref' => $this->blankToNull($this->input('external_ref')),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'last_name' => ['required', 'string', 'max:100'],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'suffix' => ['nullable', 'string', 'max:10'],
            'mobile_number' => ['nullable', 'string', 'regex:/^09\d{9}$/'],
            'external_ref' => ['nullable', 'string', 'max:255', $this->uniqueExternalRef()],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['mobile_number.regex' => 'Use the 11-digit format, like 09171234567.'];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->hasAny(['last_name', 'first_name'])) {
                    return;
                }

                $conflict = app(GuardianNameCheck::class)->conflict(
                    (string) $this->input('first_name'),
                    (string) $this->input('last_name'),
                    $this->guardianId(),
                );

                if ($conflict) {
                    $validator->errors()->add(
                        'last_name',
                        "A guardian with a very similar name already exists: {$conflict->displayName()}. The gate could not tell them apart.",
                    );
                }
            },
        ];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return $this->safe()->only(['last_name', 'first_name', 'middle_name', 'suffix', 'mobile_number', 'external_ref']);
    }

    protected function guardianId(): ?int
    {
        $guardian = $this->route('guardian');

        return $guardian instanceof Guardian ? $guardian->getKey() : null;
    }

    private function upper(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $clean = trim((string) preg_replace('/\s+/u', ' ', $value));

        return $clean === '' ? null : Str::upper($clean);
    }

    private function digits(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $clean = (string) preg_replace('/[\s\-().]+/', '', $value);

        return $clean === '' ? null : $clean;
    }

    private function blankToNull(mixed $value): mixed
    {
        return is_string($value) && trim($value) === '' ? null : $value;
    }
}
