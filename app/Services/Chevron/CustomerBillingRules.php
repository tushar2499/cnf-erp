<?php

namespace App\Services\Chevron;

use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronCustomerCommissionRule;
use App\Models\Chevron\ChevronCustomerHeadAmount;
use Illuminate\Support\Collection;

/**
 * Finds the customer's commission and fixed head amounts that match a bill (context/plans/025 and 026).
 *
 * This is the one place a billing rule is calculated. The bill page only shows the answer and puts it in the form
 * fields, and the bill save still takes what the user left in them, so a rule never forces a number.
 *
 * Lookup is the same for the commission and for every head: the lines of the chosen case, else the General lines
 * (the ones with no case), else nothing.
 *
 * The commission lines of one case are the bands of one rule. Ordered by "up to" (a blank one last), a band covers
 * the values above the "up to" of the band before it, up to and including its own. Nobody types a From value, so
 * bands can neither overlap nor leave a gap.
 */
class CustomerBillingRules
{
    public const BASE_INVOICE = 'INVOICE VALUE';

    public const BASE_ASSESSABLE = 'ASSESSABLE';

    public const STATUS_READY = 'ready';

    /** The rule needs a base value above zero and the bill has none yet. */
    public const STATUS_NEEDS_VALUE = 'needs_value';

    /** No band of the rule covers the base value. */
    public const STATUS_NO_BAND = 'no_band';

    /** The customer has no commission line for this case or for General. */
    public const STATUS_NONE = 'none';

    /**
     * `$containers` is the job's container count, for the charges per container. `$loadCase` is FCL or LCL as the job's
     * cargo says, given only for a C&F bill.
     *
     * @return array{
     *     customer_id: int,
     *     cases: list<string>,
     *     commission_cases: list<string>,
     *     case: ?string,
     *     container_pricing: bool,
     *     commission: array{status: string, rule_id: ?int, case: ?string, text: ?string, base: ?string, base_value: ?float, commission_on: ?string, commission_rate: ?float, commission_amount: ?float},
     *     heads: list<array{expense_head_id: int, rate: float, quantity: ?int, amount: ?float, note: ?string, basis_text: ?string, vat_rate: ?float, from_case: bool}>
     * }
     */
    public function suggest(ChevronCustomer $customer, ?string $case, ?float $invoiceValue, ?float $assessableValue, bool $pickOnlyCase = false, ?int $containers = null, ?string $loadCase = null): array
    {
        $rules = $customer->commissionRules()->get();
        $headAmounts = $customer->headAmounts()->get();
        $cases = $this->cases($rules, $headAmounts);
        $commissionCases = $this->commissionCases($rules, $cases);
        $chosen = $this->canonicalCase($case, $cases);
        $pricesByContainer = $headAmounts->contains(fn (ChevronCustomerHeadAmount $row) => $row->isPerContainer());

        if ($pickOnlyCase && blank($case)) {
            // A customer priced by container opens on the job's load, when it has that case
            if ($pricesByContainer) {
                $chosen = $this->canonicalCase($loadCase, $cases);
            }

            // Else, with no General line: when the customer has one commission case only, that is the case to use
            $chosen ??= $this->onlyCommissionCase($rules, $commissionCases);
        }

        return [
            'customer_id'       => $customer->id,
            'cases'             => $cases,
            'commission_cases'  => $commissionCases,
            'case'              => $chosen,
            'container_pricing' => $pricesByContainer,
            'commission'        => $this->commission($rules, $chosen, $invoiceValue, $assessableValue),
            'heads'             => $this->heads($headAmounts, $chosen, $containers),
        ];
    }

