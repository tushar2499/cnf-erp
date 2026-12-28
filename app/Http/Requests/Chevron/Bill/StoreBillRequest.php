<?php

namespace App\Http\Requests\Chevron\Bill;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronExpenseHead;
use App\Services\Chevron\BillReceiptable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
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
        $entry = ['nullable', 'string', 'max:255'];

        return [
            'bill_type'                  => ['bail', 'required', Rule::in(ChevronBill::billTypes()), ...$this->oneBillPerJobType()],
            'bill_date'                  => ['required', 'date'],
            'job_id'                     => ['required', Rule::exists('chevron_jobs', 'id')],
            'opc_iv_bc_ic'               => $entry,
            'hs_code'                    => $entry,
            'advance_amount'             => $amount,
            'assessable_value'           => $amount,
            'invoice_value_bdt'          => $amount,
            'billing_case'               => ['nullable', 'string', 'max:100'],
            'commission_on'              => ['nullable', Rule::in(ChevronBill::commissionOnOptions())],
            'commission_rate'            => $amount,
            'commission_amount'          => $amount,
            'vat_rate'                   => ['nullable', 'numeric', 'min:0', 'max:100'],
            'less_customs_duty_tax'      => $amount,
            'income_tax_cnf_com'         => $amount,
            'rows'                       => ['nullable', 'array'],
            // With rows the save works it out from them, and the Less E-Payment row can put it below zero.
            'sub_total'                  => (array) $this->input('rows', []) === [] ? $amount : ['nullable', 'numeric'],
            'rows.*.expense_category_id' => ['nullable', Rule::exists('chevron_expense_categories', 'id')],
            'rows.*.expense_head_id'     => ['nullable', Rule::exists('chevron_expense_heads', 'id')],
            // A minus amount is checked in after(): only the Less E-Payment row may have one.
            'rows.*.amount'              => ['nullable', 'numeric'],
            'rows.*.note'                => ['nullable', 'string', 'max:255'],
            'rows.*.apply_vat'           => ['nullable', 'boolean'],
            'rows.*.receiptable'         => ['nullable', Rule::in([BillReceiptable::YES, BillReceiptable::NO])],
        ];
    }

    public function messages(): array
    {
        return [
            'bill_type.unique' => 'This job already has a :input bill. Choose another bill type or edit that bill.',
        ];
    }

    public function attributes(): array
    {
        return [
            'job_id'                     => 'job',
            'opc_iv_bc_ic'               => 'OPC/IV/BC/IC',
            'hs_code'                    => 'HS Code',
            'less_customs_duty_tax'      => 'less duty & tax',
            'income_tax_cnf_com'         => 'income tax C&F',
            'rows.*.expense_category_id' => 'row expense category',
            'rows.*.expense_head_id'     => 'row expense head',
            'rows.*.amount'              => 'row amount',
            'rows.*.note'                => 'row note',
            'rows.*.apply_vat'           => 'row VAT',
            'rows.*.receiptable'         => 'row receiptable',
            'vat_rate'                   => 'VAT %',
        ];
    }

    /**
     * A bill may have no item at all: it is then saved by its sub total. Rows that are all blank count as none.
     */
    protected function prepareForValidation(): void
    {
        $rows = $this->input('rows') ?? [];

        if (is_array($rows) && ! collect($rows)->contains(fn ($row) => is_array($row) && $this->isBillItem($row))) {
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
                if ($validator->errors()->has('vat_rate') || filled($this->input('vat_rate'))) {
                    return;
                }

                // The VAT is only worked out from the percentage, so a tick without one would add nothing.
                $ticked = collect((array) $this->input('rows', []))
                    ->contains(fn ($row) => is_array($row) && filter_var($row['apply_vat'] ?? false, FILTER_VALIDATE_BOOLEAN));

                if ($ticked) {
                    $validator->errors()->add('vat_rate', 'Enter the VAT %, or untick VAT.');
                }
            },
            function (Validator $validator): void {
                $ePaymentHeadId = null;

                foreach ((array) $this->input('rows', []) as $index => $row) {
                    if (! is_array($row) || ! is_numeric($row['amount'] ?? null) || $row['amount'] >= 0) {
                        continue;
                    }

                    $ePaymentHeadId ??= ChevronExpenseHead::lessEPayment()?->id ?? 0;

                    if ((int) ($row['expense_head_id'] ?? 0) !== $ePaymentHeadId || $ePaymentHeadId === 0) {
                        $validator->errors()->add("rows.$index.amount", 'Only a Less E-Payment row can have a minus amount.');
                    }
                }
            },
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

                    if (! is_array($row)) {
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
     * A job has one bill of each bill type (context/plans/063).
     *
     * @return list<Unique>
     */
    protected function oneBillPerJobType(): array
    {
        return [Rule::unique(ChevronBill::class, 'bill_type')->where('job_id', (int) $this->input('job_id'))];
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
