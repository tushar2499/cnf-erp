<?php

namespace App\Http\Requests\Admin\Accounting\Statement;

use Illuminate\Foundation\Http\FormRequest;

class CreateStatementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('admin.accounting.statement.upload');
    }

    public function rules(): array
    {
        return [];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to upload statements.');
    }
}
