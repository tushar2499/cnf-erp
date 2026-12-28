<?php

namespace App\Http\Requests\Admin\Accounting\Statement;

use Illuminate\Foundation\Http\FormRequest;

class ShowStatementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        // Whoever may post a statement must also be able to see what they posted.
        return $user && ($user->hasPermission('admin.accounting.statement.list') || $user->hasPermission('admin.accounting.statement.upload'));
    }

    public function rules(): array
    {
        return [];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to view statement uploads.');
    }
}
