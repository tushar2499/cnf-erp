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
            'rows.*.receiptable'     => ['nullable', Rule::in(['Yes', 'No'])],
            'rows.*.note'            => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'rows.*.expense_amount' => 'amount',
            'rows.*.receiptable'    => 'receiptable',
            'rows.*.note'           => 'note',
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create job expenses.');
    }
}
