<?php

namespace App\Http\Requests\Chevron\JobExpense;

/**
 * Approving needs the same permission as seeing the preview.
 */
class ApproveJobExpenseRequest extends PreviewJobExpenseApprovalRequest
{
    public function rules(): array
    {
        return [
            'items'                   => ['required', 'array', 'min:1'],
            'items.*.id'              => ['required', 'integer', 'distinct'],
            'items.*.approved_amount' => ['required', 'numeric', 'min:0', 'max:9999999999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.*.approved_amount.required' => 'Enter an approved amount of 0 or more on every row.',
            'items.*.approved_amount.numeric'  => 'Enter an approved amount of 0 or more on every row.',
            'items.*.approved_amount.min'      => 'Enter an approved amount of 0 or more on every row.',
            'items.*.approved_amount.max'      => 'An approved amount is too large.',
        ];
    }
}
