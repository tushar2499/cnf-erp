<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const BOOKINGS = 'nas_freights_freight_export_bookings';

    private const DOCUMENTS = 'nas_freights_freight_export_booking_documents';

    /**
     * Document type => [old number column, old date column] on the booking.
     * The old columns are never dropped or changed: they stay as the untouched original.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const GROUPS = [
        'export_bl'     => ['export_bl_no', 'bl_date'],
        'hawb_hbl'      => ['hawb_hbl_no', 'hawb_hbl_date'],
        'exp'           => ['exp_no', 'exp_date'],
        'shipping_bill' => ['invoice_no', 'invoice_date'],
    ];

    public function up(): void
    {
        // Already in use: the old columns are stale, so copying them again would bring back removed rows
        // (context/plans/048).
        if (Schema::hasTable(self::DOCUMENTS) && DB::table(self::DOCUMENTS)->exists()) {
            return;
        }

        if (! Schema::hasTable(self::DOCUMENTS)) {
            Schema::create(self::DOCUMENTS, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('export_booking_id');
                $table->string('doc_type', 20);
                $table->string('doc_no')->nullable();
                $table->date('doc_date')->nullable();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(['export_booking_id', 'doc_type'], 'febd_booking_type_index');
                $table->foreign('export_booking_id', 'febd_export_booking_foreign')
                    ->references('id')->on(self::BOOKINGS)->cascadeOnDelete();
            });
        }

        foreach (self::GROUPS as $type => [$numberColumn, $dateColumn]) {
            $this->copyGroup($type, $numberColumn, $dateColumn);
        }

        $this->assertEveryValueCopied();
    }

    /**
     * Writes the first row of each group back into the old columns, so the previous
     * version of the screen sees the current values. Later rows of a group exist only
     * in the new table and are lost by a rollback.
     */
    public function down(): void
    {
        if (Schema::hasTable(self::DOCUMENTS)) {
            DB::transaction(function () {
                foreach (self::GROUPS as $type => [$numberColumn, $dateColumn]) {
                    DB::table(self::BOOKINGS)->update([$numberColumn => null, $dateColumn => null]);

                    DB::table(self::DOCUMENTS)
                        ->where('doc_type', $type)
                        ->orderBy('sort_order')
                        ->orderBy('id')
                        ->get()
                        ->unique('export_booking_id')
                        ->each(fn ($document) => DB::table(self::BOOKINGS)
                            ->where('id', $document->export_booking_id)
                            ->update([$numberColumn => $document->doc_no, $dateColumn => $document->doc_date]));
                }
            });
        }

        Schema::dropIfExists(self::DOCUMENTS);
    }

    /**
     * Copies every booking that has a number or a date. A booking that already has a row
     * of this type is skipped, so a second run adds nothing.
     */
    private function copyGroup(string $type, string $numberColumn, string $dateColumn): void
    {
        $this->bookingsWithValue($numberColumn, $dateColumn)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from(self::DOCUMENTS.' as d')
                ->whereColumn('d.export_booking_id', 'b.id')
                ->where('d.doc_type', $type))
            ->orderBy('b.id')
            ->get(['b.id', 'b.'.$numberColumn.' as doc_no', 'b.'.$dateColumn.' as doc_date'])
            ->chunk(500)
            ->each(fn ($bookings) => DB::table(self::DOCUMENTS)->insert(
                $bookings->map(fn ($booking) => [
                    'export_booking_id' => $booking->id,
                    'doc_type'          => $type,
                    'doc_no'            => trim((string) $booking->doc_no) === '' ? null : trim((string) $booking->doc_no),
                    'doc_date'          => $booking->doc_date,
                    'sort_order'        => 0,
                    'created_at'        => now(),
                    'updated_at'        => now(),
                ])->all()
            ));
    }

    /**
     * Stops the migration when a group has fewer rows than the bookings that hold a value.
     */
    private function assertEveryValueCopied(): void
    {
        foreach (self::GROUPS as $type => [$numberColumn, $dateColumn]) {
            $expected = $this->bookingsWithValue($numberColumn, $dateColumn)->count();
            $copied = DB::table(self::DOCUMENTS)->where('doc_type', $type)->count();

            if ($copied < $expected) {
                throw new RuntimeException("Export booking {$type}: {$expected} bookings have a value but only {$copied} were copied. Nothing was changed on the booking table.");
            }
        }
    }

    private function bookingsWithValue(string $numberColumn, string $dateColumn): Builder
    {
        return DB::table(self::BOOKINGS.' as b')
            ->where(fn ($query) => $query
                ->whereRaw("TRIM(COALESCE(b.{$numberColumn}, '')) <> ''")
                ->orWhereNotNull('b.'.$dateColumn));
    }
};
