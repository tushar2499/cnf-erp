<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gives every bill the number 0001/EPL/DK/2026: serial, customer prefix, branch of the job, year (context/plans/048).
 *
 * A bill uploaded from the statement (2026/000501_PB) keeps the serial and year of the paper bill. The statement adds
 * 100,000 to a Dhaka number and 200,000 to an SMC transport number; both are taken off, and the second becomes `_T`.
 * A bill made in the ERP keeps its serial when no uploaded bill of its series is that high, else it gets the next one.
 *
 * The rules are written out here, not taken from the application, so that a later change there does not change what
 * this migration does. The query builder is used: updated_at does not move and a posted bill does not show as changed.
 */
return new class extends Migration
{
    /** 2026/000501_PB */
    private const UPLOADED = '#^(\d{4})/(\d+)([^/]*)$#';

    /** 3120/BPL/DK/2026 */
    private const MADE_IN_ERP = '#^(\d+)(?:_([A-Z0-9]{1,8}))?/[^/]+/[^/]+/(\d{4})$#i';

    public function up(): void
    {
        DB::transaction(function (): void {
            $this->moveTheBillOfCustomer845();

            $bills = $this->seriesOfEveryBill();
            if ($bills === []) {
                return;
            }

            $renames = [];
            foreach ($bills as $bill) {
                $renames[$bill['old']] = $bill['values']['bill_no'];
            }

            $this->freeTheNumbers(array_column($bills, 'id'));

            foreach ($bills as $bill) {
                DB::table('chevron_bills')->where('id', $bill['id'])->update($bill['values']);
            }

            $this->renameOnVouchers($renames);
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            $saved = DB::table('chevron_fix_048')->where('kind', 'bill')->get()->keyBy('record_id');
            $bills = DB::table('chevron_bills')->whereNotNull('serial_branch_id')->orderBy('id')->get(['id', 'bill_no'])
                ->filter(fn (object $bill) => $saved->has($bill->id));
            $movedFrom = DB::table('chevron_customers')->where('name', '845')->pluck('id')->map(fn ($id) => (int) $id)->all();

            $this->freeTheNumbers($bills->pluck('id')->all());

            $renames = [];
            foreach ($bills as $bill) {
                $old = $saved[$bill->id];
                $renames[$bill->bill_no] = $old->bill_no;

                DB::table('chevron_bills')->where('id', $bill->id)->update([
                    'bill_no'           => $old->bill_no,
                    'bill_serial'       => $old->bill_serial,
                    'old_bill_no'       => $old->old_bill_no,
                    'statement_bill_no' => null,
                    'serial_branch_id'  => null,
                    'bill_year'         => null,
                    'bill_suffix'       => '',
                ] + (in_array((int) $old->customer_id, $movedFrom, true) ? ['customer_id' => $old->customer_id] : []));
            }

            $this->renameOnVouchers($renames);
        });
    }

    /**
     * The customer "845" is a job number typed as a name. Its bill belongs to the customer of its job. A bill with
     * money on it is left, so that no balance changes.
     */
    private function moveTheBillOfCustomer845(): void
    {
        $bills = DB::table('chevron_bills as b')
            ->join('chevron_customers as c', 'c.id', '=', 'b.customer_id')
            ->join('chevron_jobs as j', 'j.id', '=', 'b.job_id')
            ->where('c.name', '845')
            ->whereNotNull('j.customer_id')
            ->whereColumn('j.customer_id', '<>', 'b.customer_id')
            ->whereRaw('COALESCE(b.advance_amount, 0) = 0 AND COALESCE(b.received_amount, 0) = 0')
            ->get(['b.id', 'j.customer_id']);

        foreach ($bills as $bill) {
            DB::table('chevron_bills')->where('id', $bill->id)->update(['customer_id' => $bill->customer_id]);
        }
    }

    /**
     * The new values of every bill that is in no series yet. Nothing is written when one of them cannot be numbered.
     *
     * @return list<array{id: int, old: string, values: array<string, mixed>}>
     */
    private function seriesOfEveryBill(): array
    {
        $taken = [];
        $highest = [];
        $take = function (array $row) use (&$taken, &$highest): void {
            $series = $row['branch'].'|'.$row['year'];
            $taken[$series.'|'.$row['serial'].'|'.$row['suffix']] = true;
            $highest[$series] = max($highest[$series] ?? 0, $row['serial']);
        };

        // Bills that are in a series already, so that a second run does not give a number twice.
        foreach (DB::table('chevron_bills')->whereNotNull('serial_branch_id')->get(['serial_branch_id', 'bill_year', 'bill_serial', 'bill_suffix']) as $bill) {
            $take(['branch' => (int) $bill->serial_branch_id, 'year' => (int) $bill->bill_year, 'serial' => (int) $bill->bill_serial, 'suffix' => (string) $bill->bill_suffix]);
        }

        $bills = DB::table('chevron_bills as b')
            ->leftJoin('chevron_jobs as j', 'j.id', '=', 'b.job_id')
            ->leftJoin('chevron_branches as br', 'br.id', '=', 'j.branch_id')
            ->leftJoin('chevron_customers as c', 'c.id', '=', 'b.customer_id')
            ->whereNull('b.serial_branch_id')
            ->orderBy('b.id')
            ->get(['b.id', 'b.bill_no', 'j.branch_id as job_branch_id', 'br.code as branch_code', 'c.prefix']);

        $uploaded = [];
        $made = [];
        $unreadable = [];
        $incomplete = [];

        foreach ($bills as $bill) {
            if (preg_match(self::UPLOADED, (string) $bill->bill_no, $parts) === 1) {
                $digits = (int) $parts[2];
                $tail = strtoupper(trim($parts[3], " _-\t"));

                if ($tail !== '' && preg_match('/^[A-Z0-9]{1,8}$/', $tail) !== 1) {
                    $unreadable[] = $bill->bill_no;

                    continue;
                }

                $row = ['year' => (int) $parts[1], 'serial' => $digits % 100000, 'suffix' => $digits >= 200000 ? 'T' : $tail, 'statement' => $bill->bill_no];
            } elseif (preg_match(self::MADE_IN_ERP, (string) $bill->bill_no, $parts) === 1) {
                $row = ['year' => (int) $parts[3], 'serial' => (int) $parts[1], 'suffix' => strtoupper($parts[2]), 'statement' => null];
            } else {
                continue;
            }

            $branchCode = str_replace('/', '', trim((string) $bill->branch_code));
            if ($bill->job_branch_id === null || $branchCode === '' || trim((string) $bill->prefix) === '') {
                $incomplete[] = $bill->bill_no;

                continue;
            }

            $row += ['id' => (int) $bill->id, 'old' => (string) $bill->bill_no, 'branch' => (int) $bill->job_branch_id, 'code' => $branchCode, 'prefix' => $bill->prefix];

            if ($row['statement'] === null) {
                $made[] = $row;
            } else {
                $uploaded[] = $row;
            }
        }

        $this->stopFor($unreadable, 'have a number this migration cannot read');
        $this->stopFor($incomplete, 'have no job, no job branch code or no customer prefix');

        $twice = [];
        foreach ($uploaded as $row) {
            if (isset($taken[$row['branch'].'|'.$row['year'].'|'.$row['serial'].'|'.$row['suffix']])) {
                $twice[] = $row['old'];
            }
            $take($row);
        }
        $this->stopFor($twice, 'would get the same serial as another bill of their branch and year');

        // A typed serial above every uploaded one is kept. These are settled first, so that no other bill takes them.
        $highestUploaded = $highest;
        $waiting = [];
        foreach ($made as $row) {
            $series = $row['branch'].'|'.$row['year'];

            if ($row['serial'] <= ($highestUploaded[$series] ?? 0) || isset($taken[$series.'|'.$row['serial'].'|'.$row['suffix']])) {
                $waiting[] = $row;

                continue;
            }

            $take($row);
            $uploaded[] = $row;
        }

        foreach ($waiting as $row) {
            $row['serial'] = ($highest[$row['branch'].'|'.$row['year']] ?? 0) + 1;
            $take($row);
            $uploaded[] = $row;
        }

        return array_map(fn (array $row): array => [
            'id'     => $row['id'],
            'old'    => $row['old'],
            'values' => [
                'bill_no' => sprintf(
                    '%04d%s/%s/%s/%d',
                    $row['serial'],
                    $row['suffix'] === '' ? '' : '_'.$row['suffix'],
                    $row['prefix'],
                    $row['code'],
                    $row['year'],
                ),
                'old_bill_no'       => $row['old'],
                'statement_bill_no' => $row['statement'],
                'serial_branch_id'  => $row['branch'],
                'bill_year'         => $row['year'],
                'bill_serial'       => $row['serial'],
                'bill_suffix'       => $row['suffix'],
            ],
        ], $uploaded);
    }

    /**
     * @param  list<string>  $billNumbers
     */
    private function stopFor(array $billNumbers, string $reason): void
    {
        if ($billNumbers === []) {
            return;
        }

        throw new RuntimeException(sprintf(
            'Nothing was renumbered: %d bill(s) %s. Correct them and migrate again: %s',
            count($billNumbers),
            $reason,
            implode(', ', array_slice($billNumbers, 0, 20)),
        ));
    }

    /**
     * A new number can be one that another bill still has, and the number is unique. So every bill to be numbered
     * first gets a number that no bill can have.
     *
     * @param  list<int>  $ids
     */
    private function freeTheNumbers(array $ids): void
    {
        foreach (array_chunk($ids, 500) as $part) {
            DB::table('chevron_bills')->whereIn('id', $part)->update([
                'bill_no' => DB::raw(DB::getDriverName() === 'sqlite' ? "'048-' || id" : "CONCAT('048-', id)"),
            ]);
        }
    }

    /**
     * The document number and the narrations of the Chevron vouchers follow the number of their bill. All vouchers
     * are read before any is changed, because a new number of one bill can be the old number of another.
     *
     * @param  array<string, string>  $renames  Old number => new number.
     */
    private function renameOnVouchers(array $renames): void
    {
        $vouchers = collect();
        foreach (array_chunk(array_map('strval', array_keys($renames)), 500) as $part) {
            $vouchers = $vouchers->concat(DB::table('acc_vouchers')
                ->where('source_type', 'like', 'chevron.%')
                ->whereIn('source_doc_no', $part)
                ->get(['id', 'source_doc_no', 'narration']));
        }

        foreach ($vouchers as $voucher) {
            $from = $voucher->source_doc_no;
            $to = $renames[$from] ?? null;
            if ($to === null) {
                continue;
            }

            DB::table('acc_vouchers')->where('id', $voucher->id)->update([
                'source_doc_no' => $to,
                'narration'     => $voucher->narration === null ? null : str_replace($from, $to, $voucher->narration),
            ]);

            foreach (DB::table('acc_voucher_lines')->where('voucher_id', $voucher->id)->where('narration', 'like', '%'.$from.'%')->get(['id', 'narration']) as $line) {
                // The column holds 255 characters.
                DB::table('acc_voucher_lines')->where('id', $line->id)->update(['narration' => mb_substr(str_replace($from, $to, $line->narration), 0, 255)]);
            }
        }
    }
};
