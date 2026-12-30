<?php

namespace App\Http\Requests\Chevron\MoneyRefund;

use App\Models\Accounting\AccFund;
use App\Models\Chevron\ChevronMoneyReceipt;
use App\Models\Chevron\ChevronMoneyRefund;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The amount is not compared with the customer's advance (context/plans/137).
 */
class StoreMoneyRefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('cnf.money-refund.create');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'refund_date' => ['required', 'date'],
            'customer_id' => ['required', 'integer', Rule::exists('chevron_customers', 'id')],
            'pay_type'    => ['required', Rule::in(ChevronMoneyRefund::payTypes())],
            'note'        => ['nullable', 'string', 'max:500'],

            // The refund amount is the total of these lines.
            'items'                      => ['required', 'array'],
            'items.*.payment_type'       => ['required', Rule::in(ChevronMoneyReceipt::rowPayTypes())],
            'items.*.fund_id'            => ['required', 'integer', AccFund::existsRule('chevron-lines')->where('is_active', true)],
            'items.*.cheque_card_holder' => ['nullable', 'string', 'max:255'],
            'items.*.cheque_card_no'     => ['nullable', 'string', 'max:100'],
            'items.*.amount'             => ['required', 'numeric', 'min:0.01'],
            'items.*.cheque_date'        => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer_id.required'          => 'Select a party.',
            'customer_id.exists'            => 'The selected party is not available.',
            'pay_type.required'             => 'Select the payment method.',
            'items.required'                => 'Add at least one payment row.',
            'items.*.payment_type.required' => 'Payment row :position: select a type.',
            'items.*.fund_id.required'      => 'Payment row :position: select the account the money is paid from.',
            'items.*.fund_id.exists'        => 'The selected account is not available.',
            'items.*.amount.required'       => 'Payment row :position: enter an amount greater than 0.',
            'items.*.amount.min'            => 'Payment row :position: enter an amount greater than 0.',
        ];
    }

    /**
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->validateAccounts($validator)];
    }

    /**
     * A refund is posted to the ledger of the account it left, so the account has to fit the payment type.
     */
    private function validateAccounts(Validator $validator): void
    {
        $items = collect(is_array($this->input('items')) ? $this->input('items') : [])->filter(fn ($item) => is_array($item));
        $accounts = AccFund::forSlug('chevron-lines')
            ->whereIn('id', $items->pluck('fund_id')->filter(fn ($id) => is_numeric($id)))
            ->get()
            ->keyBy('id');

        $row = 0;
        foreach ($items as $key => $item) {
            $row++;
            $account = $accounts->get((int) ($item['fund_id'] ?? 0));
            $paymentType = is_string($item['payment_type'] ?? null) ? $item['payment_type'] : '';
            $allowed = ChevronMoneyReceipt::PAYMENT_ACCOUNT_TYPES[$paymentType] ?? null;

            if ($account && $allowed !== null && ! in_array($account->fund_type, $allowed, true)) {
                $validator->errors()->add("items.{$key}.fund_id", "Payment row {$row}: a {$paymentType} payment cannot be paid from {$account->fund_type} account {$account->account_no}.");
            }
        }
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create money refunds.');
    }
}
