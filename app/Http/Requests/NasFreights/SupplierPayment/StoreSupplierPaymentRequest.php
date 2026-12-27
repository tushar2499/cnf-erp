<?php

namespace App\Http\Requests\NasFreights\SupplierPayment;

use App\Models\Accounting\AccFund;
use App\Models\NasFreights\NasFreightsSupplierPayment;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSupplierPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('freight.supplier-payment.create');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'payment_date'                     => ['required', 'date'],
            'payment_for'                      => ['required', Rule::in(NasFreightsSupplierPayment::paymentTypes())],
            'party_id'                         => ['required', 'integer'],
            'hard_copy_no'                     => ['nullable', 'string', 'max:255'],
            'supplier_mr_no'                   => ['nullable', 'string', 'max:100'],
            'supplier_mr_date'                 => ['nullable', 'date'],
            'description'                      => ['nullable', 'string'],
            'advance_mode'                     => ['nullable', Rule::in(['general', 'job'])],
            'booking_allocations'              => ['nullable', 'array'],
            'booking_allocations.*.booking_id' => ['required', 'integer', 'distinct'],
            'booking_allocations.*.amount'     => ['required', 'numeric', 'min:0.01'],
            'allocations'                      => ['required_if:payment_for,'.NasFreightsSupplierPayment::TYPE_BILL, 'nullable', 'array'],
            'allocations.*.bill_id'            => ['required', 'integer', 'distinct'],
            'allocations.*.amount'             => ['nullable', 'numeric', 'min:0'],
            'allocations.*.ait'                => ['nullable', 'numeric', 'min:0'],
            'allocations.*.vat'                => ['nullable', 'numeric', 'min:0'],
            'allocations.*.settle'             => ['nullable', 'boolean'],
            // A bill payment that only records AIT, VAT or a settlement moves no money, so it has no payment row.
            'items'                            => ['required_if:payment_for,'.NasFreightsSupplierPayment::TYPE_ADVANCE, 'nullable', 'array'],
            'items.*.payment_type'             => ['required', Rule::in([...NasFreightsSupplierPayment::rowPayTypes(), NasFreightsSupplierPayment::ADVANCE_ADJUSTMENT])],
            'items.*.fund_id'                  => ['nullable', 'integer', AccFund::existsRule('nas-freights')],
            'items.*.cheque_card_holder'       => ['nullable', 'string', 'max:255'],
            'items.*.cheque_card_no'           => ['nullable', 'string', 'max:100'],
            'items.*.amount'                   => ['required', 'numeric', 'min:0.01'],
            'items.*.cheque_date'              => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'party_id.required'       => 'Select the supplier from the list.',
            'allocations.required_if' => 'Select at least one bill to pay.',
            'items.required_if'       => 'Add at least one payment row.',
        ];
    }

    /**
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $row = 0;

            foreach ((array) $this->input('items', []) as $key => $item) {
                $row++;

                if (in_array($item['payment_type'] ?? '', NasFreightsSupplierPayment::BANK_PAY_TYPES, true) && blank($item['fund_id'] ?? null)) {
                    $validator->errors()->add("items.{$key}.fund_id", "Payment row {$row}: select the bank.");
                }
            }
        }];
    }
}
