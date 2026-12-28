<?php

namespace App\Http\Requests\Admin\Accounting\Statement;

use Illuminate\Foundation\Http\FormRequest;

class BulkPickStatementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('admin.accounting.statement.upload');
    }

    public function rules(): array
    {
        return [
            'line_ids'   => ['required', 'array', 'min:1', 'max:5000'],
            'line_ids.*' => ['integer'],
            'head_id'    => ['required', 'integer'],
            'ledger_id'  => ['required', 'integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'line_ids.required'  => 'Tick at least one line.',
            'line_ids.min'       => 'Tick at least one line.',
            'head_id.required'   => 'Choose the chart head.',
            'ledger_id.required' => 'Choose the ledger.',
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to change statement lines.');
    }
}
