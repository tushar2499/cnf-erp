<?php

namespace App\Http\Requests\Chevron\Customer;

use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronCustomerHeadAmount;
use App\Models\Chevron\ChevronExpenseHead;
use App\Services\Chevron\CustomerBillingRules;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The commission lines and the fixed head amounts posted with the customer form (context/plans/025 and 026).
 *
 * The form sends `commission_rules_present` and `head_amounts_present` with the rows, so a form that sends none
 * still means "no rules" and another caller that does not mention them leaves them alone. The controller reads the flags.
 * The request class calls `prepareBillingRulesForValidation()` from its own `prepareForValidation()`.
 */
trait ValidatesBillingRules
{
    private const MAX_AMOUNT = 9999999999999.99;

    /**
     * Trims every text and drops the rows with nothing in them, so a row the user added and left empty is not an error.
     */
    protected function prepareBillingRulesForValidation(): void
    {
        $text = fn (mixed $value): mixed => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;

        if ($this->boolean('commission_rules_present')) {
            $rules = collect((array) $this->input('commission_rules', []))
                ->filter(fn (mixed $row) => is_array($row))
                ->map(fn (array $row) => [
                    'id'           => $row['id'] ?? null,
                    'case_label'   => $text($row['case_label'] ?? null),
                    'base'         => $text($row['base'] ?? null),
                    'up_to'        => $text($row['up_to'] ?? null),
                    'rate'         => $text($row['rate'] ?? null),
                    'fixed_amount' => $text($row['fixed_amount'] ?? null),
                    'min_amount'   => $text($row['min_amount'] ?? null),
                    'is_sliced'    => filter_var($row['is_sliced'] ?? false, FILTER_VALIDATE_BOOLEAN),
                ])
                ->reject(fn (array $row) => $row['case_label'] === null && $row['up_to'] === null && $row['rate'] === null
                    && $row['fixed_amount'] === null && $row['min_amount'] === null)
                ->values()
                ->all();

            $this->merge(['commission_rules' => $rules]);
        }

        if ($this->boolean('head_amounts_present')) {
            $rows = collect((array) $this->input('head_amounts', []))
                ->filter(fn (mixed $row) => is_array($row))
                ->map(fn (array $row) => [
                    'id'              => $row['id'] ?? null,
                    'expense_head_id' => $text($row['expense_head_id'] ?? null),
                    'case_label'      => $text($row['case_label'] ?? null),
                    'amount'          => $text($row['amount'] ?? null),
                    'charge_basis'    => $text($row['charge_basis'] ?? null),
                    'free_containers' => $text($row['free_containers'] ?? null),
                    'vat_rate'        => $text($row['vat_rate'] ?? null),
                    'note'            => $text($row['note'] ?? null),
                ])
                // "Per" always has a value, so it does not make a row count as typed
                ->reject(fn (array $row) => $row['expense_head_id'] === null && $row['case_label'] === null && $row['amount'] === null
                    && $row['free_containers'] === null && $row['vat_rate'] === null && $row['note'] === null)
                ->values()
                ->all();

            $this->merge(['head_amounts' => $rows]);
        }
    }

    /**
     * An id only picks which saved row of this customer a posted row is. The sync looks it up among the customer's
     * own rows, so an id of another customer's row can never change that row.
     *
     * @return array<string, mixed>
     */
    protected function billingRuleRules(): array
    {
        $amount = ['nullable', 'numeric', 'min:0', 'max:'.self::MAX_AMOUNT];

        return [
            'commission_rules'                    => ['nullable', 'array', 'max:50'],
            'commission_rules.*.id'               => ['nullable', 'integer'],
            'commission_rules.*.case_label'       => ['nullable', 'string', 'max:100'],
            'commission_rules.*.base'             => ['required', Rule::in([CustomerBillingRules::BASE_INVOICE, CustomerBillingRules::BASE_ASSESSABLE])],
            'commission_rules.*.up_to'            => $amount,
            'commission_rules.*.rate'             => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'commission_rules.*.fixed_amount'     => $amount,
            'commission_rules.*.min_amount'       => $amount,
            'commission_rules.*.is_sliced'        => ['boolean'],
            'head_amounts'                        => ['nullable', 'array', 'max:100'],
            'head_amounts.*.id'                   => ['nullable', 'integer'],
            'head_amounts.*.expense_head_id'      => ['required', 'integer', $this->billHeadRule()],
            'head_amounts.*.case_label'           => ['nullable', 'string', 'max:100'],
            'head_amounts.*.amount'               => [...$amount, 'decimal:0,2'],
            'head_amounts.*.charge_basis'         => ['nullable', Rule::in(array_keys(ChevronCustomerHeadAmount::BASES))],
            'head_amounts.*.free_containers'      => ['nullable', 'integer', 'min:0', 'max:999'],
            'head_amounts.*.vat_rate'             => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'head_amounts.*.note'                 => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function billingRuleMessages(): array
    {
        return [
            'commission_rules.max'                    => 'A customer can have at most 50 commission rows.',
            'commission_rules.*.case_label.max'       => 'The condition can be 100 characters at most.',
            'commission_rules.*.base.required'        => 'Choose what the commission is based on.',
            'commission_rules.*.base.in'              => 'Choose invoice value or assessable value.',
            'commission_rules.*.up_to.min'            => 'Up to cannot be negative.',
            'commission_rules.*.rate.min'             => 'The rate cannot be negative.',
            'commission_rules.*.rate.max'             => 'The rate cannot be above 100%.',
            'commission_rules.*.rate.decimal'         => 'The rate can have 2 decimals at most.',
            'commission_rules.*.fixed_amount.min'     => 'The fixed amount cannot be negative.',
            'commission_rules.*.min_amount.min'       => 'The minimum cannot be negative.',
            'head_amounts.max'                        => 'A customer can have at most 100 fixed charges.',
            'head_amounts.*.expense_head_id.required' => 'Choose the expense head.',
            'head_amounts.*.amount.min'               => 'The amount cannot be negative.',
            'head_amounts.*.amount.decimal'           => 'The amount can have 2 decimals at most.',
            'head_amounts.*.charge_basis.in'          => 'Choose Consignment or Container.',
            'head_amounts.*.free_containers.integer'  => 'Free containers must be a whole number.',
            'head_amounts.*.free_containers.min'      => 'Free containers cannot be negative.',
            'head_amounts.*.free_containers.max'      => 'Free containers can be 999 at most.',
            'head_amounts.*.vat_rate.min'             => 'VAT % cannot be negative.',
            'head_amounts.*.vat_rate.max'             => 'VAT % cannot be above 100.',
            'head_amounts.*.vat_rate.decimal'         => 'VAT % can have 2 decimals at most.',
            'head_amounts.*.case_label.max'           => 'The case of a fixed charge can be 100 characters at most.',
            'head_amounts.*.note.max'                 => 'The note of a fixed charge can be 255 characters at most.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->checkCommissionRules($validator),
            fn (Validator $validator) => $this->checkHeadAmounts($validator),
        ];
    }

    /**
     * An active bill head, or a head this customer already has an amount for (a head turned off later must not block saving the customer).
     */
    private function billHeadRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $customer = $this->route('customer');

            $allowed = ChevronExpenseHead::whereKey($value)->where('is_active', true)->where('is_bill', true)->exists()
                || ($customer instanceof ChevronCustomer && $customer->headAmounts()->where('expense_head_id', $value)->exists());

            if (! $allowed) {
                $fail('Choose an active bill expense head.');
            }
        };
    }

