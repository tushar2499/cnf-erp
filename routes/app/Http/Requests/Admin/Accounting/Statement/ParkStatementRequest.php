<?php

namespace App\Http\Requests\Admin\Accounting\Statement;

use App\Models\Accounting\AccFund;
use App\Services\Accounting\BankStatementImporter;
use Illuminate\Foundation\Http\FormRequest;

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
            'fund_id' => [
                'required', 'integer',
                AccFund::existsRule(BankStatementImporter::COMPANY_SLUG)
                    ->where('is_active', true)->whereIn('fund_type', BankStatementImporter::FUND_TYPES),
            ],
            'file'               => ['required', 'file', 'mimes:xlsx', 'max:10240'],
        ];
    }

    public function messages(): array
    {
        return [
            'fund_id.*'            => 'Select a fund.',
            'file.required'        => 'Choose an .xlsx file.',
            'file.mimes'           => 'Choose an .xlsx file.',
            'file.max'             => 'The file is larger than 10 MB.',
        ];
    }

    public function fund(): AccFund
    {
        return AccFund::forSlug(BankStatementImporter::COMPANY_SLUG)->findOrFail($this->integer('fund_id'));
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to upload statements.');
    }
}
