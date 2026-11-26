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
            'job_no'                     => ['required', 'string'],
            'advance_amount'             => $amount,
            'assessable_value'           => $amount,
            'invoice_value_bdt'          => $amount,
            'commission_rate'            => $amount,
            'commission_amount'          => $amount,
            'less_customs_duty_tax'      => $amount,
            'income_tax_cnf_com'         => $amount,
            'rows'                       => ['required', 'array', 'min:1'],
            'rows.*.expense_category_id' => ['required'],
            'rows.*.expense_head_id'     => ['nullable', Rule::exists('chevron_expense_heads', 'id')->where('is_bill', true)],
            'rows.*.amount'              => $amount,
            'rows.*.rate'                => $amount,
            'rows.*.qty'                 => $amount,
        ];
    }

    public function attributes(): array
    {
        return [
            'less_customs_duty_tax' => 'less duty & tax',
            'income_tax_cnf_com'    => 'income tax C&F',
            'rows.*.amount'         => 'row amount',
            'rows.*.rate'           => 'row rate',
            'rows.*.qty'            => 'row quantity',
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create bills.');
    }
}
