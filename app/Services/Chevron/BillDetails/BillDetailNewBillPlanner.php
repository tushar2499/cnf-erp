<?php

namespace App\Services\Chevron\BillDetails;

use Illuminate\Support\Facades\DB;

/**
 * Decides which of the blocks that met no database bill are really new bills, and under which number
 * (context/plans/046, phase 5). It reads the database and never writes.
 *
 * A block is not a new bill when its amount is already inside another bill of the same file, when its number is
 * taken, when its lines do not add up, or when two files give it different amounts.
 *
 * Phase 8: a number that another customer has gets `_PB` at the end; a date that is missing, after today or of the wrong
 * year is replaced by a likely one; of several files the one named with the bill number only is used. Each is in the note.
 */
final class BillDetailNewBillPlanner
{
    /** The end the statement gives a second bill of the same number. */
    private const SECOND_BILL = '_PB';

    /** The customs bill of a British American Tobacco bill, in a file such as `1017 -C.xls`. */
    private const CUSTOMS_BILL = '_PB1';

    private const CUSTOMS_FILE = '#^British American Tobacco/.*/\d+\s*-\s*C(?:-USER)?\.xls[xm]?$#i';

    /** @var array<string, array<int, string>> The dates of the bills, by series (`2026|CTG`) and number. */
    private array $dates = [];

    public function __construct(private readonly BillDetailJobFinder $jobs) {}

    /**
     * @param  list<BillDetailMatch>  $matches  Every block of the export.
     * @return list<BillDetailNewBill>
     */
    public function plan(array $matches): array
    {
        $lacking = array_values(array_filter($matches, fn (BillDetailMatch $match) => $match->status === BillDetailStatus::NoDbBill));
        if ($lacking === []) {
            return [];
        }

        $bigger = [];
        $serials = [];
        foreach ($matches as $match) {
            $serials[$match->block->file][$match->block->serial % 100000] = true;
            if ($match->status === BillDetailStatus::NetAboveFile && $match->bill !== null) {
                $bigger[$match->block->file][] = $match;
            }
        }

        $newCnf = [];
        foreach ($lacking as $match) {
            if ($this->typeOf($match->block) === BillDetailBlock::TYPE_CNF) {
                $newCnf[$match->block->key()] = true;
            }
        }

        $taken = $this->takenNumbers();
        $this->dates = $this->knownDates($matches);

        return $this->markCopies(array_map(
            fn (BillDetailMatch $match) => $this->newBill($match, $taken[$match->block->key()] ?? [], isset($newCnf[$match->block->key()]), $bigger[$match->block->file] ?? [], $serials[$match->block->file]),
            $lacking,
        ));
    }

