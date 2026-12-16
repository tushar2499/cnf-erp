<?php

namespace App\Services\Chevron\BillDetails;

/**
 * One bill found in a bill file. A sheet can hold several (a C&F bill and a Transport bill, for example).
 */
final readonly class BillDetailBlock
{
    public const TYPE_CNF = 'C&F';

    public const TYPE_TRANSPORT = 'Transport';

    /**
     * @param  list<BillDetailLine>  $lines  Only the lines that have an amount.
     * @param  string|null  $type  C&F or Transport, from the block title; null when the file has none.
     * @param  float|null  $deductionLimit  The most the deduction may be, as a share of the lines, for a layout whose own form
     *                                      deducts a lot (null: the matcher's 35 percent).
     * @param  string|null  $party  The letters in the bill number that name the company (`PLTL`, `EPL`), set by the export.
     * @param  string|null  $partyName  The customer name the file shows near the bill number, set by the export.
     * @param  BillDetailHeader|null  $header  Job, date and papers of the bill, set by the export.
     * @param  bool  $dutyPaidByCustomer  The form says the customer paid its advance row to customs itself.
     */
    public function __construct(
        public string $file,
        public string $sheet,
        public int $row,
        public string $year,
        public int $serial,
        public string $suffix,
        public ?string $type,
        public bool $hasTable,
        public array $lines,
        public ?float $fileTotal,
        public ?float $advance,
        public ?float $deductionLimit = null,
        public ?string $party = null,
        public ?string $partyName = null,
        public ?BillDetailHeader $header = null,
        public bool $dutyPaidByCustomer = false,
    ) {}

    /**
     * The same block with what the file says about its company: the letters in the bill number and the customer name
     * written near it.
     */
    public function withParty(?string $party, ?string $partyName = null): self
    {
        return new self($this->file, $this->sheet, $this->row, $this->year, $this->serial, $this->suffix, $this->type, $this->hasTable, $this->lines, $this->fileTotal, $this->advance, $this->deductionLimit, $party, $partyName, $this->header, $this->dutyPaidByCustomer);
    }

    /**
     * The same block with the job, date and papers written above its lines.
     */
    public function withHeader(BillDetailHeader $header): self
    {
        return new self($this->file, $this->sheet, $this->row, $this->year, $this->serial, $this->suffix, $this->type, $this->hasTable, $this->lines, $this->fileTotal, $this->advance, $this->deductionLimit, $this->party, $this->partyName, $header, $this->dutyPaidByCustomer);
    }

    /**
     * This block with the lines, total and advance of another block of the same file added to it.
     */
    public function joinedWith(self $other): self
    {
        return new self(
            $this->file, $this->sheet, $this->row, $this->year, $this->serial, $this->suffix, $this->type, $this->hasTable,
            [...$this->lines, ...$other->lines],
            round(($this->fileTotal ?? $this->linesTotal()) + ($other->fileTotal ?? $other->linesTotal()), 2),
            $this->advance === null && $other->advance === null ? null : round(($this->advance ?? 0.0) + ($other->advance ?? 0.0), 2),
            $this->deductionLimit, $this->party, $this->partyName, $this->header, $this->dutyPaidByCustomer || $other->dutyPaidByCustomer,
        );
    }

    /**
     * What a block pays: its amounts, in any order, and its advance. The wording of a line is left out, because a
     * copy of a file often spells one line a little differently.
     */
    public function amountsKey(): string
    {
        $amounts = array_map(fn (BillDetailLine $line) => number_format($line->amount, 2, '.', ''), $this->lines);
        sort($amounts);

        return implode('|', $amounts).'|'.number_format($this->advance ?? 0.0, 2, '.', '');
    }

    /**
     * The number at the start of the file name when it is not the bill number written inside the file (a file copied
     * from another bill and not renamed, or the other way round), else null.
     */
    public function otherNumberInFileName(): ?int
    {
        if (preg_match('/^\s*(\d+(?:\s*[-_]\s*\d+)*)/', basename($this->file), $name) !== 1) {
            return null;
        }

        $numbers = array_map('intval', preg_split('/\s*[-_]\s*/', $name[1]));

        return in_array($this->serial % 100000, $numbers, true) ? null : $numbers[0];
    }

    /**
     * What the advance row of the file is (decision D16): `ADVANCE`, `DUTY`, or empty without an advance.
     */
    public function advanceType(): string
    {
        if (($this->advance ?? 0.0) <= 0) {
            return '';
        }

        return $this->dutyPaidByCustomer ? BillDetailAdvanceReceipts::TYPE_DUTY : BillDetailAdvanceReceipts::TYPE_ADVANCE;
    }

    public function linesTotal(): float
    {
        return round(array_sum(array_map(fn (BillDetailLine $line) => $line->amount, $this->lines)), 2);
    }

    /**
     * The key shared with the database side: year and serial without leading zeros.
     */
    public function key(): string
    {
        return $this->year.'|'.$this->serial;
    }

    /**
     * The bill number as the statement writes it, for a block that has no database bill.
     */
    public function billNo(): string
    {
        return sprintf('%s/%06d', $this->year, $this->serial);
    }

    public function source(): string
    {
        return $this->sheet.'!A'.$this->row;
    }
}
