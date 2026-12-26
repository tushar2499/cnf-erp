<?php

namespace App\Services\Chevron\BillDetails;

/**
 * Finds the database bill a file block belongs to, and says whether the block can be written
 * (context/plans/046, sections 4.1 and 5).
 *
 * The saved amount of a statement bill is NET. A file shows the lines (gross), so
 * `lines total - advance - saved amount` is the deduction (tax, VDS, TDS). A block is Ready when the lines
 * add up to the file total and that deduction is not below zero and not over 35 percent of the lines.
 */
final class BillDetailMatcher
{
    /** The most the lines may differ from the total written in the file. */
    public const LINES_TOLERANCE = 0.50;

    /** The deduction may not be below this (rounding only). */
    public const DEDUCTION_FLOOR = -0.01;

    /** The deduction may not be over this share of the lines total. */
    public const DEDUCTION_LIMIT = 0.35;

    /** A deduction this close to zero means the file explains the saved amount to the paisa. */
    public const EXACT_TOLERANCE = 0.01;

    /**
     * @param  array<string, list<BillDetailBillCandidate>>  $index  Database bills by `year|serial`.
     */
    public function match(BillDetailBlock $block, array $index): BillDetailMatch
    {
        if (! $block->hasTable || $block->lines === []) {
            return new BillDetailMatch($block, BillDetailStatus::NoParticularTable, null, null, BillDetailStatus::NoParticularTable->reason());
        }

        $candidates = $this->candidatesOf($block, $index[$block->key()] ?? []);

        if ($candidates === []) {
            return new BillDetailMatch($block, BillDetailStatus::NoDbBill, null, null, BillDetailStatus::NoDbBill->reason());
        }

        if (count($candidates) > 1) {
            $fitting = array_values(array_filter($candidates, fn (BillDetailBillCandidate $bill) => $this->deductionFits($block, $bill)));
            // A bill the file explains to the paisa wins over a partial bill (`_PB`) that only fits the range.
            $exact = array_values(array_filter($fitting, fn (BillDetailBillCandidate $bill) => abs($this->deductionOf($block, $bill)) <= self::EXACT_TOLERANCE));
            $candidates = count($exact) === 1 ? $exact : $fitting;

            // No candidate is clearly the one: the bill whose saved amount the file is nearest to (context/plans/078).
            if (count($candidates) !== 1) {
                $candidates = $candidates !== [] ? $candidates : $this->candidatesOf($block, $index[$block->key()]);
                usort($candidates, fn (BillDetailBillCandidate $a, BillDetailBillCandidate $b) => [abs($this->deductionOf($block, $a)), $a->id] <=> [abs($this->deductionOf($block, $b)), $b->id]);
            }
        }

        return $this->judge($block, $candidates[0]);
    }

    /**
     * The same judgement against one bill that was found in another way.
     */
    public function against(BillDetailBlock $block, BillDetailBillCandidate $bill): BillDetailMatch
    {
        return $this->judge($block, $bill);
    }

