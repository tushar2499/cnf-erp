<?php

namespace App\Http\Requests\Chevron\JobExpense;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Job expense permission is enough: no expense head permission is asked for (context/plans/082).
 */
class QuickStoreExpenseHeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && ($user->hasPermission('cnf.job-expense.create') || $user->hasPermission('cnf.job-expense.edit'));
    }

    public function rules(): array
    {
        return [
            'name'                => ['required', 'string', 'max:255'],
            'amount'              => ['nullable', 'numeric', 'min:0'],
            'expense_category_id' => ['required', Rule::exists('chevron_expense_categories', 'id')->where('is_active', true)->where('is_job', true)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'expense head name', 'amount' => 'default amount', 'expense_category_id' => 'category'];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to add an expense head from a job expense.');
    }
}
