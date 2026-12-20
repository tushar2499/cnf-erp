<?php

namespace App\Services\Chevron;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronExpenseHead;
use Illuminate\Support\Collection;

/**
 * For customers with the Beximco bill format, a Less Duty & Tax amount is paid together with the customs duty by
 * e-payment. The bill then carries one Less E-Payment row under the Customs Duty row, of
 * -(Customs Duty + Less Duty & Tax), as the customer's paper bill does, and no deduction of its own: the duty and
 * the extra amount come off the bill once (context/plans/052).
 */
class LessEPayment
{
    public const BILL_FORMAT = 'beximco';

    /**
     * The rows and the Less Duty & Tax as the bill is saved. Both are unchanged when the rule does not apply: another
     * bill format, no Less Duty & Tax, no Customs Duty row or no Less E-Payment head marked.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  ChevronBill|null  $bill  the bill being edited, to keep the note of its Less E-Payment row
     * @return array{rows: array<int, array<string, mixed>>, lessDuty: float}
     */
    public function fold(array $rows, float $lessDuty, ?ChevronCustomer $customer, ?ChevronBill $bill = null): array
    {
        $unchanged = ['rows' => $rows, 'lessDuty' => $lessDuty];

        if ($customer?->bill_format !== self::BILL_FORMAT || $lessDuty <= 0) {
            return $unchanged;
        }

        $dutyHeadIds = ChevronExpenseHead::customsDutyIds();
        $head = ChevronExpenseHead::lessEPayment();

        if ($dutyHeadIds === [] || ! $head) {
            return $unchanged;
        }

        // A row of the head that came with the form is replaced by the one worked out here.
        $kept = array_values(array_filter($rows, fn (array $row) => (int) ($row['expense_head_id'] ?? 0) !== $head->id));
        $dutyRows = array_filter($kept, fn (array $row) => in_array((int) ($row['expense_head_id'] ?? 0), $dutyHeadIds, true));
        $duty = round(array_sum(array_map(fn (array $row) => (float) ($row['amount'] ?? 0), $dutyRows)), 2);

        if ($duty <= 0) {
            return $unchanged;
        }

        array_splice($kept, array_key_last($dutyRows) + 1, 0, [[
            'expense_category_id' => $head->expense_category_id,
            'expense_head_id'     => $head->id,
            'note'                => $bill?->items->firstWhere('expense_head_id', $head->id)?->note,
            'amount'              => -round($duty + $lessDuty, 2),
        ]]);

        return ['rows' => $kept, 'lessDuty' => 0.0];
    }

    /**
     * The other way round, for the edit form: the saved Less E-Payment row is taken out of the rows, and what it holds
     * over the Customs Duty goes back into Less Duty & Tax. Saving the form folds it again to the same row.
     *
     * @return array{items: Collection<int, mixed>, lessDuty: float}
     */
    public function unfold(ChevronBill $bill): array
    {
        $items = $bill->items;
        $unchanged = ['items' => $items, 'lessDuty' => (float) $bill->less_customs_duty_tax];

        if ($bill->customer?->bill_format !== self::BILL_FORMAT) {
            return $unchanged;
        }

        [$ePayment, $others] = $items->partition(fn ($item) => (bool) $item->expenseHead?->is_less_e_payment);
        $duty = round((float) $others->filter(fn ($item) => (bool) $item->expenseHead?->isCustomsDuty())->sum('amount'), 2);
        $extra = round(-(float) $ePayment->sum('amount') - $duty, 2);

        // A row the rule could not have made stays as it was saved.
        if ($ePayment->isEmpty() || $duty <= 0 || $extra <= 0) {
            return $unchanged;
        }

        return ['items' => $others->values(), 'lessDuty' => round($extra + (float) $bill->less_customs_duty_tax, 2)];
    }
}
