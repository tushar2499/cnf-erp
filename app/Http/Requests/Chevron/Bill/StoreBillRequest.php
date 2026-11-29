<?php

namespace App\Http\Requests\Chevron\Bill;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBillRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('cnf.bill.create');
    }

    public function rules(): array
    {
        $amount = ['nullable', 'numeric', 'min:0'];

        return [
            'bill_date'                  => ['required', 'date'],
            'job_id'                     => ['nullable', Rule::exists('chevron_jobs', 'id')],
            'job_no'                     => ['required', 'string'],
            'advance_amount'             => $amount,
            'assessable_value'           => $amount,
            'invoice_value_bdt'          => $amount,
            'commission_rate'            => $amount,
            'commission_amount'          => $amount,
            'less_customs_duty_tax'      => $amount,
            'income_tax_cnf_com'         => $amount,
            'rows'                       => ['required', 'array', 'min:1'],
            'rows.*.expense_category_id' => ['required', Rule::exists('chevron_expense_categories', 'id')],
            'rows.*.expense_head_id'     => ['nullable', Rule::exists('chevron_expense_heads', 'id')->where('is_bill', true)],
            'rows.*.amount'              => $amount,
            'rows.*.note'                => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'job_id'                     => 'job',
            'less_customs_duty_tax'      => 'less duty & tax',
            'income_tax_cnf_com'         => 'income tax C&F',
            'rows.*.expense_category_id' => 'row expense category',
            'rows.*.expense_head_id'     => 'row expense head',
            'rows.*.amount'              => 'row amount',
            'rows.*.note'                => 'row note',
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create bills.');
    }
}
