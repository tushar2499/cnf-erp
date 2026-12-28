<?php

namespace App\Http\Requests\Admin\Accounting\Statement;

use Illuminate\Foundation\Http\FormRequest;

class DiscardStatementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('admin.accounting.statement.upload');
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return ['reason.required' => 'Give a reason.'];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to discard statements.');
    }
}
