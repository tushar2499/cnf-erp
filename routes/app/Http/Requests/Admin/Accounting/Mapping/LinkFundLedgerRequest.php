<?php

namespace App\Http\Requests\Admin\Accounting\Mapping;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LinkFundLedgerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('admin.accounting.mapping.edit');
    }

    /**
     * An empty account means "create a new ledger"; an account means "use this existing ledger".
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'account_id' => ['nullable', 'integer', Rule::exists('acc_accounts', 'id')->where('is_group', 0)],
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to edit transaction mappings.');
    }
}
