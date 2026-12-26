<?php

namespace App\Http\Requests\Admin\Accounting\Statement;

use App\Models\Accounting\AccStatement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexStatementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('admin.accounting.statement.list');
    }

    /**
     * The filters of the statements list. DataTables sends its own parameters as well.
     */
    public function rules(): array
    {
        return [
            'fund_id'            => ['nullable', 'integer'],
            'stage'              => ['nullable', Rule::in(array_keys(AccStatement::STAGE_LABELS))],
            'from'               => ['nullable', 'date'],
            'to'                 => ['nullable', 'date'],
            'q'                  => ['nullable', 'string', 'max:100'],
            'show_discarded'     => ['nullable', 'boolean'],
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to view statement uploads.');
    }
}
