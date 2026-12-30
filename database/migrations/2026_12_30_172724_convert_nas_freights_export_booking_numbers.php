<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Old export numbers become NF_EX{code}-{year}-800{last 3 digits}, a partial suffix kept:
 * NASEXP26037_PJ → NF_EXDHK-2026-800037_PJ. The year is the booking date's.
 *
 * A number of any other shape (NAS/TB/RENATA/01/2026, 26254, "NASEXP126 & 151") stays as it is, and
 * so does one whose new number is already taken.
 */
return new class extends Migration
{
    private const BOOKINGS = 'nas_freights_freight_export_bookings';

    private const EXPENSES = 'nas_freights_freight_booking_expenses';

    private const CHANGES = 'nas_freights_export_booking_no_changes';

    /** NASEXP or the mistyped NASWEXP, 2 year digits, 3 serial digits, maybe a suffix such as _PJ1. */
    private const OLD_NUMBER = '/^NASW?EXP(\d{2})(\d{3})([_-]P[A-Z]\d*)?$/i';

    public function up(): void
    {
        DB::transaction(function () {
            $codes = DB::table('nas_freights_branches')->get(['id', 'code', 'export_job_code'])
                ->mapWithKeys(fn (object $branch) => [$branch->id => $branch->export_job_code ?: $branch->code ?: 'XX']);

            $bookings = DB::table(self::BOOKINGS)->orderBy('id')->get(['id', 'export_booking_no', 'branch_id', 'booking_date']);
            $taken = $bookings->mapWithKeys(fn (object $booking) => [mb_strtoupper($booking->export_booking_no) => true])->all();

            // Correct numbers first, so a mistyped one never takes the place of a correct one.
            $correctFirst = $bookings->sortBy(fn (object $booking) => str_starts_with(
                $booking->export_booking_no,
                'NASEXP'.substr((string) $booking->booking_date, 2, 2),
            ) ? 0 : 1);

            foreach ($correctFirst as $booking) {
                if (! preg_match(self::OLD_NUMBER, preg_replace('/\s+/', '', $booking->export_booking_no), $part)) {
                    continue;
                }

                $year = substr((string) $booking->booking_date, 0, 4) ?: '20'.$part[1];
                $newNo = 'NF_EX'.($codes[$booking->branch_id] ?? 'XX').'-'.$year.'-800'.$part[2].strtoupper($part[3] ?? '');

                if (isset($taken[mb_strtoupper($newNo)])) {
                    continue;
                }

                $taken[mb_strtoupper($newNo)] = true;

                $this->change('booking', self::BOOKINGS, 'export_booking_no', $booking->id, $booking->export_booking_no, $newNo);

                // The expense of a job keeps its own copy of the number.
                $expenses = DB::table(self::EXPENSES)
                    ->where('booking_type', 'export')
                    ->where('booking_id', $booking->id)
                    ->get(['id', 'booking_no']);

                foreach ($expenses as $expense) {
                    $this->change('expense', self::EXPENSES, 'booking_no', $expense->id, $expense->booking_no, $newNo);
                }
            }
        });
    }

    /** A number edited after the conversion is left as it is. */
    public function down(): void
    {
        DB::transaction(function () {
            foreach (DB::table(self::CHANGES)->get() as $change) {
                [$table, $column] = $change->source === 'booking'
                    ? [self::BOOKINGS, 'export_booking_no']
                    : [self::EXPENSES, 'booking_no'];

                DB::table($table)->where('id', $change->row_id)->where($column, $change->new_no)
                    ->update([$column => $change->old_no]);
            }

            DB::table(self::CHANGES)->delete();
        });
    }

    private function change(string $source, string $table, string $column, int $id, ?string $oldNo, string $newNo): void
    {
        DB::table(self::CHANGES)->insert(['source' => $source, 'row_id' => $id, 'old_no' => $oldNo, 'new_no' => $newNo]);
        DB::table($table)->where('id', $id)->update([$column => $newNo]);
    }
};