    /**
     * The cases that have a commission line, spelled as in cases(). General is not one of them.
     *
     * @param  Collection<int, ChevronCustomerCommissionRule>  $rules
     * @param  list<string>  $cases
     * @return list<string>
     */
    public function commissionCases(Collection $rules, array $cases): array
    {
        return $rules->pluck('case_label')
            ->filter(fn (?string $label) => filled($label))
            ->map(fn (string $label) => $this->canonicalCase($label, $cases))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The one case the customer has commission lines for, when there is no General line to fall back on.
     *
     * @param  Collection<int, ChevronCustomerCommissionRule>  $rules
     * @param  list<string>  $commissionCases
     */
    private function onlyCommissionCase(Collection $rules, array $commissionCases): ?string
    {
        $hasGeneral = $rules->contains(fn (ChevronCustomerCommissionRule $rule) => blank($rule->case_label));

        return ! $hasGeneral && count($commissionCases) === 1 ? $commissionCases[0] : null;
    }

    /**
     * The case labels the customer uses, in the order of first use, spelled as first typed.
     *
     * @param  Collection<int, ChevronCustomerCommissionRule>  $rules
     * @param  Collection<int, ChevronCustomerHeadAmount>  $headAmounts
     * @return list<string>
     */
    public function cases(Collection $rules, Collection $headAmounts): array
    {
        return $rules->pluck('case_label')
            ->merge($headAmounts->pluck('case_label'))
            ->filter(fn (?string $label) => filled($label))
            ->map(fn (string $label) => trim($label))
            ->unique(fn (string $label) => $this->key($label))
            ->values()
            ->all();
    }

    /**
     * The commission lines grouped by case, in the order of first use. Each group is sorted by "up to", a blank one last.
     *
     * @param  Collection<int, ChevronCustomerCommissionRule>  $rules
     * @return Collection<int, Collection<int, ChevronCustomerCommissionRule>>
     */
    public function groups(Collection $rules): Collection
    {
        return $rules
            ->groupBy(fn (ChevronCustomerCommissionRule $rule) => $this->key((string) $rule->case_label))
            ->map(fn (Collection $group) => $group->sortBy(fn (ChevronCustomerCommissionRule $rule) => $rule->up_to === null ? PHP_FLOAT_MAX : (float) $rule->up_to)->values())
            ->values();
    }

    /**
     * The commission that matches the case, worked out for the bill's values.
     *
     * `rule_id` is the line that gave the amount, or the first line of the case when no line did.
     *
     * @param  Collection<int, ChevronCustomerCommissionRule>  $rules
     * @return array{status: string, rule_id: ?int, case: ?string, text: ?string, base: ?string, base_value: ?float, commission_on: ?string, commission_rate: ?float, commission_amount: ?float}
     */
    public function commission(Collection $rules, ?string $case, ?float $invoiceValue, ?float $assessableValue): array
    {
        $rows = $this->groupFor($rules, $case);

        if ($rows->isEmpty()) {
            return $this->commissionAnswer(self::STATUS_NONE);
        }

        $first = $rows->first();
        $sliced = $first->is_sliced;
        $baseValue = $first->base === self::BASE_INVOICE ? $invoiceValue : $assessableValue;
        $answer = ['rule_id' => $first->id, 'case' => $first->case_label, 'text' => $this->describe($rows), 'base' => $first->base, 'base_value' => $baseValue];
        $bands = $this->bands($rows);

        // A fixed amount for any value does not depend on the base value, so it can be given before the value is known.
        $dependsOnValue = $sliced || $bands->contains(fn (array $band) => $band['rate'] !== null || $band['to'] !== null || $band['from'] > 0);

        if ($dependsOnValue && ($baseValue === null || $baseValue <= 0)) {
            return $this->commissionAnswer(self::STATUS_NEEDS_VALUE, $answer);
        }

        $result = match (true) {
            ! $dependsOnValue => [(float) $bands->first()['fixed'], null, $bands->first()['row'], null],
            $sliced           => $this->slicedAmount($bands, $baseValue),
            default           => $this->wholeValueAmount($bands, $baseValue),
        };

        if ($result === null) {
            return $this->commissionAnswer(self::STATUS_NO_BAND, $answer);
        }

        [$amount, $rate, $row, $min] = $result;
        $mode = $sliced ? 'SLAB' : ($rate === null ? 'FIXED' : $first->base);

        if ($min !== null && $amount < $min) {
            [$amount, $mode, $rate] = [$min, 'MINIMUM', null];
        }

        return $this->commissionAnswer(self::STATUS_READY, array_merge($answer, [
            'rule_id'           => $row->id,
            'commission_on'     => $mode,
            'commission_rate'   => $rate ?? 0.0,
            'commission_amount' => round($amount, 2),
        ]));
    }

    /**
     * The fixed head amounts that apply to the case: for each head the case's amount, else the General one.
     *
     * A charge per container is the rate times the containers after the free ones, and its note says how many
     * (context/plans/093). With nothing left to charge the head is not listed. With the container count unknown it is
     * listed with no quantity and no amount, so the bill page can say what is missing.
     *
     * @param  Collection<int, ChevronCustomerHeadAmount>  $headAmounts
     * @return list<array{expense_head_id: int, rate: float, quantity: ?int, amount: ?float, note: ?string, basis_text: ?string, vat_rate: ?float, from_case: bool}>
     */
    public function heads(Collection $headAmounts, ?string $case, ?int $containers = null): array
    {
        $caseKey = $case === null ? null : $this->key($case);
        $isCaseRow = fn (ChevronCustomerHeadAmount $row): bool => filled($row->case_label) && $caseKey !== null && $this->key($row->case_label) === $caseKey;

        return $headAmounts
            ->filter(fn (ChevronCustomerHeadAmount $row) => blank($row->case_label) || $isCaseRow($row))
            ->groupBy('expense_head_id')
            ->map(function (Collection $group) use ($isCaseRow, $containers) {
                $row = $group->first($isCaseRow) ?? $group->first();

                return $this->charge($row, $isCaseRow($row), $containers);
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * One charge worked out for the job's containers, or null when they leave nothing to charge.
     *
     * @return array{expense_head_id: int, rate: float, quantity: ?int, amount: ?float, note: ?string, basis_text: ?string, vat_rate: ?float, from_case: bool}|null
     */
    private function charge(ChevronCustomerHeadAmount $row, bool $fromCase, ?int $containers): ?array
    {
        $rate = round((float) $row->amount, 2);
        $quantity = 1;

        if ($row->isPerContainer()) {
            $quantity = $containers === null ? null : $containers - $row->free_containers;

            if ($quantity !== null && $quantity <= 0) {
                return null;
            }
        }

        return [
            'expense_head_id' => (int) $row->expense_head_id,
            'rate'            => $rate,
            'quantity'        => $quantity,
            'amount'          => $quantity === null ? null : round($rate * $quantity, 2),
            'note'            => $row->isPerContainer() && $quantity !== null ? $this->countedNote($row->note, $quantity) : $row->note,
            'basis_text'      => $row->basisText(),
            'vat_rate'        => $row->vat_rate === null ? null : (float) $row->vat_rate,
            'from_case'       => $fromCase,
        ];
    }

    /**
     * The charge's note with the count after it, "GAZIPUR, TRAILER x 2", cut to what a bill row's note can hold.
     */
    private function countedNote(?string $note, int $quantity): string
    {
        $count = 'x '.$quantity;

        return filled($note) ? mb_substr($note, 0, 254 - mb_strlen($count)).' '.$count : $count;
    }

    /**
     * The commission rule of every case in words, in the order the customer wrote them. The bill page lists them in its
     * rules card. A blank case (General) comes back as null.
     *
     * @param  Collection<int, ChevronCustomerCommissionRule>  $rules
     * @return list<array{case: ?string, text: string}>
     */
    public function commissionLines(Collection $rules): array
    {
        return $this->groups($rules)
            ->map(fn (Collection $rows) => [
                'case' => filled($rows->first()->case_label) ? trim($rows->first()->case_label) : null,
                'text' => $this->describe($rows),
            ])
            ->values()
            ->all();
    }

    /**
     * The lines of one case in words, for the page: "0.25% of invoice value, minimum 3,000".
     *
     * @param  Collection<int, ChevronCustomerCommissionRule>  $rows  The lines of one case, sorted by "up to" (see groups()).
     */
    public function describe(Collection $rows): string
    {
        $bands = $this->bands($rows);

        if ($bands->isEmpty()) {
            return '';
        }

        $first = $rows->first();
        $base = $first->base === self::BASE_INVOICE ? 'invoice value' : 'assessable value';

        $range = fn (array $band): string => $band['to'] === null
            ? 'above '.$this->value($band['from'])
            : ($band['from'] > 0
                ? $this->value($band['from']).' to '.$this->value($band['to'])
                : 'up to '.$this->value($band['to']));

        if ($bands->count() === 1 && $bands->first()['to'] === null && $bands->first()['from'] === 0.0) {
            return ucfirst($this->bandResult($bands->first(), $base));
        }

        if ($first->is_sliced) {
            return ucfirst($base).', each slice: '.$bands
                ->map(fn (array $band) => $range($band).' '.number_format((float) $band['rate'], 2).'%')
                ->implode('; ');
        }

        return $bands
            ->map(fn (array $band) => ucfirst($range($band)).': '.$this->bandResult($band, $base))
            ->implode('. ');
    }

    /**
     * The bands of one case: each line with the value it starts above, which is the "up to" of the line before.
     *
     * @param  Collection<int, ChevronCustomerCommissionRule>  $rows  Sorted by "up to".
     * @return Collection<int, array{row: ChevronCustomerCommissionRule, from: float, to: ?float, rate: ?float, fixed: ?float, min: ?float}>
     */
    private function bands(Collection $rows): Collection
    {
        $from = 0.0;

        return $rows->values()->map(function (ChevronCustomerCommissionRule $row) use (&$from): array {
            $band = [
                'row'   => $row,
                'from'  => $from,
                'to'    => $row->up_to === null ? null : (float) $row->up_to,
                'rate'  => $row->rate === null ? null : (float) $row->rate,
                'fixed' => $row->fixed_amount === null ? null : (float) $row->fixed_amount,
                'min'   => $row->min_amount === null ? null : (float) $row->min_amount,
            ];

            $from = $band['to'] ?? $from;

            return $band;
        });
    }

    /**
     * Whole value: the one band that holds the value gives the rate or the fixed amount for all of it.
     *
     * @param  Collection<int, array{row: ChevronCustomerCommissionRule, from: float, to: ?float, rate: ?float, fixed: ?float, min: ?float}>  $bands
     * @return array{0: float, 1: ?float, 2: ChevronCustomerCommissionRule, 3: ?float}|null The amount, the rate (null for a fixed amount), the line and its minimum, or null when no band covers the value.
     */
    private function wholeValueAmount(Collection $bands, float $value): ?array
    {
        $band = $bands->first(fn (array $band) => $value > $band['from'] && ($band['to'] === null || $value <= $band['to']));

        if ($band === null) {
            return null;
        }

        if ($band['rate'] !== null) {
            return [$value * $band['rate'] / 100, $band['rate'], $band['row'], $band['min']];
        }

        return [(float) $band['fixed'], null, $band['row'], null];
    }

    /**
     * Each slice: every band charges its own rate on the part of the value that lies inside it, and the parts are added.
     * A minimum is not used with slices.
     *
     * @param  Collection<int, array{row: ChevronCustomerCommissionRule, from: float, to: ?float, rate: ?float, fixed: ?float, min: ?float}>  $bands
     * @return array{0: float, 1: null, 2: ChevronCustomerCommissionRule, 3: null}|null Null when the value goes beyond the last limited band.
     */
    private function slicedAmount(Collection $bands, float $value): ?array
    {
        $top = $bands->last()['to'] ?? null;

        if ($bands->isEmpty() || ($top !== null && $value > $top)) {
            return null;
        }

        $amount = 0.0;

        foreach ($bands as $band) {
            $upper = $band['to'] === null ? $value : min($value, $band['to']);
            $amount += max(0.0, $upper - $band['from']) * (float) $band['rate'] / 100;
        }

        return [$amount, null, $bands->first()['row'], null];
    }

    /**
     * The lines of the chosen case, else the lines with no case, sorted by "up to". Empty when there are none.
     *
     * @param  Collection<int, ChevronCustomerCommissionRule>  $rules
     * @return Collection<int, ChevronCustomerCommissionRule>
     */
    private function groupFor(Collection $rules, ?string $case): Collection
    {
        $groups = $this->groups($rules);

        if ($case !== null) {
            $match = $groups->first(fn (Collection $rows) => filled($rows->first()->case_label) && $this->key($rows->first()->case_label) === $this->key($case));

            if ($match !== null) {
                return $match;
            }
        }

        return $groups->first(fn (Collection $rows) => blank($rows->first()->case_label)) ?? collect();
    }

    /**
     * The chosen case as the customer spells it, or null (General) when the customer has no such case.
     *
     * @param  list<string>  $cases
     */
    private function canonicalCase(?string $case, array $cases): ?string
    {
        if (blank($case)) {
            return null;
        }

        return collect($cases)->first(fn (string $label) => $this->key($label) === $this->key($case));
    }

    /**
     * Cases are the same when they differ only in capital letters or spaces at the ends.
     */
    private function key(string $label): string
    {
        return mb_strtolower(trim($label));
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array{status: string, rule_id: ?int, case: ?string, text: ?string, base: ?string, base_value: ?float, commission_on: ?string, commission_rate: ?float, commission_amount: ?float}
     */
    private function commissionAnswer(string $status, array $fields = []): array
    {
        return array_merge([
            'status'            => $status,
            'rule_id'           => null,
            'case'              => null,
            'text'              => null,
            'base'              => null,
            'base_value'        => null,
            'commission_on'     => null,
            'commission_rate'   => null,
            'commission_amount' => null,
        ], $fields, ['status' => $status]);
    }

    /**
     * @param  array{row: ChevronCustomerCommissionRule, from: float, to: ?float, rate: ?float, fixed: ?float, min: ?float}  $band
     */
    private function bandResult(array $band, string $of): string
    {
        $text = $band['rate'] !== null
            ? number_format($band['rate'], 2).'% of '.$of
            : 'fixed '.$this->money((float) $band['fixed']);

        return $band['min'] === null ? $text : $text.', minimum '.$this->money($band['min']);
    }

    private function money(float $amount): string
    {
        return number_format($amount, floor($amount) === $amount ? 0 : 2);
    }

    /**
     * A band limit the way accountants say it: 10 Lac, 1 Crore.
     */
    private function value(float $amount): string
    {
        if ($amount >= 10000000 && fmod($amount, 100000) === 0.0) {
            return rtrim(rtrim(number_format($amount / 10000000, 2), '0'), '.').' Crore';
        }

        if ($amount >= 100000 && fmod($amount, 1000) === 0.0) {
            return rtrim(rtrim(number_format($amount / 100000, 2), '0'), '.').' Lac';
        }

        return $this->money($amount);
    }
}
