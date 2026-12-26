<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Renames the bills of every customer whose prefix changed since `chevron_fix_078` was filled: 0073/RPLC/DK/2026
 * becomes 0073/RP/DK/2026. Serial, suffix, branch, year and the paper number (statement_bill_no) stay, and so do all
 * amounts (context/plans/078).
 *
 * The query builder is used: updated_at of a bill does not move and a posted bill does not show as changed.
 */
return new class extends Migration
{
    private const TABLE = 'chevron_fix_078';

    /** A bill number inside a text, such as 0073_PB/BPL/DK/2026. */
    private const NUMBER = '#(?<![A-Za-z0-9_])\d+(?:_[A-Z0-9]+)?/[A-Z0-9]+/[A-Z]+/\d{4}(?![A-Za-z0-9_])#i';

    public function up(): void
    {
        DB::transaction(function (): void {
            $renames = [];
            foreach ($this->savedBills() as $bill) {
                $new = $this->withPrefix($bill->bill_no, $bill->old_prefix, $bill->new_prefix);
                if ($bill->bill_no === $bill->old_bill_no && $new !== $bill->bill_no) {
                    $renames[$bill->id] = [$bill->bill_no, $new];
                }
            }

            $this->rename($renames);
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            $renames = [];
            foreach ($this->savedBills() as $bill) {
                if ($bill->bill_no !== $bill->old_bill_no && $bill->bill_no === $this->withPrefix($bill->old_bill_no, $bill->old_prefix, $bill->new_prefix)) {
                    $renames[$bill->id] = [$bill->bill_no, $bill->old_bill_no];
                }
            }

            $this->rename($renames);
        });
    }

    /**
     * The saved bills of the customers whose prefix is not the saved one.
     *
     * @return Collection<int, object>
     */
    private function savedBills(): Collection
    {
        return DB::table('chevron_bills as b')
            ->join('chevron_customers as c', 'c.id', '=', 'b.customer_id')
            ->join(self::TABLE.' as old_bill', fn ($join) => $join->on('old_bill.record_id', '=', 'b.id')->where('old_bill.kind', 'bill'))
            ->join(self::TABLE.' as old_customer', fn ($join) => $join->on('old_customer.record_id', '=', 'c.id')->where('old_customer.kind', 'customer'))
            ->whereColumn('c.prefix', '<>', 'old_customer.prefix')
            ->orderBy('b.id')
            ->get(['b.id', 'b.bill_no', 'old_bill.bill_no as old_bill_no', 'old_customer.prefix as old_prefix', 'c.prefix as new_prefix']);
    }

    private function withPrefix(string $number, string $from, string $to): string
    {
        return (string) preg_replace('#^([^/]+/)'.preg_quote($from, '#').'(/[^/]+/\d{4})$#i', '${1}'.$to.'${2}', $number);
    }

    /**
     * @param  array<int, array{0: string, 1: string}>  $renames  Bill id => [number before, number after].
     */
    private function rename(array $renames): void
    {
        if ($renames === []) {
            return;
        }

        $taken = DB::table('chevron_bills')->whereIn('bill_no', array_column($renames, 1))->whereNotIn('id', array_keys($renames))->pluck('bill_no');
        if ($taken->isNotEmpty()) {
            throw new RuntimeException('Nothing was renamed: these numbers are used by another bill: '.$taken->take(20)->implode(', '));
        }

        foreach ($renames as $id => [, $new]) {
            DB::table('chevron_bills')->where('id', $id)->update(['bill_no' => $new]);
        }

        $this->renameOnVouchers(array_column($renames, 1, 0));
    }

    /**
     * Vouchers keep the number as text, in the document number and in narrations. Amounts do not change.
     *
     * @param  array<string, string>  $renames  Number before => number after.
     */
    private function renameOnVouchers(array $renames): void
    {
        $swap = fn (?string $text): ?string => $text === null
            ? null
            : preg_replace_callback(self::NUMBER, fn (array $match) => $renames[$match[0]] ?? $match[0], $text);

        DB::table('acc_vouchers')->where('source_type', 'like', 'chevron.%')->select(['id', 'source_doc_no', 'narration'])
            ->chunkById(500, function ($vouchers) use ($renames, $swap): void {
                foreach ($vouchers as $voucher) {
                    $number = $renames[$voucher->source_doc_no] ?? $voucher->source_doc_no;
                    $narration = $swap($voucher->narration);
                    if ($number !== $voucher->source_doc_no || $narration !== $voucher->narration) {
                        DB::table('acc_vouchers')->where('id', $voucher->id)->update(['source_doc_no' => $number, 'narration' => $narration]);
                    }
                }
            });

        DB::table('acc_voucher_lines as l')->join('acc_vouchers as v', 'v.id', '=', 'l.voucher_id')
            ->where('v.source_type', 'like', 'chevron.%')->select(['l.id', 'l.narration'])
            ->chunkById(500, function ($lines) use ($swap): void {
                foreach ($lines as $line) {
                    $narration = $swap($line->narration);
                    if ($narration !== $line->narration) {
                        // The column holds 255 characters.
                        DB::table('acc_voucher_lines')->where('id', $line->id)->update(['narration' => mb_substr($narration, 0, 255)]);
                    }
                }
            }, 'l.id', 'id');
    }
};
