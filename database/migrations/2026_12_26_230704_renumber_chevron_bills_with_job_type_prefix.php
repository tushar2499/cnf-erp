<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gives every saved bill the 2-digit prefix of its job type in front of its serial: 0235/EPL/DK/2026 becomes
 * 100235/EPL/DK/2026 and 2405/BPL/CTG/2026 becomes 002405/BPL/CTG/2026. A transport bill starts with 20 and loses its
 * _T. A job type without a rule gives 00. The paper number (statement_bill_no) and all amounts stay
 * (context/plans/078).
 *
 * The query builder is used: updated_at of a bill does not move and a posted bill does not show as changed.
 */
return new class extends Migration
{
    private const TABLE = 'chevron_fix_078_serials';

    /** A bill number inside a text, such as 0073_PB/BPL/DK/2026. */
    private const NUMBER = '#(?<![A-Za-z0-9_])\d+(?:_[A-Z0-9]+)?/[A-Z0-9]+/[A-Z]+/\d{4}(?![A-Za-z0-9_])#i';

    public function up(): void
    {
        DB::transaction(function (): void {
            $changes = $this->changes();

            $taken = DB::table('chevron_bills')->whereIn('bill_no', array_column(array_column($changes, 'to'), 'bill_no'))->whereNotIn('id', array_keys($changes))->pluck('bill_no');
            if ($taken->isNotEmpty()) {
                throw new RuntimeException('Nothing was renamed: these numbers are used by another bill: '.$taken->take(20)->implode(', '));
            }

            $renames = [];
            foreach ($changes as $id => ['from' => $from, 'to' => $to]) {
                DB::table('chevron_bills')->where('id', $id)->update($to);
                DB::table(self::TABLE)->where('bill_id', $id)->update(['new_bill_no' => $to['bill_no']]);
                $renames[$from] = $to['bill_no'];
            }

            $this->renameOnVouchers($renames);
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            $saved = DB::table(self::TABLE.' as old')
                ->join('chevron_bills as b', 'b.id', '=', 'old.bill_id')
                ->whereColumn('b.bill_no', 'old.new_bill_no')
                ->orderBy('b.id')
                ->get(['old.bill_id', 'old.bill_no', 'old.bill_serial', 'old.bill_suffix', 'old.new_bill_no']);

            $renames = [];
            foreach ($saved as $bill) {
                DB::table('chevron_bills')->where('id', $bill->bill_id)
                    ->update(['bill_no' => $bill->bill_no, 'bill_serial' => $bill->bill_serial, 'bill_suffix' => $bill->bill_suffix]);
                $renames[$bill->new_bill_no] = $bill->bill_no;
            }

            $this->renameOnVouchers($renames);
        });
    }

    /**
     * The bills whose number gets the prefix. A serial of 6 digits or more already has it.
     *
     * @return array<int, array{from: string, to: array{bill_no: string, bill_serial: int, bill_suffix: string}}>
     */
    private function changes(): array
    {
        $types = DB::table('chevron_job_types')->pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper(trim((string) $code)) => $id]);
        $rules = DB::table('chevron_job_type_series')->get(['job_type_id', 'branch_id', 'bill_prefix'])
            ->mapWithKeys(fn (object $rule) => [$rule->job_type_id.'|'.$rule->branch_id => $rule->bill_prefix]);

        $bills = DB::table('chevron_bills as b')
            ->leftJoin('chevron_jobs as j', 'j.id', '=', 'b.job_id')
            ->whereNotNull('b.bill_serial')
            ->orderBy('b.id')
            ->get(['b.id', 'b.bill_no', 'b.bill_serial', 'b.bill_suffix', 'j.job_no', 'j.job_category', 'j.job_type_id', 'j.branch_id']);

        $changes = [];
        foreach ($bills as $bill) {
            if (preg_match('#^(\d{1,5})(?:_[A-Z0-9]+)?(/[^/]+/[^/]+/\d{4})$#i', (string) $bill->bill_no, $part) !== 1 || (int) $part[1] !== (int) $bill->bill_serial) {
                continue;
            }

            // A job without a job type takes it from the IM or EX part of its number.
            $type = $bill->job_type_id ?: (preg_match('/^(?:CF|TR)_(IM|EX)/i', trim((string) $bill->job_no), $code) === 1 ? $types->get(strtoupper($code[1])) : null);
            $transport = $bill->bill_suffix === 'T' || $bill->job_category === 'transport';
            $serial = ($transport ? '20' : $rules->get($type.'|'.$bill->branch_id, '00')).str_pad((string) $bill->bill_serial, 4, '0', STR_PAD_LEFT);
            $suffix = $bill->bill_suffix === 'T' ? '' : (string) $bill->bill_suffix;
            $number = $serial.($suffix === '' ? '' : '_'.$suffix).$part[2];

            if ($number !== $bill->bill_no) {
                $changes[$bill->id] = ['from' => $bill->bill_no, 'to' => ['bill_no' => $number, 'bill_serial' => (int) $serial, 'bill_suffix' => $suffix]];
            }
        }

        return $changes;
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
