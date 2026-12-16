<?php

namespace App\Services\Chevron\BillDetails;

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Dhaka Ice Cream bills (sheet DICIL, in a few files DHAKA ICE or ICEcream). The bill is in the left half of the sheet
 * (columns A to H); the right half (I to O) is an unused TRANSPORT form and is never read.
 *
 * A bill starts at the cell "375/DICIL/CTG/2026" in column A (sometimes after "BILL NO:", sometimes ending in "/D" for
 * a demurrage bill). A sheet usually holds two of them one under the other with the same number: a detail form on top
 * (OTHER'S COST, DEMURRAGE BILL...) and, below it, the "C&F BILL" whose OTHER'S COST line is the total of the detail
 * form. The C&F bill is the bill in the database, so when a sheet has one, the detail form is left out. A sheet with
 * only a detail form (a demurrage bill) keeps it.
 *
 * Lines are in column A with the amount in the column headed TAKA (H), up to "TAKA IN WORD". "TOTAL TK." has its number in
 * column H. The advance has no label that can be trusted: it is the number in column H between TOTAL TK. and BALANCE TK.
 */
final class DhakaIceCreamBillDetailReader extends BillDetailReader
{
    private const DEFAULT_AMOUNT_COLUMN = 8;

    /** The suffix the statement uses for a bill that the file writes with this one. */
    private const SUFFIX_ALIASES = ['D' => 'PB'];

    public function sheetPattern(): string
    {
        return '/^(DICIL|DHAKA ICE|ICEcream)$/i';
    }

    public function read(Worksheet $sheet, string $file): array
    {
        $lastRow = $this->lastRow($sheet);

        $starts = [];
        for ($row = 1; $row <= $lastRow; $row++) {
            $text = $this->text($sheet, 1, $row);
            if ($text !== null && preg_match('#^(?:BILL NO\s*:?\s*)?(\d{1,6})\s*/\s*DICIL\s*/\s*(?:CTG|DK|DHK)\s*/\s*(20\d\d)(?:\s*/\s*([A-Z]+))?#i', $text, $found)) {
                $suffix = strtoupper($found[3] ?? '');
                $starts[] = [$row, $found[2], $this->branchSerial($text, (int) $found[1]), self::SUFFIX_ALIASES[$suffix] ?? $suffix];
            }
        }

        $blocks = [];
        foreach ($starts as $position => [$first, $year, $serial, $suffix]) {
            $last = isset($starts[$position + 1]) ? $starts[$position + 1][0] - 1 : $lastRow;
            $blocks[] = $this->block($sheet, $file, $first, $last, $year, $serial, $suffix);
        }

        return $this->withoutDetailForms($blocks);
    }

    /**
     * A block without a title is a detail form when the sheet has a "C&F BILL" of the same number.
     *
     * @param  list<BillDetailBlock>  $blocks
     * @return list<BillDetailBlock>
     */
    private function withoutDetailForms(array $blocks): array
    {
        $cnf = [];
        foreach ($blocks as $block) {
            if ($block->type === BillDetailBlock::TYPE_CNF) {
                $cnf[$block->key().'|'.$block->suffix] = true;
            }
        }

        return array_values(array_filter(
            $blocks,
            fn (BillDetailBlock $block) => $block->type === BillDetailBlock::TYPE_CNF || ! isset($cnf[$block->key().'|'.$block->suffix]),
        ));
    }

    private function block(Worksheet $sheet, string $file, int $first, int $last, string $year, int $serial, string $suffix): BillDetailBlock
    {
        $type = $this->typeAbove($sheet, $first);

        $header = null;
        for ($row = $first; $row <= $last; $row++) {
            $text = $this->text($sheet, 1, $row);
            if ($text !== null && preg_match('/^PARTICULARS?$/i', $text)) {
                $header = $row;
                break;
            }
        }

        if ($header === null) {
            return new BillDetailBlock($file, $sheet->getTitle(), $first, $year, $serial, $suffix, $type, false, [], null, null);
        }

        $amountColumn = self::DEFAULT_AMOUNT_COLUMN;
        for ($column = 2; $column <= 14; $column++) {
            if (strcasecmp((string) $this->text($sheet, $column, $header), 'TAKA') === 0) {
                $amountColumn = $column;
                break;
            }
        }

        $end = $last + 1;
        for ($row = $header + 1; $row <= $last; $row++) {
            $text = $this->text($sheet, 1, $row);
            if ($text !== null && preg_match('/TAKA IN WORD/i', $text)) {
                $end = $row;
                break;
            }
        }

        $lines = [];
        for ($row = $header + 1; $row < $end; $row++) {
            $label = $this->text($sheet, 1, $row);
            $amount = $this->amount($sheet, $amountColumn, $row);
            if ($label === null || $amount === null || abs($amount) < 0.005) {
                continue;
            }
            if (preg_match('/^(TOTAL|GRAND TOTAL)/i', $label)) {
                continue;
            }
            $lines[] = new BillDetailLine($label, round($amount, 2));
        }

        [$fileTotal, $advance] = $this->totals($sheet, $end, $last, $amountColumn);

        return new BillDetailBlock($file, $sheet->getTitle(), $first, $year, $serial, $suffix, $type, true, $lines, $fileTotal, $advance);
    }

    /**
     * The total written in the file and the advance, both from the left half of the sheet.
     *
     * @return array{0: float|null, 1: float|null}
     */
    private function totals(Worksheet $sheet, int $from, int $last, int $amountColumn): array
    {
        $totalRow = null;
        $fileTotal = null;
        for ($row = $from; $row <= min($last, $from + 3); $row++) {
            for ($column = 1; $column <= $amountColumn; $column++) {
                $text = $this->text($sheet, $column, $row);
                if ($text !== null && preg_match('/^TOTAL TK\.?$/i', $text)) {
                    $totalRow = $row;
                    $fileTotal = $this->amount($sheet, $amountColumn, $row);

                    break 2;
                }
            }
        }

        if ($totalRow === null) {
            return [null, null];
        }

        $balanceRow = $totalRow + 4;
        for ($row = $totalRow + 1; $row <= min($last, $totalRow + 4); $row++) {
            for ($column = 1; $column <= $amountColumn; $column++) {
                $text = $this->text($sheet, $column, $row);
                if ($text !== null && preg_match('/^BALANCE/i', $text)) {
                    $balanceRow = $row;

                    break 2;
                }
            }
        }

        $advance = null;
        for ($row = $totalRow + 1; $row < $balanceRow; $row++) {
            $number = $this->amount($sheet, $amountColumn, $row);
            if ($number !== null && abs($number) >= 0.005) {
                $advance = round($number, 2);

                break;
            }
        }

        return [$fileTotal === null ? null : round($fileTotal, 2), $advance];
    }
}
