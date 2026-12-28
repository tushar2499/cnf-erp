<?php

namespace App\Http\Requests\Chevron\Customer;

/**
 * The bill rules rows posted with the customer form (context/plans/024).
 *
 * The form sends `bill_rules_present` with the rows, so a form that sends none still means "no rules" and
 * another caller that does not mention rules leaves them alone. The controller reads the flag.
 */
trait ValidatesBillRules
{
    /**
     * Trims every text and drops a row with nothing in it, so a row the user added and left empty is not an error.
     */
    protected function prepareForValidation(): void
    {
        if (! $this->boolean('bill_rules_present')) {
            return;
        }

        $text = fn (mixed $value): mixed => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;

        $rows = collect((array) $this->input('bill_rules', []))
            ->filter(fn (mixed $row) => is_array($row))
            ->map(fn (array $row) => [
                'id'           => $row['id'] ?? null,
                'charge'       => $text($row['charge'] ?? null),
                'applies_when' => $text($row['applies_when'] ?? null),
                'instruction'  => $text($row['instruction'] ?? null),
            ])
            ->reject(fn (array $row) => $row['charge'] === null && $row['applies_when'] === null && $row['instruction'] === null)
            ->values()
            ->all();

        $this->merge(['bill_rules' => $rows]);
    }

    /**
     * An id only picks which saved rule of this customer a row is. The sync looks it up among the customer's own
     * rules, so an id of another customer's rule can never change that rule.
     *
     * @return array<string, list<string>>
     */
    protected function billRuleRules(): array
    {
        return [
            'bill_rules'                    => ['nullable', 'array', 'max:100'],
            'bill_rules.*.id'               => ['nullable', 'integer'],
            'bill_rules.*.charge'           => ['nullable', 'string', 'max:150'],
            'bill_rules.*.applies_when'     => ['nullable', 'string', 'max:255'],
            'bill_rules.*.instruction'      => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function billRuleMessages(): array
    {
        return [
            'bill_rules.max'                      => 'A customer can have at most 100 bill rules.',
            'bill_rules.*.instruction.required'   => 'Fill the "Then" text of the rule, or remove the row.',
            'bill_rules.*.instruction.max'        => 'The "Then" text of a rule can be 500 characters at most.',
            'bill_rules.*.charge.max'             => 'The "Charge" of a rule can be 150 characters at most.',
            'bill_rules.*.applies_when.max'       => 'The "When" of a rule can be 255 characters at most.',
        ];
    }
}