    /**
     * @param  list<array{bill_no: string, transport: bool, customer: string}>  $holders  The database bills with this year and serial.
     * @param  bool  $cnfIsNew  Whether the files have a new C&F bill with this number.
     * @param  list<BillDetailMatch>  $bigger  The bills of the same file that the statement saved above their own lines.
     * @param  array<int, true>  $serials  The numbers of all bills in the same file.
     */
    private function newBill(BillDetailMatch $match, array $holders, bool $cnfIsNew, array $bigger, array $serials): BillDetailNewBill
    {
        $block = $match->block;
        $type = $this->typeOf($block);
        $customer = $match->customerName();
        $numbers = array_map(fn (array $holder) => strtoupper($holder['bill_no']), $holders);
        [$billNo, $free] = $this->numberFor($block, $type, $customer, $holders, $cnfIsNew, $numbers);

        $header = $block->header ?? new BillDetailHeader;
        $job = $this->jobs->find($header->jobNo, $billNo, $customer, $header->beNo, $header->blNo);

        [$billDate, $dateNote] = $this->dateOf($block, $header->billDate);

        $make = fn (BillDetailStatus $status, string $note): BillDetailNewBill => new BillDetailNewBill(
            block: $block,
            status: $status,
            billNo: $billNo,
            customer: $customer,
            billType: $type,
            branch: $block->serial >= 100000 && $block->serial < 200000 ? 'DK' : 'CTG',
            jobNo: $job['job']['job_no'] ?? '',
            note: $note,
            billDate: $billDate,
        );

        foreach ($bigger as $other) {
            if (($block->type ?? '') !== ($other->block->type ?? '')) {
                return $make(BillDetailStatus::InOtherBill, sprintf(
                    'The statement saved %s as %s, more than the %s of its own lines, so this %s amount looks already billed there.',
                    $other->bill->billNo, number_format($other->bill->net, 2, '.', ''), number_format($other->block->linesTotal(), 2, '.', ''), $type,
                ));
            }
        }

        if (! $free) {
            return $make(BillDetailStatus::NumberTaken, 'The database has this number: '.implode(', ', array_map(
                fn (array $holder) => $holder['bill_no'].' ('.($holder['transport'] ? BillDetailBlock::TYPE_TRANSPORT : BillDetailBlock::TYPE_CNF).', '.$holder['customer'].')', $holders,
            )).'.');
        }

        // A file is often named after its C&F bill only, while its Transport bill has the next number.
        $nameNumber = $block->otherNumberInFileName();
        if ($nameNumber !== null && ! isset($serials[$nameNumber])) {
            return $make(BillDetailStatus::FileNameDiffers, 'The file name says '.$nameNumber.' but the bill inside has the number '.($block->serial % 100000).'.');
        }

        $notes = [];
        // The lines are saved as they are read (context/plans/078).
        if ($block->fileTotal !== null && abs($block->linesTotal() - $block->fileTotal) > BillDetailMatcher::LINES_TOLERANCE) {
            $notes[] = sprintf('Lines %s, file total %s.', number_format($block->linesTotal(), 2, '.', ''), number_format($block->fileTotal, 2, '.', ''));
        }
        if ($customer === '') {
            $notes[] = 'No customer was found.';
        }
        if ($job['job'] === null) {
            $missing = $this->jobs->missingJob($header->jobNo, $billNo, $customer);
            $notes[] = $missing !== null ? 'The ERP has no job '.$missing.'. The import registers it from this bill.' : $job['message'];
        }
        if ($dateNote !== '') {
            $notes[] = $dateNote;
        }
        if ($billNo !== $block->billNo() && $holders !== [] && ! $this->sameCustomer($holders, $customer)) {
            $notes[] = 'The number '.$holders[0]['bill_no'].' belongs to '.$holders[0]['customer'].', so this bill is saved as '.$billNo.'.';
        }
        if (($block->advance ?? 0.0) > $block->linesTotal() && $block->advanceType() === BillDetailAdvanceReceipts::TYPE_ADVANCE) {
            $notes[] = 'The advance is '.number_format($block->advance - $block->linesTotal(), 2, '.', '').' more than the bill. The rest stays in the customer\'s advance balance.';
        }

        return $make(BillDetailStatus::NewBill, implode(' ', $notes));
    }

    /**
     * The number of the new bill and whether the database still has it free. A Transport bill often has the number of
     * its C&F bill; the statement then saves it with `_PB` at the end, and so does this.
     *
     * @param  list<array{bill_no: string, transport: bool, customer: string}>  $holders
     * @param  list<string>  $numbers
     * @return array{0: string, 1: bool}
     */
    private function numberFor(BillDetailBlock $block, string $type, string $customer, array $holders, bool $cnfIsNew, array $numbers): array
    {
        // The bills of 2025 have three digits in the database.
        $plain = $block->year === '2025' && $block->serial < 1000 ? sprintf('%s/%03d', $block->year, $block->serial) : $block->billNo();
        $own = array_filter($holders, fn (array $holder) => BillDetailJobFinder::normal($holder['customer']) !== BillDetailJobFinder::normal($customer)) === [];

        // Two customers got the same number. The database keeps a number once, so the second bill gets an end.
        if ($holders !== [] && $customer !== '' && ! $this->sameCustomer($holders, $customer)) {
            $first = preg_replace('/_.*$/', '', $holders[0]['bill_no']);
            $ends = array_values(array_filter([self::SECOND_BILL, '_PB1', '_PB2', '_PB3'], fn (string $end) => ! in_array(strtoupper($first.$end), $numbers, true)));
            // When the C&F bill of this number is new as well, it takes the first free end and the Transport bill the next.
            $end = $ends[$type === BillDetailBlock::TYPE_TRANSPORT && $cnfIsNew ? 1 : 0] ?? null;
            if ($end !== null) {
                return [$first.$end, true];
            }
        }

        if ($type === BillDetailBlock::TYPE_TRANSPORT && ($holders !== [] || $cnfIsNew)) {
            $first = $plain;
            foreach ($holders as $holder) {
                if (! str_contains($holder['bill_no'], '_')) {
                    $first = $holder['bill_no'];
                }
            }
            $billNo = $first.self::SECOND_BILL;
            $hasTransport = array_filter($holders, fn (array $holder) => $holder['transport']) !== [];

            return [$billNo, $own && ! $hasTransport && ! in_array(strtoupper($billNo), $numbers, true)];
        }

        // A C&F bill may share its number only with its own Transport bill that already has an end of its own.
        $shared = array_filter($holders, fn (array $holder) => ! $holder['transport'] || ! str_contains($holder['bill_no'], '_'));

        return [$plain, $own && $shared === []];
    }

