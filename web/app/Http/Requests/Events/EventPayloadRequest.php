<?php

namespace App\Http\Requests\Events;

use App\Enums\Events\EventType;
use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Shared validation rules for creating/updating an event:
 * normalizes booleans/selects from multipart forms, validates private letters (pdf/jpg/png, <=5MB),
 * and enforces same-day end_time > start_time when both bounds are provided.
 */
abstract class EventPayloadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];
        foreach (['requires_ticket', 'requires_uniform_check'] as $flag) {
            if ($this->has($flag) && is_string($this->input($flag))) {
                $val = strtolower($this->input($flag));
                if (in_array($val, ['true', 'false'], true)) {
                    $merge[$flag] = $val === 'true';
                }
            }
        }
        if ($this->input('department_id') === '') {
            $merge['department_id'] = null;
        }
        if ($this->input('capacity') === '') {
            $merge['capacity'] = null;
        }
        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'event_type' => ['required', Rule::enum(EventType::class)],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'event_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'end_time' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'requires_ticket' => ['required', 'boolean'],
            'requires_uniform_check' => ['required', 'boolean'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'exemption_type_ids' => ['nullable', 'array'],
            'exemption_type_ids.*' => ['integer', 'exists:exemption_types,id'],
            'letter' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'letter.mimes' => 'The attached letter must be a PDF, JPG, or PNG file.',
            'letter.max' => 'The attached letter must not exceed 5 MB.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $start = Event::normalizeTime($this->input('start_time'));
                $end = Event::normalizeTime($this->input('end_time'));

                if ($start !== null && $end !== null && $end <= $start) {
                    $validator->errors()->add(
                        'end_time',
                        'End time must be later than start time on the same day (overnight events are not supported).',
                    );
                }
            },
        ];
    }
}
