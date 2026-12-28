<?php

namespace App\Http\Requests\Chevron\ExpenseHead;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateExpenseHeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('cnf.expense-head.edit');
    }

    public function rules(): array
    {
        return [
            'name'                => ['required', 'string', 'max:255'],
            'expense_category_id' => ['required', 'exists:chevron_expense_categories,id'],
            'is_bill'             => ['sometimes', 'boolean'],
            'is_job'              => ['sometimes', 'boolean'],
            'type'                => ['required', 'in:External,Internal'],
            'amount'              => ['nullable', 'numeric', 'min:0'],
            'employee_ids'        => ['array'],
            'employee_ids.*'      => ['exists:employees,id'],
            'is_customs_duty'     => ['sometimes', 'boolean', Rule::when(
                $this->boolean('is_customs_duty'),
                Rule::unique('chevron_expense_heads', 'is_customs_duty')->ignore($this->route('expenseHead')),
            )],
            'is_less_e_payment'   => ['sometimes', 'boolean', Rule::when(
                $this->boolean('is_less_e_payment'),
                Rule::unique('chevron_expense_heads', 'is_less_e_payment')->ignore($this->route('expenseHead')),
            )],
        ];
    }

    /**
     * A mark that is not sent stays as saved, so both are checked as they would end up.
     *
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $head = $this->route('expenseHead');

            if ($this->boolean('is_customs_duty', (bool) $head?->is_customs_duty)
                && $this->boolean('is_less_e_payment', (bool) $head?->is_less_e_payment)) {
                $validator->errors()->add('is_less_e_payment', 'A head cannot be both Customs Duty and Less E-Payment.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'is_customs_duty.unique'   => 'Another head is already marked as customs duty.',
            'is_less_e_payment.unique' => 'Another head is already marked as less e-payment.',
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to edit expense heads.');
    }
}
