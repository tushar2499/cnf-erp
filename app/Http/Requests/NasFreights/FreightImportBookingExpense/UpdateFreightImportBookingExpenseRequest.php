<?php

namespace App\Http\Requests\NasFreights\FreightImportBookingExpense;

class UpdateFreightImportBookingExpenseRequest extends EditFreightImportBookingExpenseRequest
{
    public function rules(): array
    {
        return [
            'date'                   => ['required', 'date'],
            'employee_id'            => ['nullable', 'integer', 'exists:nas_freights_employees,id'],
            'remarks'                => ['nullable', 'string'],
            'rows'                   => ['required', 'array', 'min:1'],
            'rows.*.expense_head_id' => ['required', 'integer', 'distinct', 'exists:nas_freights_expense_heads,id'],
            'rows.*.receiptable'     => ['nullable', 'in:Yes,No'],
            'rows.*.expense_amount'  => ['required', 'numeric', 'min:0'],
            'rows.*.approved_amount' => ['nullable', 'numeric', 'min:0'],
            'rows.*.expense_date'    => ['nullable', 'date'],
            'rows.*.note'            => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'rows.*.expense_head_id.required' => 'Select an expense head in every line.',
            'rows.*.expense_head_id.distinct' => 'Each expense head can appear only once.',
        ];
    }
}
