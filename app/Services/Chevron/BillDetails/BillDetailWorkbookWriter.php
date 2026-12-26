<?php

namespace App\Services\Chevron\BillDetails;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Writes the bill details workbook (context/plans/046, section 4): Bills, Problems, NewBills, Items, Heads and a hidden Lists sheet.
 * Every sheet has a frozen header row and a filter. A status is words first; colour is added on top.
 */
final class BillDetailWorkbookWriter
{
    public const SHEET_BILLS = 'Bills';

    public const SHEET_PROBLEMS = 'Problems';

    public const SHEET_NEW_BILLS = 'NewBills';

    public const SHEET_ITEMS = 'Items';

    public const SHEET_HEADS = 'Heads';

    public const SHEET_LISTS = 'Lists';

    public const BILLS_HEADER = ['bill_no', 'customer', 'bill_type', 'source_file', 'source_block', 'lines_total', 'file_total', 'advance', 'statement_net', 'deduction', 'status', 'note', 'advance_type', 'prefix', 'branch', 'bill_date', 'job_in_file', 'job_no', 'goods', 'lc_no', 'be_no', 'be_date', 'bl_no', 'invoice_no', 'invoice_date'];

    public const SHEET_CUSTOMERS = 'Customers';

    public const CUSTOMERS_HEADER = ['customer_id', 'customer', 'erp_prefix', 'file_prefix', 'other_prefixes', 'files', 'bills', 'status'];

    public const PROBLEMS_HEADER = ['status', 'bill_no', 'customer', 'source_file', 'source_block', 'lines_total', 'statement_net', 'deduction', 'reason'];

    public const NEW_BILLS_HEADER = ['bill_no', 'customer', 'bill_type', 'branch', 'bill_date', 'job_in_file', 'job_no', 'lines_total', 'advance', 'net_amount', 'status', 'note', 'goods', 'lc_no', 'be_no', 'be_date', 'bl_no', 'invoice_no', 'invoice_date', 'source_file', 'source_block', 'advance_type'];

    public const ITEMS_HEADER = ['bill_no', 'line', 'particular', 'head_key', 'amount'];

    public const HEADS_HEADER = ['head_key', 'example_particular', 'head', 'category', 'head_exists', 'nearest_existing_head', 'rows'];

    private const MONEY = '#,##0.00';

