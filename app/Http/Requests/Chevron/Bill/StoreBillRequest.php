<?php

namespace App\Http\Requests\Chevron\Bill;

use App\Models\Chevron\ChevronBill;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
            'bill_type'                  => ['required'],
            'bill_date'                  => ['required', 'date'],
            'job_id'                     => ['required', Rule::exists('chevron_jobs', 'id')],
            'advance_amount'             => $amount,
            'assessable_value'           => $amount,
            'invoice_value_bdt'          => $amount,
            'billing_case'               => ['nullable', 'string', 'max:100'],
            'commission_on'              => ['nullable', Rule::in(ChevronBill::commissionOnOptions())],
            'commission_rate'            => $amount,
            'commission_amount'          => $amount,
            'less_customs_duty_tax'      => $amount,
            'income_tax_cnf_com'         => $amount,
            'rows'                       => ['nullable', 'array'],
            'sub_total'                  => $amount,
            'rows.*.expense_category_id' => ['nullable', Rule::exists('chevron_expense_categories', 'id')],
            'rows.*.expense_head_id'     => ['nullable', Rule::exists('chevron_expense_heads', 'id')],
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

    /**
     * A bill may have no item at all: it is then saved by its sub total. Rows that are all blank count as none.
     */
    protected function prepareForValidation(): void
    {
        $rows = $this->input('rows') ?? [];

        if (is_array($rows) && !collect($rows)->contains(fn($row) => is_array($row) && $this->isBillItem($row))) {
            $this->merge(['rows' => []]);
        }

    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {

                if ($validator->errors()->hasAny(['rows', 'sub_total']) || (array) $this->input('rows', []) !== [] || $this->mayHaveNoAmount()) {
                    return;
                }

                if (round((float) $this->input('sub_total'), 2) <= 0) {
                    $validator->errors()->add('sub_total', 'Add a bill item or enter the sub total.');
                }

            },
            function (Validator $validator): void {
                $seen = [];

                foreach ((array) $this->input('rows', []) as $index => $row) {

                    if (!is_array($row)) {
                        continue;
                    }

                    $headId = $row['expense_head_id'] ?? null;

                    if ($headId === null || $headId === '') {
                        continue;
                    }

                    $key = (string) $headId;

                    if (isset($seen[$key])) {
                        $validator->errors()->add(
                            "rows.$index.expense_head_id",
                            'This expense head is already added to the bill.'
                        );

                        continue;
                    }

                    $seen[$key] = true;
                }

            },
        ];
    }

    /**
     * A new bill always needs a bill item or a sub total above 0.
     */
    protected function mayHaveNoAmount(): bool
    {
        return false;
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create bills.');
    }

    /**
     * A row is a bill item once it has a category, a head, an amount or a note. The bill form uses the same rule.
     *
     * @param  array<string, mixed>  $row
     */
    private function isBillItem(array $row): bool
    {
        return filled($row['expense_category_id'] ?? null)
        || filled($row['expense_head_id'] ?? null)
        || filled($row['note'] ?? null)
        || (float) ($row['amount'] ?? 0) !== 0.0;
    }

}