    /**
     * Two files for one new bill: the same amounts count once, of different amounts the newest file is used.
     *
     * @param  list<BillDetailNewBill>  $bills
     * @return list<BillDetailNewBill>
     */
    private function markCopies(array $bills): array
    {
        $byNumber = [];
        foreach ($bills as $position => $bill) {
            if ($bill->status === BillDetailStatus::NewBill) {
                $byNumber[strtoupper($bill->billNo)][] = $position;
            }
        }

        foreach ($byNumber as $positions) {
            if (count($positions) < 2) {
                continue;
            }

            [$bills, $positions] = $this->pickFile($bills, $positions);
            if (count($positions) < 2) {
                continue;
            }

            // Of files that differ, the newest is the bill; of copies, the first (context/plans/078).
            $same = count(array_unique(array_map(fn (int $position) => $bills[$position]->block->amountsKey(), $positions))) === 1;
            if (! $same) {
                usort($positions, fn (int $a, int $b) => ($bills[$b]->billDate <=> $bills[$a]->billDate) ?: ($a <=> $b));
            }
            $winner = array_shift($positions);

            foreach ($positions as $position) {
                $bills[$position] = $same
                    ? $bills[$position]->withStatus(BillDetailStatus::SameAsOtherFile, 'Same amounts as '.$bills[$winner]->block->file.'. That file is used.')
                    : $bills[$position]->withStatus(BillDetailStatus::OtherFileUsed, 'A newer file is used: '.$bills[$winner]->block->file.' ('.number_format($bills[$winner]->block->linesTotal(), 2, '.', '').').');
            }
        }

        return $bills;
    }

    /**
     * Of several files with one number: the customs file of British American Tobacco is a bill of its own, and the one
     * file named with nothing but the number wins over files such as `1100-USER.xls`.
     *
     * @param  list<BillDetailNewBill>  $bills
     * @param  list<int>  $positions
     * @return array{0: list<BillDetailNewBill>, 1: list<int>} The bills, and the positions that still share the number.
     */
    private function pickFile(array $bills, array $positions): array
    {
        $customs = array_values(array_filter($positions, fn (int $position) => preg_match(self::CUSTOMS_FILE, $bills[$position]->block->file) === 1));
        if (count($customs) === 1 && ! str_contains($bills[$customs[0]]->billNo, '_')) {
            $bills[$customs[0]] = $bills[$customs[0]]->withBillNo($bills[$customs[0]]->billNo.self::CUSTOMS_BILL);
            $positions = array_values(array_diff($positions, $customs));
        }

        $plain = array_values(array_filter($positions, fn (int $position) => preg_match('/^\d+\.xls[xm]?$/i', basename($bills[$position]->block->file)) === 1));
        $same = count(array_unique(array_map(fn (int $position) => $bills[$position]->block->amountsKey(), $positions))) === 1;
        if (count($positions) > 1 && count($plain) === 1 && ! $same) {
            foreach (array_diff($positions, $plain) as $position) {
                $bills[$position] = $bills[$position]->withStatus(BillDetailStatus::OtherFileUsed, 'The file named with the bill number is used: '.$bills[$plain[0]]->block->file.'.');
            }
            $positions = $plain;
        }

        return [$bills, $positions];
    }

    /**
     * @param  list<array{bill_no: string, transport: bool, customer: string}>  $holders
     */
    private function sameCustomer(array $holders, string $customer): bool
    {
        return array_filter($holders, fn (array $holder) => BillDetailJobFinder::normal($holder['customer']) === BillDetailJobFinder::normal($customer)) !== [];
    }