    /**
     * Each line has a rate or a fixed amount, not both, and a minimum goes with a rate. The lines of one condition are
     * the bands of one rule: they share the base and the "each band" choice, each has its own "up to", and only one has none.
     * Each band needs two or more lines that all have a rate and no minimum.
     */
    private function checkCommissionRules(Validator $validator): void
    {
        $errors = $validator->errors();
        $numeric = fn (mixed $value): ?float => is_numeric($value) ? (float) $value : null;
        $groups = [];

        foreach ((array) $this->input('commission_rules', []) as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            $rate = $numeric($row['rate'] ?? null);
            $fixed = $numeric($row['fixed_amount'] ?? null);

            if ($rate !== null && $fixed !== null) {
                $errors->add("commission_rules.$index.fixed_amount", 'Give a rate or a fixed amount, not both.');
            } elseif ($rate === null && $fixed === null) {
                $errors->add("commission_rules.$index.rate", 'Give a rate or a fixed amount, or remove the row.');
            } elseif ($rate === null && $numeric($row['min_amount'] ?? null) !== null) {
                $errors->add("commission_rules.$index.min_amount", 'A minimum goes with a rate. Remove it or give a rate.');
            }

            $groups[mb_strtolower(trim((string) ($row['case_label'] ?? '')))][$index] = $row;
        }

        foreach ($groups as $rows) {
            $this->checkBands($validator, $rows, $numeric);
        }
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $rows  The lines of one condition, by their position in the form.
     * @param  Closure(mixed): ?float  $numeric
     */
    private function checkBands(Validator $validator, array $rows, Closure $numeric): void
    {
        $errors = $validator->errors();
        $firstIndex = array_key_first($rows);
        $first = $rows[$firstIndex];
        $sliced = (bool) ($first['is_sliced'] ?? false);
        $seenLimits = [];

        foreach ($rows as $index => $row) {
            if (($row['base'] ?? null) !== ($first['base'] ?? null)) {
                $errors->add("commission_rules.$index.base", 'Rows with the same condition must use the same Based on.');
            }

            if ((bool) ($row['is_sliced'] ?? false) !== $sliced) {
                $errors->add("commission_rules.$index.is_sliced", 'Rows with the same condition must agree on Each band.');
            }

            $limit = $numeric($row['up_to'] ?? null);
            $key = $limit === null ? 'none' : number_format($limit, 2, '.', '');

            if (isset($seenLimits[$key])) {
                $errors->add("commission_rules.$index.up_to", $limit === null
                    ? 'Only one row of this condition can have no limit.'
                    : 'Another row of this condition already has this Up to.');
            }

            $seenLimits[$key] = true;

            if ($sliced && $numeric($row['fixed_amount'] ?? null) !== null) {
                $errors->add("commission_rules.$index.fixed_amount", 'Each band works with a rate only.');
            }

            if ($sliced && $numeric($row['min_amount'] ?? null) !== null) {
                $errors->add("commission_rules.$index.min_amount", 'A minimum cannot be used with Each band.');
            }
        }

        if ($sliced && count($rows) < 2) {
            $errors->add("commission_rules.$firstIndex.is_sliced", 'Each band needs two or more rows of this condition.');
        }
    }

    /**
     * One amount per head and case.
     */
    private function checkHeadAmounts(Validator $validator): void
    {
        $seen = [];

        foreach ((array) $this->input('head_amounts', []) as $index => $row) {
            if (! is_array($row) || blank($row['expense_head_id'] ?? null)) {
                continue;
            }

            $key = ((int) $row['expense_head_id']).'|'.mb_strtolower(trim((string) ($row['case_label'] ?? '')));

            if (isset($seen[$key])) {
                $validator->errors()->add("head_amounts.$index.expense_head_id", blank($row['case_label'] ?? null)
                    ? 'This head already has a general amount.'
                    : 'This head already has an amount for this case.');
            }

            $seen[$key] = true;
        }
    }
}
