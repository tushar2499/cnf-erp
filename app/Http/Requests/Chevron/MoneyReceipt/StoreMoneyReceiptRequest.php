<?php

namespace App\Http\Requests\Chevron\MoneyReceipt;

use App\Models\Accounting\AccFund;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronMoneyReceipt;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreMoneyReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('cnf.money-receipt.create');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'receipt_date'                 => ['required', 'date'],
            'receipt_type'                 => ['required', Rule::in(ChevronMoneyReceipt::receiptTypes())],
            'party_id'                     => ['nullable', 'integer'],
            'party_name'                   => ['required', 'string', 'max:255'],
            'pay_type'                     => ['required_with:items', 'nullable', 'string'],
            'description'                  => ['nullable', 'string'],
            'advance_mode'                 => ['nullable', Rule::in(['general', 'job'])],
            'job_allocations'              => ['nullable', 'array'],
            'job_allocations.*.job_id'     => ['required', 'integer', 'distinct'],
            'job_allocations.*.amount'     => ['required', 'numeric', 'min:0.01'],
            'allocations'                  => ['required_if:receipt_type,'.ChevronMoneyReceipt::TYPE_BILL, 'nullable', 'array'],
            'allocations.*.bill_id'        => ['required', 'integer', 'distinct'],
            'allocations.*.amount'         => ['nullable', 'numeric', 'min:0'],
            'allocations.*.ait'            => ['nullable', 'numeric', 'min:0'],
            'allocations.*.vat'            => ['nullable', 'numeric', 'min:0'],
            'allocations.*.settle'         => ['nullable', 'boolean'],
            // A bill receipt that only records AIT, VAT or a settlement moves no money, so it has no payment row.
            'items'                        => ['required_if:receipt_type,'.ChevronMoneyReceipt::TYPE_ADVANCE, 'nullable', 'array'],
            'items.*.payment_type'         => ['required', 'string'],
            'items.*.fund_id'              => ['nullable', 'integer', AccFund::existsRule('chevron-lines')],
            'items.*.account_no'           => ['nullable', 'string', 'max:100'],
            'items.*.cheque_card_holder'   => ['nullable', 'string', 'max:255'],
            'items.*.cheque_card_no'       => ['nullable', 'string', 'max:100'],
            'items.*.amount'               => ['required', 'numeric', 'min:0.01'],
            'items.*.cheque_date'          => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'allocations.required_if' => 'Select at least one bill to collect against.',
            'items.required_if'       => 'Add at least one payment row.',
            'items.*.fund_id.exists'  => 'The selected account is not available.',
        ];
    }

    /**
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->validateAdvance($validator)];
    }

    /**
     * An advance is posted to the customer's own advance ledger and the ledger of the account that received it,
     * so it needs a listed customer and a fitting, active account on every payment row. Bill receipts are not checked.
     */
    private function validateAdvance(Validator $validator): void
    {
        if ($this->input('receipt_type') !== ChevronMoneyReceipt::TYPE_ADVANCE) {
            return;
        }

        if (! ChevronCustomer::whereKey($this->integer('party_id'))->exists()) {
            $validator->errors()->add('party_name', 'Select the party from the list. An advance needs a customer.');
        }

        $items = collect(is_array($this->input('items')) ? $this->input('items') : [])->filter(fn ($item) => is_array($item));
        $accounts = AccFund::forSlug('chevron-lines')->where('is_active', true)
            ->whereIn('id', $items->pluck('fund_id')->filter())
            ->get()
            ->keyBy('id');

        $row = 0;
        foreach ($items as $key => $item) {
            $row++;
            $paymentType = (string) ($item['payment_type'] ?? '');

            // Adjustment rows move no money; an advance receipt rejects them when it is saved.
            if ($paymentType === ChevronMoneyReceipt::ADVANCE_ADJUSTMENT) {
                continue;
            }

            $problem = ChevronMoneyReceipt::accountProblem($paymentType, $accounts->get((int) ($item['fund_id'] ?? 0)));
            if ($problem !== null) {
                $validator->errors()->add("items.{$key}.fund_id", "Payment row {$row}: {$problem}");
            }
        }
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create money receipts.');
    }
}
