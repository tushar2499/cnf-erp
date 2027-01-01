<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The NAS Freights branch code DK becomes DHK: on the branch, and on the transport booking and
 * customer bill numbers. The serial stays: TMS-DK-2026-0001543 → TMS-DHK-2026-0001543.
 *
 * A DHK number that started again after the code was changed by hand (a serial at or below the
 * highest DK serial of its year) takes the next serial.
 */
return new class extends Migration
{
    /** Table, number column and what a number holds before the branch code. */
    private const SERIES = [
        ['nas_freights_bookings', 'job_no', 'TMS-'],
        ['nas_freights_customer_bills', 'bill_no', 'NAS-L-'],
    ];

    public function up(): void
    {
        DB::transaction(fn () => $this->move('DK', 'DHK', renumberRestarted: true));
    }

    /** Serials given anew by up() stay. */
    public function down(): void
    {
        DB::transaction(fn () => $this->move('DHK', 'DK'));
    }

    private function move(string $from, string $to, bool $renumberRestarted = false): void
    {
        $map = [];

        foreach (self::SERIES as [$table, $column, $start]) {
            // First, so a restarted serial never holds the number an old one is about to take
            if ($renumberRestarted) {
                $map += $this->renumberRestarted($table, $column, $start, $from, $to);
            }

            foreach ($this->rows($table, $column, $start.$from.'-') as $row) {
                $new = $start.$to.'-'.substr($row->{$column}, strlen($start.$from.'-'));
                $map[$row->{$column}] = $new;
                $this->write($table, $column, $row, $new);
            }
        }

        $this->renameInVouchers($map);

        DB::table('nas_freights_branches')->where('code', $from)->update(['code' => $to]);
    }

    /**
     * @return array<string, string> old number => new number
     */
    private function renumberRestarted(string $table, string $column, string $start, string $from, string $to): array
    {
        $shape = '/^'.$start.'('.$from.'|'.$to.')-((?:[A-Z]{2}-)?)(\d{4})-(\d+)(.*)$/';
        $highest = $highestOld = $underNewCode = $map = [];

        foreach ($this->rows($table, $column, $start.$from.'-', $start.$to.'-') as $row) {
            if (! preg_match($shape, $row->{$column}, $part)) {
                continue;
            }

            [, $code, , $year, $serial] = $part;
            $highest[$year] = max($highest[$year] ?? 0, (int) $serial);

            if ($code === $from) {
                $highestOld[$year] = max($highestOld[$year] ?? 0, (int) $serial);
            } else {
                $underNewCode[] = [$row, $part];
            }
        }

        foreach ($underNewCode as [$row, [, , $type, $year, $serial, $tail]]) {
            if ((int) $serial > ($highestOld[$year] ?? 0)) {
                continue;
            }

            $new = $start.$to.'-'.$type.$year.'-'.str_pad((string) ++$highest[$year], 7, '0', STR_PAD_LEFT).$tail;
            $map[$row->{$column}] = $new;
            $this->write($table, $column, $row, $new);
        }

        return $map;
    }

    private function rows(string $table, string $column, string ...$starts): Collection
    {
        return DB::table($table)
            ->where(function ($query) use ($column, $starts) {
                foreach ($starts as $start) {
                    $query->orWhere($column, 'like', $start.'%');
                }
            })
            ->orderBy('id')
            ->get($column === 'bill_no' ? ['id', 'bill_no', 'delivery_no'] : ['id', $column]);
    }

    /** The query builder leaves `updated_at` alone: the document itself did not change. */
    private function write(string $table, string $column, object $row, string $new): void
    {
        $values = [$column => $new];

        // A bill made here or uploaded repeats its number as the delivery number
        if ($column === 'bill_no' && $row->delivery_no === $row->bill_no) {
            $values['delivery_no'] = $new;
        }

        DB::table($table)->where('id', $row->id)->update($values);
    }

    /**
     * Posted vouchers keep their own copy of a number.
     *
     * @param  array<string, string>  $map  old number => new number
     */
    private function renameInVouchers(array $map): void
    {
        if ($map === []) {
            return;
        }

        $vouchers = DB::table('acc_vouchers')
            ->where('company_id', DB::table('companies')->where('slug', 'nas-freights')->value('id'));

        (clone $vouchers)->chunkById(500, fn (Collection $rows) => $rows->each(
            fn (object $row) => $this->replace('acc_vouchers', $row, ['source_doc_no', 'narration'], $map)
        ));

        DB::table('acc_voucher_lines')->whereIn('voucher_id', $vouchers->select('id'))->whereNotNull('narration')
            ->chunkById(500, fn (Collection $rows) => $rows->each(
                fn (object $row) => $this->replace('acc_voucher_lines', $row, ['narration'], $map)
            ));
    }

    /**
     * @param  list<string>  $columns
     * @param  array<string, string>  $map
     */
    private function replace(string $table, object $row, array $columns, array $map): void
    {
        $changed = [];

        foreach ($columns as $column) {
            if ($row->{$column} !== null && ($new = strtr($row->{$column}, $map)) !== $row->{$column}) {
                $changed[$column] = $new;
            }
        }

        if ($changed !== []) {
            DB::table($table)->where('id', $row->id)->update($changed);
        }
    }
};
