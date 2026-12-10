<?php

namespace Tests\Feature\NasFreights;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * The migration that moves the single Export B/L, HAWB/HBL, EXP and S.B. values of a booking into
 * rows. Existing data must be copied whole and the old columns must stay exactly as they were.
 */
class FreightExportBookingDocumentsMigrationTest extends TestCase
{
    private const OLD_COLUMNS = [
        'export_bl_no', 'bl_date', 'hawb_hbl_no', 'hawb_hbl_date',
        'exp_no', 'exp_date', 'invoice_no', 'invoice_date',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('nas_freights_freight_export_bookings', function (Blueprint $table) {
            $table->id();
            $table->string('export_booking_no')->unique();
            $table->string('export_bl_no')->nullable();
            $table->date('bl_date')->nullable();
            $table->string('hawb_hbl_no')->nullable();
            $table->date('hawb_hbl_date')->nullable();
            $table->string('exp_no')->nullable();
            $table->date('exp_date')->nullable();
            $table->string('invoice_no')->nullable();
            $table->date('invoice_date')->nullable();
            $table->timestamps();
        });

        $this->booking(1, [
            'export_bl_no' => 'BL-1', 'bl_date' => '2026-01-01',
            'hawb_hbl_no'  => 'HB-1', 'hawb_hbl_date' => '2026-01-02',
            'exp_no'       => 'EXP-1', 'exp_date' => '2026-01-03',
            'invoice_no'   => 'SB-1', 'invoice_date' => '2026-01-04',
        ]);
        $this->booking(2, ['export_bl_no' => 'ONLY-NO']);
        $this->booking(3, ['bl_date' => '2026-08-19', 'hawb_hbl_no' => '141-5366-5592']);
        $this->booking(4, ['export_bl_no' => 'A,B', 'bl_date' => '2026-10-18']);
        $this->booking(5, ['export_bl_no' => 'INV NO : EXP/WPL-01/04-26']);
        $this->booking(6, ['export_bl_no' => '   ', 'exp_no' => '']);
        $this->booking(7, ['export_bl_no' => ' SP-1 ', 'bl_date' => '2026-02-02']);
        $this->booking(8, []);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function booking(int $id, array $values): void
    {
        DB::table('nas_freights_freight_export_bookings')->insert([
            'id'                => $id,
            'export_booking_no' => 'NASEXP26'.str_pad((string) $id, 3, '0', STR_PAD_LEFT),
            'created_at'        => now(),
            'updated_at'        => now(),
        ] + $values);
    }

    private function migration(): Migration
    {
        return require glob(database_path('migrations/*create_nas_freights_freight_export_booking_documents_table.php'))[0];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function oldColumns(): array
    {
        return DB::table('nas_freights_freight_export_bookings')
            ->orderBy('id')
            ->get(['id', ...self::OLD_COLUMNS])
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    /**
     * @return array<int, array{0: int, 1: ?string, 2: ?string}>
     */
    private function rows(string $type): array
    {
        return DB::table('nas_freights_freight_export_booking_documents')
            ->where('doc_type', $type)
            ->orderBy('export_booking_id')
            ->orderBy('sort_order')
            ->get()
            ->map(fn ($row) => [$row->export_booking_id, $row->doc_no, $row->doc_date])
            ->all();
    }

    public function test_every_number_and_date_is_copied_into_rows(): void
    {
        $this->migration()->up();

        $this->assertSame([
            [1, 'BL-1', '2026-01-01'],
            [2, 'ONLY-NO', null],
            [3, null, '2026-08-19'],
            [4, 'A,B', '2026-10-18'],
            [5, 'INV NO : EXP/WPL-01/04-26', null],
            [7, 'SP-1', '2026-02-02'],
        ], $this->rows('export_bl'));
        $this->assertSame([[1, 'HB-1', '2026-01-02'], [3, '141-5366-5592', null]], $this->rows('hawb_hbl'));
        $this->assertSame([[1, 'EXP-1', '2026-01-03']], $this->rows('exp'));
        $this->assertSame([[1, 'SB-1', '2026-01-04']], $this->rows('shipping_bill'));
    }

    public function test_a_date_without_a_number_is_kept(): void
    {
        $this->migration()->up();

        $this->assertContains([3, null, '2026-08-19'], $this->rows('export_bl'));
    }

    public function test_a_blank_booking_gets_no_row(): void
    {
        $this->migration()->up();

        $this->assertSame([], DB::table('nas_freights_freight_export_booking_documents')
            ->whereIn('export_booking_id', [6, 8])->get()->all());
    }

    public function test_the_old_columns_are_left_exactly_as_they_were(): void
    {
        $before = $this->oldColumns();

        $this->migration()->up();

        $this->assertSame($before, $this->oldColumns());
        foreach (self::OLD_COLUMNS as $column) {
            $this->assertTrue(Schema::hasColumn('nas_freights_freight_export_bookings', $column), "{$column} was dropped");
        }
    }

    public function test_a_second_run_adds_nothing(): void
    {
        $this->migration()->up();
        $count = DB::table('nas_freights_freight_export_booking_documents')->count();

        $this->migration()->up();

        $this->assertSame($count, DB::table('nas_freights_freight_export_booking_documents')->count());
    }

    public function test_a_run_stops_with_an_error_when_a_value_was_not_copied(): void
    {
        Schema::create('nas_freights_freight_export_booking_documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('export_booking_id');
            $table->string('doc_type', 20);
            $table->string('doc_no')->nullable();
            $table->date('doc_date')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
        DB::unprepared("CREATE TRIGGER lose_one BEFORE INSERT ON nas_freights_freight_export_booking_documents WHEN NEW.doc_no = 'ONLY-NO' BEGIN SELECT RAISE(IGNORE); END;");

        $before = $this->oldColumns();

        try {
            $this->migration()->up();
            $this->fail('The migration must stop when a value is missing from the copy.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('export_bl', $exception->getMessage());
            $this->assertStringContainsString('Nothing was changed on the booking table', $exception->getMessage());
        }

        $this->assertSame($before, $this->oldColumns());
    }

    public function test_deleting_a_booking_deletes_its_rows_and_only_its_rows(): void
    {
        $this->migration()->up();

        DB::table('nas_freights_freight_export_bookings')->where('id', 1)->delete();

        $this->assertSame(0, DB::table('nas_freights_freight_export_booking_documents')->where('export_booking_id', 1)->count());
        $this->assertSame(1, DB::table('nas_freights_freight_export_booking_documents')->where('export_booking_id', 2)->count());
    }

    public function test_rolling_back_writes_the_first_row_of_each_group_into_the_old_columns(): void
    {
        $migration = $this->migration();
        $migration->up();

        DB::table('nas_freights_freight_export_booking_documents')->insert([
            'export_booking_id' => 1, 'doc_type' => 'export_bl', 'doc_no' => 'BL-1-SECOND', 'doc_date' => null,
            'sort_order'        => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('nas_freights_freight_export_booking_documents')->where('export_booking_id', 1)->where('doc_type', 'exp')->delete();
        DB::table('nas_freights_freight_export_booking_documents')->insert([
            'export_booking_id' => 8, 'doc_type' => 'shipping_bill', 'doc_no' => 'NEW-SB', 'doc_date' => '2026-12-01',
            'sort_order'        => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $migration->down();

        $this->assertFalse(Schema::hasTable('nas_freights_freight_export_booking_documents'));

        $first = DB::table('nas_freights_freight_export_bookings')->where('id', 1)->first();
        $this->assertSame('BL-1', $first->export_bl_no);
        $this->assertSame('2026-01-01', $first->bl_date);
        $this->assertNull($first->exp_no, 'A group cleared after the migration is cleared in the old columns too.');

        $added = DB::table('nas_freights_freight_export_bookings')->where('id', 8)->first();
        $this->assertSame('NEW-SB', $added->invoice_no);
        $this->assertSame('2026-12-01', $added->invoice_date);

        $dateOnly = DB::table('nas_freights_freight_export_bookings')->where('id', 3)->first();
        $this->assertNull($dateOnly->export_bl_no);
        $this->assertSame('2026-08-19', $dateOnly->bl_date);
    }
}
