<?php

namespace App\Http\Requests\Chevron\JobExpense;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreJobExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('cnf.job-expense.create');
    }

    public function rules(): array
    {
        return [
            'job_id'                 => ['required'],
            'employee_id'            => ['required'],
            'date'                   => ['required', 'date'],
            'rows'                   => ['required', 'array', 'min:1'],
            'rows.*.expense_head_id' => ['required', Rule::exists('chevron_expense_heads', 'id')->where('is_job', true)],
            'rows.*.expense_date'    => ['required', 'date'],
            'rows.*.expense_amount'  => ['nullable', 'numeric', 'min:0'],
            'rows.*.approved_amount' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create job expenses.');
    }
}
