<?php

namespace App\Http\Requests\Chevron\MoneyRefund;

use App\Models\Accounting\AccFund;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'fund_id'     => ['required', 'integer', AccFund::existsRule('chevron-lines')->where('is_active', true)],
            'amount'      => ['required', 'numeric', 'min:0.01'],
            'note'        => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer_id.required' => 'Select the customer.',
            'customer_id.exists'   => 'The selected customer is not available.',
            'fund_id.required'     => 'Select the account the money is paid from.',
            'fund_id.exists'       => 'The selected account is not available.',
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create money refunds.');
    }
}
