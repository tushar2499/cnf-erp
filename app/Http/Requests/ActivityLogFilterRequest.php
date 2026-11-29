<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters of the activity log report. Used as it is for "My Activity Log".
 */
class ActivityLogFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from_date'     => ['nullable', 'date_format:Y-m-d'],
            'to_date'       => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('from_date'), 'after_or_equal:from_date')],
            'user_ids'      => ['nullable', 'array'],
            'user_ids.*'    => ['integer'],
            'events'        => ['nullable', 'array'],
            'events.*'      => ['string', 'max:50'],
            'log_names'     => ['nullable', 'array'],
            'log_names.*'   => ['string', 'max:100'],
            'company_ids'   => ['nullable', 'array'],
            'company_ids.*' => ['integer'],
        ];
    }
}
