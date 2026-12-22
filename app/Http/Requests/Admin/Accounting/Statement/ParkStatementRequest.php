<?php

namespace App\Http\Requests\Admin\Accounting\Statement;

use App\Models\Chevron\ChevronAccount;
use App\Services\Accounting\BankStatementImporter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ParkStatementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('admin.accounting.statement.upload');
    }

    public function rules(): array
    {
        return [
            'chevron_account_id' => [
                'required', 'integer',
                Rule::exists('chevron_accounts', 'id')->where('is_active', true)->whereIn('account_type', BankStatementImporter::FUND_TYPES),
            ],
            'file'               => ['required', 'file', 'mimes:xlsx', 'max:10240'],
        ];
    }

    public function messages(): array
    {
        return [
            'chevron_account_id.*' => 'Select a fund.',
            'file.required'        => 'Choose an .xlsx file.',
            'file.mimes'           => 'Choose an .xlsx file.',
            'file.max'             => 'The file is larger than 10 MB.',
        ];
    }

    public function fund(): ChevronAccount
    {
        return ChevronAccount::findOrFail($this->integer('chevron_account_id'));
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to upload statements.');
    }
}
