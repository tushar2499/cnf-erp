<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TABLE = 'nas_freights_freight_export_bookings';

    private const SUFFIX = '/[_-]PJ(\d*)$/i';

    /**
     * Export jobs saved before the parent reference existed already carry "_PJ", "_PJ1" or "-PJ1" in their
     * number. Each one is linked to the job of its branch whose number is the part before the suffix. No
     * number changes. A job stays unlinked when that parent is missing or its place is already taken.
     */
    public function up(): void
    {
        DB::table(self::TABLE)
            ->where('export_booking_no', 'like', '%PJ%')
            ->whereNull('parent_booking_id')
            ->select(['id', 'branch_id', 'export_booking_no'])
            ->chunkById(500, function ($bookings) {
                foreach ($bookings as $booking) {
                    if (preg_match(self::SUFFIX, $booking->export_booking_no, $match) !== 1) {
                        continue;
                    }

                    $parentNo = substr($booking->export_booking_no, 0, -strlen($match[0]));

                    if ($parentNo === '' || preg_match(self::SUFFIX, $parentNo) === 1) {
                        continue;
                    }

                    $parentId = DB::table(self::TABLE)
                        ->where('branch_id', $booking->branch_id)
                        ->where('export_booking_no', $parentNo)
                        ->whereNull('parent_booking_id')
                        ->orderBy('id')
                        ->value('id');
                    $seq = $match[1] === '' ? 1 : ((int) $match[1]) + 1;

                    if ($parentId === null || DB::table(self::TABLE)->where('parent_booking_id', $parentId)->where('partial_seq', $seq)->exists()) {
                        continue;
                    }

                    DB::table(self::TABLE)->where('id', $booking->id)->update([
                        'parent_booking_id' => $parentId,
                        'partial_seq'       => $seq,
                    ]);
                }
            });
    }

    public function down(): void
    {
        DB::table(self::TABLE)
            ->whereNotNull('parent_booking_id')
            ->update(['parent_booking_id' => null, 'partial_seq' => null]);
    }
};
