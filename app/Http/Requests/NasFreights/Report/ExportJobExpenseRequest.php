<?php

namespace App\Http\Requests\NasFreights\Report;

use Illuminate\Foundation\Http\FormRequest;

class ExportJobExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('freight.report.export-job-expense');
    }

    public function rules(): array
    {
        return [];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to view the export job expense report.');
    }
}
