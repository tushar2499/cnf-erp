<?php

namespace App\Services\Chevron\BillDetails;

use Closure;
use FilesystemIterator;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

/**
 * Reads the bill files of every layout, matches each bill to the database and lists the heads
 * (context/plans/046, section 5). It never writes to the database.
 */
final class BillDetailExporter
{
    /** Folders that hold work in progress, not finished bills. */
    private const SKIPPED_FOLDER = '/^work ?bin$/i';

    public function __construct(
        private readonly BillDetailMatcher $matcher,
        private readonly BillDetailBillIndex $bills,
        private readonly BillDetailHeadMapper $heads,
        private readonly BillDetailHeaderReader $headers,
        private readonly BillDetailNewBillPlanner $newBills,
        private readonly BillDetailSecondLook $secondLook,
        private readonly BillDetailCustomerPrefixes $prefixes,
        private readonly BillDetailJobSheets $jobSheets,
    ) {}

    /**
     * @param  Closure(string): void|null  $progress  Called with a line of text now and then.
     */
    public function export(string $root, ?string $customer = null, ?Closure $progress = null): BillDetailExport
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $matches = [];
        $skipped = [];
        $unreadable = [];
        $filesRead = 0;

        foreach (BillDetailLayouts::matching($customer) as $layout) {
            $files = [];
            foreach ($layout->folders as $name) {
                if (! is_dir($root.'/'.$name)) {
                    $progress?->__invoke("Folder not found: {$name}");

                    continue;
                }

                array_push($files, ...$this->files($root.'/'.$name, $root, $skipped));
            }

            if ($files === []) {
                continue;
            }

            $index = $this->bills->forCustomerNames($layout->customerPatterns);
            $reader = new ($layout->reader);
            $layoutMatches = [];
            $progress?->__invoke(sprintf('%s: %d files', $layout->label(), count($files)));

            foreach ($files as $position => $path) {
                $relative = substr($path, strlen($root) + 1);

                // Old .xls files often hold a text that PHP's iconv complains about with a notice. Laravel turns a
                // notice into an exception, and the bill lines are not affected, so notices and warnings are ignored
                // while one file is read. A real read error is still an exception.
                set_error_handler(static fn (): bool => true, E_NOTICE | E_WARNING | E_DEPRECATED);

                try {
                    $blocks = $this->blocksOf($reader, $path, $relative);
                } catch (Throwable $error) {
                    $unreadable[] = ['file' => $relative, 'error' => substr($error->getMessage(), 0, 160)];

                    continue;
                } finally {
                    restore_error_handler();
                }

                $filesRead++;
                foreach ($blocks as $block) {
                    $layoutMatches[] = $this->matcher->match($block, $index);
                }

                if (($position + 1) % 100 === 0) {
                    $progress?->__invoke(sprintf('%s: %d of %d files', $layout->label(), $position + 1, count($files)));
                }
            }

            $matches = array_merge($matches, $this->withCustomers($this->matcher->markDuplicates($layoutMatches), $index, $layout));
        }

        $matches = $this->secondLook->improve($matches);
        $newBills = $this->newBills->plan($matches);
        // After the planner: a row of these sheets is never a new bill.
        $matches = array_merge($matches, $this->jobSheets->matches($root, $matches, $customer));

        $particulars = [];
        foreach ($matches as $match) {
            if ($match->status->hasLinesToWrite()) {
                foreach ($match->block->lines as $line) {
                    $particulars[] = $line->particular;
                }
            }
        }

        foreach ($newBills as $bill) {
            if ($bill->status === BillDetailStatus::NewBill) {
                foreach ($bill->block->lines as $line) {
                    $particulars[] = $line->particular;
                }
            }
        }

        $categories = DB::table('chevron_expense_categories')->orderBy('name')->pluck('name')->unique()->values()->map(fn ($name) => (string) $name)->all();

