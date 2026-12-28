<?php

namespace App\Http\Requests\Admin\Accounting\Account;

use App\Models\Accounting\AccAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('admin.accounting.coa.list');
    }

    /** Multi-value filters of the list; each one is an array of values. */
    private const FILTER_KEYS = ['type', 'level', 'nature', 'status', 'flag', 'parent_id'];

    /**
     * A single value (an old bookmark such as `?type=asset`) is treated as a one-item list.
     */
    protected function prepareForValidation(): void
    {
        $lists = [];
        foreach (self::FILTER_KEYS as $key) {
            $value = $this->input($key);
            if (is_scalar($value) && $value !== '') {
                $lists[$key] = [$value];
            }
        }

        $this->merge($lists);
    }

    public function rules(): array
    {
        return [
            'type'          => ['nullable', 'array'],
            'type.*'        => [Rule::in(AccAccount::TYPES)],
            'level'         => ['nullable', 'array'],
            'level.*'       => [Rule::in(array_keys(AccAccount::LEVEL_NAMES))],
            'nature'        => ['nullable', 'array'],
            'nature.*'      => [Rule::in(['dr', 'cr'])],
            'status'        => ['nullable', 'array'],
            'status.*'      => [Rule::in(['active', 'inactive'])],
            'flag'          => ['nullable', 'array'],
            'flag.*'        => [Rule::in(array_keys(AccAccount::FLAG_FILTERS))],
            'parent_id'     => ['nullable', 'array'],
            'parent_id.*'   => ['integer'],
        ];
    }

    /**
     * The filters the user actually set, each as a de-duplicated list; empty ones are dropped.
     *
     * @return array<string, list<string|int>>
     */
    public function filters(): array
    {
        return collect($this->validated())
            ->map(fn ($values) => array_values(array_unique((array) $values)))
            ->filter(fn (array $values) => $values !== [])
            ->all();
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to view the chart of accounts.');
    }
}
