<?php

namespace App\Http\Requests\Chevron\Branch;

use Illuminate\Foundation\Http\FormRequest;

class StoreBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('cnf.branch.create');
    }

    public function rules(): array
    {
        return [
            'name'                  => ['required', 'string', 'max:255'],
            'code'                  => ['required', 'string', 'max:5'],
            'address'               => ['nullable', 'string', 'max:255'],
            'phone'                 => ['nullable', 'string', 'max:50'],
            'is_active'             => ['sometimes', 'boolean'],
            'is_main'               => ['sometimes', 'boolean'],
            'transport_job_prefix'  => ['nullable', 'digits:2'],
            'transport_bill_prefix' => ['nullable', 'digits:2'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'transport_job_prefix.digits'  => 'Enter 2 digits, or leave blank.',
            'transport_bill_prefix.digits' => 'Enter 2 digits, or leave blank.',
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create branches.');
    }
}