    /**
     * When one bill is given by several files, only a Ready block can be written. Copies with the same amounts
     * count once (the first file is kept; a different spelling of a line name does not make a different file).
     * Of files with different amounts, one which explains the saved amount to the paisa wins (a cancelled draft with
     * fewer lines only fits the 0 to 35 percent range); else the one nearest the saved amount, then the newest
     * (context/plans/078). A copy or a file that another file replaces is not a problem.
     *
     * @param  list<BillDetailMatch>  $matches
     * @return list<BillDetailMatch>
     */
    public function markDuplicates(array $matches): array
    {
        $byBill = [];
        foreach ($matches as $position => $match) {
            if ($match->status->isReady() && $match->bill !== null) {
                $byBill[$match->bill->id][] = $position;
            }
        }

        foreach ($byBill as $positions) {
            if (count($positions) < 2) {
                continue;
            }

            $first = $matches[$positions[0]];
            $signature = $this->signature($first->block);
            $same = array_filter($positions, fn (int $p) => $this->signature($matches[$p]->block) === $signature);

            if (count($same) === count($positions)) {
                foreach (array_slice($positions, 1) as $p) {
                    $matches[$p] = $matches[$p]->withStatus(BillDetailStatus::SameAsOtherFile, 'Same amounts as '.$first->block->file.'. That file is used.');
                }

                continue;
            }

            $winner = $this->exactWinner($matches, $positions);
            if ($winner !== null) {
                foreach (array_diff($positions, [$winner]) as $p) {
                    $sameLines = $this->signature($matches[$p]->block) === $this->signature($matches[$winner]->block);
                    $matches[$p] = $sameLines
                        ? $matches[$p]->withStatus(BillDetailStatus::SameAsOtherFile, 'Same amounts as '.$matches[$winner]->block->file.'. That file is used.')
                        : $matches[$p]->withStatus(BillDetailStatus::OtherFileUsed, 'Another file explains this bill to the paisa: '.$matches[$winner]->block->file.'. This file is left out.');
                }

                continue;
            }

            $matches = $this->keepNearest($matches, $positions);
        }

        return $matches;
    }

    /**
     * One block for each bill among all blocks whose lines can be written, so that the upload never gets a bill twice.
     * A Ready block wins; else the one nearest the saved amount, then the newest.
     *
     * @param  list<BillDetailMatch>  $matches
     * @return list<BillDetailMatch>
     */
    public function onePerBill(array $matches): array
    {
        $byBill = [];
        foreach ($matches as $position => $match) {
            if ($match->status->hasLinesToWrite() && $match->bill !== null) {
                $byBill[$match->bill->id][] = $position;
            }
        }

        foreach ($byBill as $positions) {
            if (count($positions) > 1) {
                $matches = $this->keepNearest($matches, $positions);
            }
        }

        return $matches;
    }

    /**
     * @param  list<BillDetailMatch>  $matches
     * @param  list<int>  $positions  Blocks of one bill.
     * @return list<BillDetailMatch>
     */
    private function keepNearest(array $matches, array $positions): array
    {
        $rank = fn (int $p): array => [
            $matches[$p]->status->isReady() ? 0 : 1,
            abs($matches[$p]->deduction ?? PHP_FLOAT_MAX),
        ];
        usort($positions, fn (int $a, int $b) => ($rank($a) <=> $rank($b))
            ?: (($matches[$b]->block->header?->billDate ?? '') <=> ($matches[$a]->block->header?->billDate ?? ''))
            ?: ($a <=> $b));

        $winner = array_shift($positions);
        foreach ($positions as $p) {
            $block = $matches[$p]->block;
            $matches[$p] = $this->signature($block) === $this->signature($matches[$winner]->block)
                ? $matches[$p]->withStatus(BillDetailStatus::SameAsOtherFile, 'Same amounts as '.$matches[$winner]->block->file.'. That file is used.')
                : $matches[$p]->withStatus(BillDetailStatus::OtherFileUsed, 'This file ('.number_format($block->linesTotal(), 2, '.', '').$this->nameHint($block).') is left out. Nearer the saved amount: '.$matches[$winner]->block->file.'.');
        }

        return $matches;
    }

    /**
     * The one file that explains the saved amount to the paisa, when the other files do not. Several files with
     * those same lines count as one (the first of them wins).
     *
     * @param  list<BillDetailMatch>  $matches
     * @param  list<int>  $positions
     */
    private function exactWinner(array $matches, array $positions): ?int
    {
        $exact = array_values(array_filter($positions, fn (int $p) => abs($matches[$p]->deduction ?? 1.0) <= self::EXACT_TOLERANCE));
        if ($exact === []) {
            return null;
        }

        $signature = $this->signature($matches[$exact[0]]->block);
        foreach ($exact as $p) {
            if ($this->signature($matches[$p]->block) !== $signature) {
                return null;
            }
        }

        return $exact[0];
    }

