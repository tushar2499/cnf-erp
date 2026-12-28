<?php

namespace App\Console\Commands;

use App\Services\Chevron\BillDetails\BillDetailExporter;
use App\Services\Chevron\BillDetails\BillDetailLayouts;
use App\Services\Chevron\BillDetails\BillDetailWorkbookWriter;
use Illuminate\Console\Command;

class ExportBillDetails extends Command
{
    protected $signature = 'chevron:export-bill-details
        {folder : The bill folder, the one that has a folder for each customer}
        {--out= : The workbook to write (default storage/app/046-bill-details/bill-details.xlsx)}
        {--customer= : One layout only: its code (bat, aristopharma) or part of its folder name}';

    protected $description = 'Read the Chevron bill files into one workbook of bills, lines and heads (plan 046). Reads only; the database is not changed.';

    public function handle(BillDetailExporter $exporter, BillDetailWorkbookWriter $writer): int
    {
        $folder = (string) $this->argument('folder');
        if (! is_dir($folder)) {
            $this->error("Folder not found: {$folder}");

            return self::FAILURE;
        }

        $customer = $this->option('customer');
        if (BillDetailLayouts::matching($customer) === []) {
            $this->error('No layout matches "'.$customer.'". Known layouts: '.implode(', ', array_map(fn ($layout) => $layout->code, BillDetailLayouts::all())).'.');

            return self::FAILURE;
        }

        // Opening thousands of workbooks needs more than the default CLI memory.
        ini_set('memory_limit', '2G');

        $export = $exporter->export($folder, $customer, fn (string $line) => $this->line($line));

        $out = $this->option('out') ?: storage_path('app/046-bill-details/bill-details.xlsx');
        $writer->write($export, $out);

        $this->newLine();
        $this->info("Workbook written: {$out}");
        $this->line("{$export->filesRead} files read, ".count($export->matches).' bill blocks, '.count($export->heads).' heads.');
        $this->table(['Status', 'Blocks'], array_map(fn ($status, $count) => [$status, $count], array_keys($export->counts()), $export->counts()));

        if ($export->newBills !== []) {
            $this->line('Bills the database does not have (sheet NewBills):');
            $this->table(['Status', 'Bills'], array_map(fn ($status, $count) => [$status, $count], array_keys($export->newBillCounts()), $export->newBillCounts()));
        }

        foreach ($export->skippedFolders as $skipped) {
            $this->line("Skipped folder: {$skipped}");
        }

        return self::SUCCESS;
    }
}
