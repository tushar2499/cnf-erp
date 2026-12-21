<?php

namespace App\Services\Chevron;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronExpenseHead;
use Illuminate\Support\Collection;

/**
 * For customers with the Beximco bill format, the income tax on the C&F commission is paid together with the customs
 * duty by e-payment. The bill then carries one Less E-Payment row under the Customs Duty row, of
 * -(Customs Duty + Income Tax C&F), as the customer's paper bill does, and no income tax deduction of its own: the
 * duty and the tax come off the bill once (context/plans/052).
 *
 * The row is worked out only when the Income Tax C&F is changed. Opening and saving a bill never alters it.
 */
class LessEPayment
{
    public const BILL_FORMAT = 'beximco';

    /**
     * The rows and the Income Tax C&F as the bill is saved. With the Income Tax C&F left as the form opened it, nothing
     * is worked out. With it changed, the row is worked out for a Beximco customer whose bill has a Customs Duty row.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  ChevronBill|null  $bill  the bill being edited, none for a new bill
     * @return array{rows: array<int, array<string, mixed>>, incomeTax: float}
     */
    public function fold(array $rows, float $incomeTax, ?ChevronCustomer $customer, ?ChevronBill $bill = null): array
    {
        $opened = $bill ? $this->unfold($bill) : null;

        if (abs($incomeTax - ($opened['incomeTax'] ?? 0.0)) < 0.005) {
            return $this->asSaved($rows, $incomeTax, $bill, $opened['ePayment'] ?? null);
        }

        $unchanged = ['rows' => $rows, 'incomeTax' => $incomeTax];

        if ($customer?->bill_format !== self::BILL_FORMAT || $incomeTax <= 0) {
            return $unchanged;
        }

        $head = ChevronExpenseHead::lessEPayment();

        if (! $head) {
            return $unchanged;
        }

        // A row of the head that came with the form is replaced by the one worked out here.
        $kept = array_values(array_filter($rows, fn (array $row) => (int) ($row['expense_head_id'] ?? 0) !== $head->id));
        [$duty, $after] = $this->duty($kept);

        if ($duty <= 0) {
            return $unchanged;
        }

        array_splice($kept, $after, 0, [[
            'expense_category_id' => $head->expense_category_id,
            'expense_head_id'     => $head->id,
            'note'                => $bill?->items->firstWhere('expense_head_id', $head->id)?->note,
            'amount'              => -round($duty + $incomeTax, 2),
        ]]);

        return ['rows' => $kept, 'incomeTax' => 0.0];
    }

    /**
     * What the edit form opens with. For a bill whose saved Less E-Payment row holds an income tax over its Customs
     * Duty, Income Tax C&F shows that figure and the row is shown beside the other rows, locked, with its saved amount.
     * Every other bill opens with its own rows and figure.
     *
     * @return array{items: Collection<int, mixed>, incomeTax: float, ePayment: mixed}
     */
    public function unfold(ChevronBill $bill): array
    {
        $items = $bill->items;
        $asStored = ['items' => $items, 'incomeTax' => (float) $bill->income_tax_cnf_com, 'ePayment' => null];

        // A stored income tax is a deduction of its own, so the row does not hold one.
        if ($bill->customer?->bill_format !== self::BILL_FORMAT || (float) $bill->income_tax_cnf_com > 0) {
            return $asStored;
        }

        [$ePayment, $others] = $items->partition(fn ($item) => (bool) $item->expenseHead?->is_less_e_payment);
        $duty = round((float) $others->filter(fn ($item) => (bool) $item->expenseHead?->is_customs_duty)->sum('amount'), 2);
        $extra = round(-(float) $ePayment->sum('amount') - $duty, 2);

        if ($ePayment->count() !== 1 || $duty <= 0 || $extra <= 0) {
            return $asStored;
        }

        return ['items' => $others->values(), 'incomeTax' => $extra, 'ePayment' => $ePayment->first()];
    }

    /**
     * Saves without working anything out. The locked row is not sent by the form, so it is put back as it was saved.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  mixed  $ePayment  the saved row the form showed locked, if any
     * @return array{rows: array<int, array<string, mixed>>, incomeTax: float}
     */
    private function asSaved(array $rows, float $incomeTax, ?ChevronBill $bill, mixed $ePayment): array
    {
        if (! $ePayment) {
            return ['rows' => $rows, 'incomeTax' => $incomeTax];
        }

        $rows = array_values($rows);
        [$duty, $after] = $this->duty($rows);

        // Without its Customs Duty row the saved row has nothing to stand for, and the figure is an ordinary deduction.
        if ($duty <= 0) {
            return ['rows' => $rows, 'incomeTax' => $incomeTax];
        }

        array_splice($rows, $after, 0, [[
            'expense_category_id' => $ePayment->expense_category_id,
            'expense_head_id'     => $ePayment->expense_head_id,
            'note'                => $ePayment->note,
            'amount'              => (float) $ePayment->amount,
        ]]);

        return ['rows' => $rows, 'incomeTax' => (float) $bill->income_tax_cnf_com];
    }

    /**
     * The Customs Duty of the rows, and the position just after its last row.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: float, 1: int}
     */
    private function duty(array $rows): array
    {
        $headId = ChevronExpenseHead::customsDutyId();
        $dutyRows = $headId ? array_filter($rows, fn (array $row) => (int) ($row['expense_head_id'] ?? 0) === $headId) : [];

        if ($dutyRows === []) {
            return [0.0, 0];
        }

        return [
            round(array_sum(array_map(fn (array $row) => (float) ($row['amount'] ?? 0), $dutyRows)), 2),
            array_key_last($dutyRows) + 1,
        ];
    }
}
