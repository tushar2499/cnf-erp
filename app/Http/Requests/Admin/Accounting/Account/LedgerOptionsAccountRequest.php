<?php

namespace App\Http\Requests\Admin\Accounting\Account;

use App\Models\Accounting\AccAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LedgerOptionsAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('admin.accounting.coa.list');
    }

    public function rules(): array
    {
        return [
            'q'                => ['nullable', 'string', 'max:100'],
            'cash_bank'        => ['nullable', 'boolean'],
            'company'          => ['nullable', 'string', 'max:60'],
            'with_party_heads' => ['nullable', 'boolean'],
            'match'            => ['nullable', 'string', 'max:60'],
            'type'             => ['nullable', 'string', Rule::in(AccAccount::TYPES)],
            'report'           => ['nullable', 'boolean'],
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to view the chart of accounts.');
    }
}