    /**
     * The date of the bill. A date before the year of the number has a wrong year. A missing date or one after today is
     * replaced by the date of the bill with the nearest number, because the bills are numbered day by day.
     *
     * @return array{0: string, 1: string} The date, and a note when it is not the date in the file.
     */
    private function dateOf(BillDetailBlock $block, string $date): array
    {
        if ($this->isLikely($date, $block->year)) {
            return [$date, ''];
        }

        $fixed = $block->year.substr($date, 4);
        if ($date !== '' && $date < $block->year && $this->isLikely($fixed, $block->year)) {
            return [$fixed, 'The file says '.$date.'; the year of the bill number is used.'];
        }

        // A date of a later year is left as it is: the year of the number may be the wrong one.
        if ($date !== '' && $date <= now()->toDateString()) {
            return [$date, 'The date '.$date.' does not fit the bill number.'];
        }

        $near = $this->nearestDate($block);
        $why = $date === '' ? 'The file shows no bill date' : 'The file says '.$date.', which is after today';

        return $near === '' ? [$date, $why.'.'] : [$near, $why.'; the date of the bill with the nearest number is used.'];
    }

    private function isLikely(string $date, string $year): bool
    {
        return $date >= $year.'-01-01' && $date <= ((int) $year + 1).BillDetailNewBillRules::LAST_DATE_NEXT_YEAR && $date <= now()->toDateString();
    }

    private function nearestDate(BillDetailBlock $block): string
    {
        $dates = $this->dates[$this->seriesOf($block->year, $block->serial)] ?? [];
        $best = '';
        $distance = PHP_INT_MAX;
        foreach ($dates as $serial => $date) {
            if (abs($serial - $block->serial) < $distance) {
                $distance = abs($serial - $block->serial);
                $best = $date;
            }
        }

        return $best;
    }

    private function seriesOf(string $year, int $serial): string
    {
        return $year.'|'.intdiv($serial, 100000);
    }

    /**
     * The likely dates in the files, and the dates in the database, which win.
     *
     * @param  list<BillDetailMatch>  $matches
     * @return array<string, array<int, string>>
     */
    private function knownDates(array $matches): array
    {
        $dates = [];
        foreach ($matches as $match) {
            $date = $match->block->header?->billDate ?? '';
            if ($this->isLikely($date, $match->block->year)) {
                $dates[$this->seriesOf($match->block->year, $match->block->serial)][$match->block->serial] = $date;
            }
        }

        // The files number their bills as the statement does (context/plans/048).
        foreach (DB::table('chevron_bills')->whereNotNull('bill_date')->get([DB::raw('COALESCE(statement_bill_no, bill_no) as bill_no'), 'bill_date']) as $bill) {
            if (preg_match('#^(\d{4})/0*(\d+)$#', (string) $bill->bill_no, $part) === 1) {
                $dates[$this->seriesOf($part[1], (int) $part[2])][(int) $part[2]] = substr((string) $bill->bill_date, 0, 10);
            }
        }

        return $dates;
    }

    /** A form without a title (Beximco, Nevian, Syngenta) is a C&F bill. */
    private function typeOf(BillDetailBlock $block): string
    {
        return $block->type ?? BillDetailBlock::TYPE_CNF;
    }

    /**
     * Every bill number of the database, of all customers, by `year|serial`.
     *
     * @return array<string, list<array{bill_no: string, transport: bool, customer: string}>>
     */
    private function takenNumbers(): array
    {
        $taken = [];
        $bills = DB::table('chevron_bills as b')->leftJoin('chevron_customers as c', 'c.id', '=', 'b.customer_id')->orderBy('b.id')->get([DB::raw('COALESCE(b.statement_bill_no, b.bill_no) as bill_no'), 'b.bill_type', 'c.name as customer']);

        foreach ($bills as $bill) {
            if (preg_match('#^(\d{4})/0*(\d+)#', (string) $bill->bill_no, $part) === 1) {
                $taken[$part[1].'|'.$part[2]][] = [
                    'bill_no'   => (string) $bill->bill_no,
                    'transport' => $bill->bill_type === BillDetailBlock::TYPE_TRANSPORT,
                    'customer'  => (string) $bill->customer,
                ];
            }
        }

        return $taken;
    }
}