    public function write(BillDetailExport $export, string $path): void
    {
        $book = new Spreadsheet;

        $this->bills($book->getActiveSheet(), $export);
        $this->problems($book->createSheet(), $export);
        $this->newBills($book->createSheet(), $export);
        $this->items($book->createSheet(), $export);
        $this->heads($book->createSheet(), $export);
        $this->lists($book->createSheet(), $export);
        $this->fill($book->createSheet(), self::SHEET_CUSTOMERS, self::CUSTOMERS_HEADER, array_map('array_values', $export->customers), [14, 45, 12, 12, 30, 8, 8, 16], []);

        $book->setActiveSheetIndex(0);

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }

        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();
    }

    private function bills(Worksheet $sheet, BillDetailExport $export): void
    {
        // A block without a database bill shows what happens to it, as on the NewBills sheet.
        $new = [];
        foreach ($export->newBills as $bill) {
            $new[spl_object_id($bill->block)] = $bill;
        }

        $rows = [];
        foreach ($export->matches as $match) {
            $block = $match->block;
            $bill = $new[spl_object_id($block)] ?? null;
            $rows[] = [
                $match->bill?->billNo ?? $bill?->billNo ?? $block->billNo(),
                $match->customerName(),
                $match->bill?->billType ?? $block->type ?? '',
                $block->file,
                $block->source(),
                $block->linesTotal(),
                $block->fileTotal,
                $block->advance,
                $match->bill?->net,
                $match->deduction,
                ($bill?->status ?? $match->status)->value,
                $bill !== null ? (trim($match->note.' '.$bill->note) ?: $bill->status->reason()) : $match->note,
                $block->advanceType(),
                ...$this->creationColumns($export, $match, $bill),
            ];
        }

        $this->fill($sheet, self::SHEET_BILLS, self::BILLS_HEADER, $rows, [26, 30, 12, 60, 16, 14, 14, 14, 14, 14, 22, 70, 14, 10, 8, 13, 20, 24, 40, 20, 18, 13, 22, 24, 13], [6, 7, 8, 9, 10]);
        $this->keepAsText($sheet, $rows, [17, 18, 19, 20, 21, 23, 24]);
        $this->colourStatus($sheet, 'K', count($rows));
    }

    /**
     * What the upload needs to create the bill where the database lacks it (context/plans/078).
     *
     * @return list<string>
     */
    private function creationColumns(BillDetailExport $export, BillDetailMatch $match, ?BillDetailNewBill $new): array
    {
        $header = $match->block->header ?? new BillDetailHeader;
        $facts = $export->billFacts[$match->bill?->id ?? 0] ?? ['bill_date' => '', 'job_no' => ''];
        $serial = $match->block->serial;

        return [
            (string) $match->block->party,
            $new?->branch ?? ($serial >= 100000 && $serial < 200000 ? 'DK' : 'CTG'),
            $new?->billDate ?? ($facts['bill_date'] ?: (string) $header->billDate),
            (string) $header->jobNo,
            $new?->jobNo ?? $facts['job_no'],
            (string) $header->goods,
            (string) $header->lcNo,
            (string) $header->beNo,
            (string) $header->beDate,
            (string) $header->blNo,
            (string) $header->invoiceNo,
            (string) $header->invoiceDate,
        ];
    }

    /**
     * Paper numbers are text: as a number, `0000134626010012` loses its zeros and `12E5` becomes 1,200,000.
     *
     * @param  list<list<mixed>>  $rows
     * @param  list<int>  $columns  Counted from 1.
     */
    private function keepAsText(Worksheet $sheet, array $rows, array $columns): void
    {
        foreach ($rows as $index => $row) {
            foreach ($columns as $column) {
                if ((string) $row[$column - 1] !== '') {
                    $sheet->setCellValueExplicit([$column, $index + 2], (string) $row[$column - 1], DataType::TYPE_STRING);
                }
            }
        }
    }

    private function problems(Worksheet $sheet, BillDetailExport $export): void
    {
        $new = [];
        foreach ($export->newBills as $bill) {
            $new[spl_object_id($bill->block)] = $bill;
        }

        $rows = [];
        foreach ($export->matches as $match) {
            $bill = $new[spl_object_id($match->block)] ?? null;
            $status = $bill?->status ?? $match->status;
            $note = trim($match->note.' '.($bill?->note ?? ''));
            if (! $status->isProblem()) {
                continue;
            }

            $rows[] = [
                $status->value,
                $match->bill?->billNo ?? $bill?->billNo ?? $match->block->billNo(),
                $match->customerName(),
                $match->block->file,
                $match->block->source(),
                $match->block->linesTotal(),
                $match->bill?->net,
                $match->deduction,
                $note !== '' ? $note : $status->reason(),
            ];
        }

        foreach ($export->unreadable as $file) {
            $rows[] = [BillDetailStatus::FileUnreadable->value, '', '', $file['file'], '', null, null, null, $file['error']];
        }

        $this->fill($sheet, self::SHEET_PROBLEMS, self::PROBLEMS_HEADER, $rows, [22, 26, 30, 60, 16, 14, 14, 14, 90], [6, 7, 8]);
        $this->colourStatus($sheet, 'A', count($rows));
    }

    private function newBills(Worksheet $sheet, BillDetailExport $export): void
    {
        $rows = [];
        foreach ($export->newBills as $bill) {
            $header = $bill->header();
            $rows[] = [
                $bill->billNo,
                $bill->customer,
                $bill->billType,
                $bill->branch,
                $bill->billDate,
                $header->jobNo,
                $bill->jobNo,
                $bill->block->linesTotal(),
                $bill->block->advance,
                $bill->net(),
                $bill->status->value,
                $bill->note,
                $header->goods,
                $header->lcNo,
                $header->beNo,
                $header->beDate,
                $header->blNo,
                $header->invoiceNo,
                $header->invoiceDate,
                $bill->block->file,
                $bill->block->source(),
                $bill->block->advanceType(),
            ];
        }

        $this->fill($sheet, self::SHEET_NEW_BILLS, self::NEW_BILLS_HEADER, $rows, [20, 34, 12, 9, 13, 20, 24, 14, 14, 14, 20, 70, 40, 20, 18, 13, 22, 24, 13, 60, 16, 14], [8, 9, 10]);

        $this->keepAsText($sheet, $rows, [6, 13, 14, 15, 17, 18]);

        // The columns a person may correct before the upload.
        $last = max(count($rows) + 1, 2);
        foreach (["B2:B{$last}", "E2:E{$last}", "G2:G{$last}"] as $range) {
            $sheet->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFF9DB');
        }

        $this->colourStatus($sheet, 'K', count($rows), BillDetailStatus::NewBill);
    }

    private function items(Worksheet $sheet, BillDetailExport $export): void
    {
        $mapper = new BillDetailHeadMapper;
        $rows = [];
        foreach ($export->writable() as $match) {
            foreach ($match->block->lines as $position => $line) {
                $rows[] = [$match->bill->billNo, $position + 1, $line->particular, $mapper->key($line->particular), $line->amount];
            }
        }

        foreach ($export->creatable() as $bill) {
            foreach ($bill->block->lines as $position => $line) {
                $rows[] = [$bill->billNo, $position + 1, $line->particular, $mapper->key($line->particular), $line->amount];
            }
        }

        $this->fill($sheet, self::SHEET_ITEMS, self::ITEMS_HEADER, $rows, [26, 8, 70, 46, 16], [5]);
    }

    private function heads(Worksheet $sheet, BillDetailExport $export): void
    {
        $rows = array_map(
            fn (array $head) => [$head['key'], $head['example'], $head['head'], $head['category'], $head['head_exists'], $head['nearest'], $head['rows']],
            $export->heads,
        );

        $this->fill($sheet, self::SHEET_HEADS, self::HEADS_HEADER, $rows, [46, 60, 46, 30, 12, 40, 8], []);

        $last = count($rows) + 1;
        $sheet->getStyle('C2:D'.max($last, 2))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFF9DB');

        $categories = count($export->categories) + 1;
        $validation = $sheet->getDataValidation('D2:D'.max($last, 2));
        $validation->setType(DataValidation::TYPE_LIST);
        $validation->setErrorStyle(DataValidation::STYLE_INFORMATION);
        $validation->setAllowBlank(true);
        $validation->setShowDropDown(true);
        $validation->setShowErrorMessage(true);
        $validation->setErrorTitle('New category');
        $validation->setError('This category is not in the list. It is created when the workbook is imported.');
        $validation->setFormula1(self::SHEET_LISTS.'!$A$2:$A$'.max($categories, 2));
    }

    private function lists(Worksheet $sheet, BillDetailExport $export): void
    {
        $rows = array_map(fn (string $category) => [$category], $export->categories);

        $this->fill($sheet, self::SHEET_LISTS, ['category'], $rows, [40], []);
        $sheet->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
    }

    /**
     * @param  list<string>  $header
     * @param  list<list<mixed>>  $rows
     * @param  list<int>  $widths
     * @param  list<int>  $moneyColumns  1-based column numbers shown with two decimals.
     */
    private function fill(Worksheet $sheet, string $title, array $header, array $rows, array $widths, array $moneyColumns): void
    {
        $sheet->setTitle($title);
        $sheet->fromArray($header, null, 'A1');
        if ($rows !== []) {
            // A text that starts with "=" would be read as a formula; keep it as text.
            $sheet->fromArray(array_map(
                fn (array $row) => array_map(fn ($value) => match (true) {
                    $value === ''                                       => null,
                    is_string($value) && str_starts_with($value, '=')   => "'".$value,
                    default                                             => $value,
                }, $row),
                $rows,
            ), null, 'A2', true); // Strict, so that an amount of 0.00 is written and not left blank.
        }

        $lastColumn = $sheet->getHighestColumn();
        $lastRow = max(count($rows) + 1, 1);

        $headerStyle = $sheet->getStyle('A1:'.$lastColumn.'1');
        $headerStyle->getFont()->setBold(true);
        $headerStyle->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E7ECF3');
        $headerStyle->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

        foreach ($widths as $index => $width) {
            $sheet->getColumnDimensionByColumn($index + 1)->setWidth($width);
        }

        foreach ($moneyColumns as $column) {
            $sheet->getStyle([$column, 2, $column, $lastRow])->getNumberFormat()->setFormatCode(self::MONEY);
        }

        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:'.$lastColumn.$lastRow);
    }

    /**
     * Green for the good status (READY, or NEW_BILL on the NewBills sheet), grey for a block that another file already covers, red for every other status. The words
     * stay, so the colour is never the only signal.
     */
    private function colourStatus(Worksheet $sheet, string $column, int $rowCount, BillDetailStatus $good = BillDetailStatus::Ready): void
    {
        if ($rowCount === 0) {
            return;
        }

        $ready = new Conditional;
        $ready->setConditionType(Conditional::CONDITION_CELLIS)->setOperatorType(Conditional::OPERATOR_EQUAL)->addCondition('"'.$good->value.'"');
        $ready->getStyle()->getFont()->getColor()->setRGB('14532D');
        $ready->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getEndColor()->setRGB('DCFCE7');

        $covered = new Conditional;
        $covered->setConditionType(Conditional::CONDITION_EXPRESSION)->setStopIfTrue(true)
            ->addCondition(sprintf('OR(%1$s2="%2$s",%1$s2="%3$s",%1$s2="%4$s",%1$s2="%5$s")', $column, BillDetailStatus::SameAsOtherFile->value, BillDetailStatus::OtherFileUsed->value, BillDetailStatus::InOtherBill->value, $good === BillDetailStatus::Ready ? BillDetailStatus::NewBill->value : BillDetailStatus::Ready->value));
        $covered->getStyle()->getFont()->getColor()->setRGB('374151');
        $covered->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getEndColor()->setRGB('E5E7EB');

        $other = new Conditional;
        $other->setConditionType(Conditional::CONDITION_CELLIS)->setOperatorType(Conditional::OPERATOR_NOTEQUAL)->addCondition('"'.$good->value.'"');
        $other->getStyle()->getFont()->getColor()->setRGB('7F1D1D');
        $other->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getEndColor()->setRGB('FEE2E2');

        $sheet->getStyle($column.'2:'.$column.($rowCount + 1))->setConditionalStyles([$ready, $covered, $other]);
    }
}
