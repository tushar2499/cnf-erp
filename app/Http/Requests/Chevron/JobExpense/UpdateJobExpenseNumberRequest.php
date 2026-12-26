<?php

namespace App\Http\Requests\Chevron\JobExpense;

use Illuminate\Foundation\Http\FormRequest;

class UpdateJobExpenseNumberRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('cnf.job-expense.edit');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['number' => ['required', 'string', 'regex:/^EXP(?!000000)\d{6}$/']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['number.regex' => 'Use the form EXP000123.'];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['number' => mb_strtoupper(trim((string) $this->input('number')))]);
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to edit job expenses.');
    }
}
