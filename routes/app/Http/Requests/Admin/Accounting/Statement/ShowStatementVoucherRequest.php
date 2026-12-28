<?php

namespace App\Http\Requests\Admin\Accounting\Statement;

use Illuminate\Foundation\Http\FormRequest;

class ShowStatementVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        // The statement page links the voucher only to users who may open vouchers, so the modal asks the same.
        return $user
            && $user->hasPermission('admin.accounting.voucher.view')
            && ($user->hasPermission('admin.accounting.statement.list') || $user->hasPermission('admin.accounting.statement.upload'));
    }

    public function rules(): array
    {
        return [];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to view vouchers.');
    }
}
