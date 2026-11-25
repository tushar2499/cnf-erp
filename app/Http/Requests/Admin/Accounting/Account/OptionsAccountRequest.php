<?php

namespace App\Http\Requests\Admin\Accounting\Account;

use App\Models\Accounting\AccAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OptionsAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('admin.accounting.coa.list');
    }

    public function rules(): array
    {
        return [
            'q'       => ['nullable', 'string', 'max:100'],
            'level'   => ['nullable', 'integer', 'between:1,3'],
            'type'    => ['nullable', Rule::in(AccAccount::TYPES)],
            'types'   => ['nullable', 'array'],
            'types.*' => [Rule::in(AccAccount::TYPES)],
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to view the chart of accounts.');
    }
}
