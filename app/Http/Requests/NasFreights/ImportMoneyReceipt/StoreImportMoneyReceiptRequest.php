<?php

namespace App\Http\Requests\NasFreights\ImportMoneyReceipt;

use App\Models\Accounting\AccFund;
use App\Models\NasFreights\NasFreightsFreightBooking;
use App\Models\NasFreights\NasFreightsImportMoneyReceipt;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreImportMoneyReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('freight.import-money-receipt.create');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'receipt_date'                     => ['required', 'date'],
            'receipt_type'                     => ['required', Rule::in(NasFreightsImportMoneyReceipt::receiptTypes())],
            'party_type'                       => ['sometimes', Rule::in(['Customer'])],
            'party_id'                         => ['required', 'integer'],
            'currency'                         => ['required', Rule::in(NasFreightsFreightBooking::currencies())],
            'exchange_rate'                    => ['required', 'numeric', 'gt:0'],
            'description'                      => ['nullable', 'string'],
            'advance_mode'                     => ['nullable', Rule::in(['general', 'job'])],
            'booking_allocations'              => ['nullable', 'array'],
            'booking_allocations.*.booking_id' => ['required', 'integer', 'distinct'],
            'booking_allocations.*.amount'     => ['required', 'numeric', 'min:0.01'],
            'allocations'                      => ['required_if:receipt_type,'.NasFreightsImportMoneyReceipt::TYPE_BILL, 'nullable', 'array'],
            'allocations.*.bill_id'            => ['required', 'integer', 'distinct'],
            'allocations.*.amount'             => ['nullable', 'numeric', 'min:0'],
            'allocations.*.ait'                => ['nullable', 'numeric', 'min:0'],
            'allocations.*.vat'                => ['nullable', 'numeric', 'min:0'],
            'allocations.*.settle'             => ['nullable', 'boolean'],
            // A bill receipt that only records AIT, VAT or a settlement moves no money, so it has no payment row.
            'items'                            => ['required_if:receipt_type,'.NasFreightsImportMoneyReceipt::TYPE_ADVANCE, 'nullable', 'array'],
            'items.*.payment_type'             => ['required', Rule::in([...NasFreightsImportMoneyReceipt::rowPayTypes(), NasFreightsImportMoneyReceipt::ADVANCE_ADJUSTMENT])],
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
            'party_type.in'           => 'Select a customer.',
            'party_id.required'       => 'Select the customer from the list.',
            'allocations.required_if' => 'Select at least one bill to collect against.',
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

                if (in_array($item['payment_type'] ?? '', NasFreightsImportMoneyReceipt::BANK_PAY_TYPES, true) && blank($item['fund_id'] ?? null)) {
                    $validator->errors()->add("items.{$key}.fund_id", "Payment row {$row}: select the bank.");
                }
            }
        }];
    }
}
