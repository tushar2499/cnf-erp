<?php

use App\Services\Chevron\CustomerCode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Renumbers the bills of the old BIL000001 form to 0001/ECL/CTG/2026 (context/plans/034), oldest first. The old number
 * stays in `old_bill_no`, and the vouchers made from a bill follow its new number. The query builder is used, so
 * updated_at does not move and a posted bill does not show as changed.
 *
 * Statement numbers such as 2026/003120 are left to the renumbering of context/plans/048.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The bills lose this column later (context/plans/043). A database without it has nothing left to renumber here.
        if (! Schema::hasColumn('chevron_bills', 'party_name')) {
            return;
        }

        DB::transaction(function (): void {
            $serial = (int) DB::table('chevron_bills')->max('bill_serial') + 1;

            $bills = DB::table('chevron_bills as b')
                ->leftJoin('chevron_customers as c', 'c.id', '=', 'b.customer_id')
                ->leftJoin('chevron_branches as br', 'br.id', '=', 'b.branch_id')
                ->whereNull('b.bill_serial')
                ->where('b.bill_no', 'like', 'BIL%')
                ->orderBy('b.id')
                ->get(['b.id', 'b.bill_no', 'b.bill_date', 'b.created_at', 'b.party_name', 'c.code', 'c.name as customer_name', 'br.code as branch_code']);

            foreach ($bills as $bill) {
                $number = sprintf(
                    '%04d/%s/%s/%d',
                    $serial,
                    $bill->code ?: CustomerCode::initials((string) ($bill->customer_name ?: $bill->party_name)),
                    str_replace('/', '', (string) $bill->branch_code) ?: 'XX',
                    (int) substr((string) ($bill->bill_date ?? $bill->created_at ?? now()), 0, 4),
                );

                DB::table('chevron_bills')->where('id', $bill->id)->update([
                    'bill_serial' => $serial,
                    'old_bill_no' => $bill->bill_no,
                    'bill_no'     => $number,
                ]);
                $this->renameOnVouchers((string) $bill->bill_no, $number);

                $serial++;
            }
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            foreach (DB::table('chevron_bills')->where('old_bill_no', 'like', 'BIL%')->get(['id', 'bill_no', 'old_bill_no']) as $bill) {
                $this->renameOnVouchers($bill->bill_no, $bill->old_bill_no);

                DB::table('chevron_bills')->where('id', $bill->id)->update([
                    'bill_no'     => $bill->old_bill_no,
                    'bill_serial' => null,
                    'old_bill_no' => null,
                ]);
            }
        });
    }

    /**
     * The document number and the narrations of the Chevron vouchers that were made for one bill number.
     */
    private function renameOnVouchers(string $from, string $to): void
    {
        $vouchers = DB::table('acc_vouchers')
            ->where('source_type', 'like', 'chevron.%')
            ->where('source_doc_no', $from)
            ->get(['id', 'narration']);

        foreach ($vouchers as $voucher) {
            DB::table('acc_vouchers')->where('id', $voucher->id)->update([
                'source_doc_no' => $to,
                'narration'     => $voucher->narration === null ? null : str_replace($from, $to, $voucher->narration),
            ]);

            $lines = DB::table('acc_voucher_lines')
                ->where('voucher_id', $voucher->id)
                ->where('narration', 'like', '%'.$from.'%')
                ->get(['id', 'narration']);

            foreach ($lines as $line) {
                // The new number is longer, and the column holds 255 characters.
                DB::table('acc_voucher_lines')->where('id', $line->id)->update(['narration' => mb_substr(str_replace($from, $to, $line->narration), 0, 255)]);
            }
        }
    }
};