    /**
     * @param  list<BillDetailBillCandidate>  $candidates
     * @return list<BillDetailBillCandidate>
     */
    private function candidatesOf(BillDetailBlock $block, array $candidates): array
    {
        if ($block->type !== null) {
            $candidates = array_values(array_filter(
                $candidates,
                fn (BillDetailBillCandidate $bill) => $bill->isTransport() === ($block->type === BillDetailBlock::TYPE_TRANSPORT),
            ));
        }

        if (count($candidates) > 1 && $block->suffix !== '') {
            $suffixed = array_values(array_filter(
                $candidates,
                fn (BillDetailBillCandidate $bill) => str_ends_with(strtoupper($bill->billNo), strtoupper($block->suffix)),
            ));
            $candidates = $suffixed !== [] ? $suffixed : $candidates;
        }

        return $candidates;
    }

    private function judge(BillDetailBlock $block, BillDetailBillCandidate $bill): BillDetailMatch
    {
        $lines = $block->linesTotal();
        $deduction = $this->deductionOf($block, $bill);

        if ($block->fileTotal !== null && abs($lines - $block->fileTotal) > self::LINES_TOLERANCE) {
            $note = sprintf('Lines %s, file total %s.', number_format($lines, 2, '.', ''), number_format($block->fileTotal, 2, '.', ''));

            return new BillDetailMatch($block, BillDetailStatus::LinesNeTotal, $bill, $deduction, $note);
        }

        if ($deduction > self::EXACT_TOLERANCE && abs($bill->net) <= self::EXACT_TOLERANCE) {
            $note = sprintf('The statement saved 0.00, but the file shows %s after the advance.', number_format($deduction, 2, '.', ''));

            return new BillDetailMatch($block, BillDetailStatus::DeductionTooBig, $bill, $deduction, $note);
        }

        if ($deduction < self::DEDUCTION_FLOOR) {
            $note = sprintf('Saved %s, file shows %s after the advance.', number_format($bill->net, 2, '.', ''), number_format($lines - ($block->advance ?? 0.0), 2, '.', ''));
            if (abs($bill->net - $lines) <= 0.01 && ($block->advance ?? 0.0) > 0) {
                $note .= ' The saved amount equals the lines, so the statement did not take the advance off.';
            }

            return new BillDetailMatch($block, BillDetailStatus::NetAboveFile, $bill, $deduction, $note);
        }

        if ($deduction > $this->limitOf($block) * max($lines, 1.0)) {
            $note = sprintf('Gap %s is over %d%% of the lines.', number_format($deduction, 2, '.', ''), $this->limitOf($block) * 100);

            return new BillDetailMatch($block, BillDetailStatus::DeductionTooBig, $bill, $deduction, $note);
        }

        return new BillDetailMatch($block, BillDetailStatus::Ready, $bill, $deduction, '');
    }

    private function deductionFits(BillDetailBlock $block, BillDetailBillCandidate $bill): bool
    {
        $deduction = $this->deductionOf($block, $bill);

        return $deduction >= self::DEDUCTION_FLOOR && $deduction <= $this->limitOf($block) * max($block->linesTotal(), 1.0);
    }

    private function limitOf(BillDetailBlock $block): float
    {
        return $block->deductionLimit ?? self::DEDUCTION_LIMIT;
    }

    private function deductionOf(BillDetailBlock $block, BillDetailBillCandidate $bill): float
    {
        $left = round($block->linesTotal() - ($block->advance ?? 0.0), 2);

        // The customer gave more than the bill, so the statement saved 0.00. The rest stays in the customer's advance.
        if ($left < 0 && abs($bill->net) <= self::EXACT_TOLERANCE && $block->advanceType() === BillDetailAdvanceReceipts::TYPE_ADVANCE) {
            return 0.0;
        }

        return round($left - $bill->net, 2);
    }

    private function signature(BillDetailBlock $block): string
    {
        return $block->amountsKey();
    }

    private function nameHint(BillDetailBlock $block): string
    {
        $number = $block->otherNumberInFileName();

        return $number === null ? '' : ', file name says '.$number;
    }
}