        return new BillDetailExport(
            matches: $matches,
            heads: $this->heads->rows($particulars, $this->heads->existingHeads()),
            categories: $categories,
            skippedFolders: $skipped,
            unreadable: $unreadable,
            filesRead: $filesRead,
            newBills: $newBills,
            billFacts: $this->billFacts($matches),
            customers: $this->prefixes->rows($matches, $newBills),
        );
    }

    /**
     * The date and job number of each matched bill, so that the upload can create it where it is missing.
     *
     * @param  list<BillDetailMatch>  $matches
     * @return array<int, array{bill_date: string, job_no: string}> By bill id.
     */
    private function billFacts(array $matches): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn (BillDetailMatch $match) => $match->bill?->id, $matches))));

        $facts = [];
        foreach (array_chunk($ids, 500) as $part) {
            $bills = DB::table('chevron_bills as b')->leftJoin('chevron_jobs as j', 'j.id', '=', 'b.job_id')->whereIn('b.id', $part)->get(['b.id', 'b.bill_date', 'j.job_no']);
            foreach ($bills as $bill) {
                $facts[(int) $bill->id] = ['bill_date' => substr((string) $bill->bill_date, 0, 10), 'job_no' => (string) $bill->job_no];
            }
        }

        return $facts;
    }

    /**
     * Gives every block that has no database bill a customer, so the workbook never shows an empty name where the
     * folder says whose bill it is. In this order: the customer of the database bills that fit its number; the
     * customer named in the file; the customer of the other bills of the same folder and company letters, of the
     * same folder and sheet, of the same folder; the only customer of the layout; the customer whose name the folder
     * name starts with.
     *
     * @param  list<BillDetailMatch>  $matches
     * @param  array<string, list<BillDetailBillCandidate>>  $index
     * @return list<BillDetailMatch>
     */
    private function withCustomers(array $matches, array $index, BillDetailLayout $layout): array
    {
        $byParty = [];
        $bySheet = [];
        $byFolder = [];
        foreach ($matches as $match) {
            if ($match->bill === null) {
                continue;
            }

            $folder = $this->folderOf($match->block->file);
            $byFolder[$folder][$match->bill->customer] = true;
            $bySheet[$folder.'|'.$match->block->sheet][$match->bill->customer] = true;
            if ($match->block->party !== null) {
                $byParty[$folder.'|'.$match->block->party][$match->bill->customer] = true;
            }
        }

        $layoutCustomers = null;
        $only = static fn (?array $names): ?string => $names !== null && count($names) === 1 ? (string) array_key_first($names) : null;

        foreach ($matches as $position => $match) {
            if ($match->bill !== null) {
                continue;
            }

            $block = $match->block;
            $folder = $this->folderOf($block->file);
            $named = array_unique(array_map(fn (BillDetailBillCandidate $bill) => $bill->customer, $index[$block->key()] ?? []));
            $customer = count($named) === 1 ? $named[0] : null;
            if ($customer === null && $block->partyName !== null) {
                $layoutCustomers ??= $this->bills->customerNames($layout->customerPatterns);
                $customer = $this->customerNamedIn($block->partyName, $layoutCustomers);
            }
            // A folder of one customer decides. In a folder of several, a name the file shows decides before the company
            // letters and the sheet name do, because the letters are often left from the bill it was copied from.
            $customer ??= $only($byFolder[$folder] ?? null);
            $fromFile = null;
            if ($customer === null && $block->partyName !== null && count($byFolder[$folder] ?? []) > 1) {
                $fromFile = $block->partyName;
            }
            if ($customer === null && $fromFile === null) {
                $customer = $block->party !== null ? $only($byParty[$folder.'|'.$block->party] ?? null) : null;
                $customer ??= $block->party === null ? $only($bySheet[$folder.'|'.$block->sheet] ?? null) : null;
            }

            if ($customer === null && $fromFile === null) {
                $layoutCustomers ??= $this->bills->customerNames($layout->customerPatterns);
                $customer = count($layoutCustomers) === 1 ? $layoutCustomers[0] : $this->customerOfFolder($folder, $layout);
                $fromFile = $customer === null ? $block->partyName : null;
            }

            if ($customer !== null) {
                $matches[$position] = $match->withCustomerGuess($customer);
            } elseif ($fromFile !== null) {
                // The file names a customer that the database does not have, so it is new and must be registered.
                $matches[$position] = $match->withCustomerGuess($fromFile, 'The customer name is from the file; no customer in the database has this name.');
            }
        }

        return $matches;
    }

    /**
     * The one customer whose name the text starts with, or that starts with the text (a name cut short in the file),
     * ignoring "Ltd", "Limited", "PLC" and a plural "s". Null when none or several fit.
     *
     * @param  list<string>  $customers
     */
    private function customerNamedIn(string $text, array $customers): ?string
    {
        $words = static fn (string $name): array => array_values(array_filter(array_map(
            static fn (string $word): string => strlen($word) > 3 ? rtrim($word, 'S') : $word,
            preg_split('/[^A-Z0-9]+/', strtoupper($name), -1, PREG_SPLIT_NO_EMPTY) ?: [],
        ), static fn (string $word): bool => ! in_array($word, ['LTD', 'LIMITED', 'PLC', 'THE'], true)));

        $seen = $words($text);
        if (count($seen) < 2) {
            return null;
        }

        $found = [];
        foreach ($customers as $customer) {
            $own = $words($customer);
            $length = min(count($own), count($seen));
            if ($length >= 2 && array_slice($own, 0, $length) === array_slice($seen, 0, $length)) {
                $found[$customer] = $length;
            }
        }

        if ($found === []) {
            return null;
        }

        $best = max($found);
        $top = array_keys(array_filter($found, fn (int $length) => $length === $best));

        return count($top) === 1 ? $top[0] : null;
    }

    /**
     * The customer whose name starts like the folder name ("Alpha logistics ltd" and `ALPHA%`), when only one does.
     */
    private function customerOfFolder(string $folder, BillDetailLayout $layout): ?string
    {
        $normal = static fn (string $text): string => preg_replace('/[^A-Z0-9]/', '', strtoupper($text)) ?? '';
        $patterns = array_values(array_filter(
            $layout->customerPatterns,
            fn (string $pattern) => $normal(rtrim($pattern, '%')) !== '' && str_starts_with($normal($folder), $normal(rtrim($pattern, '%'))),
        ));

        if ($patterns === []) {
            return null;
        }

        $names = $this->bills->customerNames($patterns);

        return count($names) === 1 ? $names[0] : null;
    }

    private function folderOf(string $file): string
    {
        return explode('/', str_replace('\\', '/', $file))[0];
    }

    /**
     * @return list<BillDetailBlock>
     */
    private function blocksOf(BillDetailReader $reader, string $path, string $relative): array
    {
        $file = IOFactory::createReaderForFile($path);
        $wanted = array_values(array_filter($file->listWorksheetNames($path), fn (string $name) => preg_match($reader->sheetPattern(), $name) === 1));

        if ($wanted === []) {
            return [];
        }

        $file->setLoadSheetsOnly($wanted);
        $book = $file->load($path);
        $blocks = [];

        foreach ($book->getWorksheetIterator() as $sheet) {
            if ($sheet->getSheetState() === $sheet::SHEETSTATE_VISIBLE) {
                foreach ($reader->read($sheet, $relative) as $block) {
                    $blocks[] = $block->withParty($reader->partyOf($sheet, $block), $reader->partyNameOf($sheet, $block))
                        ->withHeader($this->headers->read($sheet, $block->row));
                }
            }
        }

        $book->disconnectWorksheets();
        unset($book);

        return $blocks;
    }

    /**
     * The spreadsheet files of a layout folder, in path order. Work-in-progress folders and Excel's temporary
     * files are left out; the skipped folders are added to `$skipped`.
     *
     * @param  list<string>  $skipped
     * @return list<string>
     */
    private function files(string $folder, string $root, array &$skipped): array
    {
        $iterator = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS),
            function ($file) use ($root, &$skipped): bool {
                if ($file->isDir() && preg_match(self::SKIPPED_FOLDER, $file->getFilename()) === 1) {
                    $skipped[] = substr(str_replace('\\', '/', $file->getPathname()), strlen($root) + 1);

                    return false;
                }

                return true;
            },
        ));

        $paths = [];
        foreach ($iterator as $file) {
            if ($file->isFile() && preg_match('/\.(xls|xlsx|xlsm)$/i', $file->getFilename()) === 1 && ! str_starts_with($file->getFilename(), '~$')) {
                $paths[] = str_replace('\\', '/', $file->getPathname());
            }
        }

        sort($paths);

        return $paths;
    }
}
