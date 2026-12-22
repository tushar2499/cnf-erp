<?php

namespace App\Http\Requests\Admin\Accounting\Statement;

use Illuminate\Foundation\Http\FormRequest;

class PickStatementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('admin.accounting.statement.upload');
    }

    public function rules(): array
    {
        return [
            'head_id'   => ['nullable', 'integer'],
            'ledger_id' => ['nullable', 'integer'],
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to change statement lines.');
    }
}
