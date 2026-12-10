<?php

namespace Tests\Feature\NasFreights;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PartyDocumentNumberMigrationTest extends TestCase
{
    private const INVOICES = 'nas_freights_freight_export_booking_party_invoices';

    private const DOCUMENTS = 'nas_freights_freight_export_booking_documents';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create(self::INVOICES, function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('export_booking_id');
            $table->string('invoice_no');
            $table->date('invoice_date')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create(self::DOCUMENTS, function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('export_booking_id');
            $table->string('doc_type', 20);
            $table->string('doc_no')->nullable();
            $table->date('doc_date')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_10_125953_add_party_document_no_to_nas_freights_export_booking_party_invoices_and_documents.php');
    }

    /**
     * @param  array<int, array{0: int, 1: string, 2: ?string, 3: int}>  $rows  [booking id, type, number, sort order]
     */
    private function addDocumentRows(array $rows): void
    {
        foreach ($rows as [$bookingId, $type, $number, $sortOrder]) {
            DB::table(self::DOCUMENTS)->insert([
                'export_booking_id' => $bookingId,
                'doc_type'          => $type,
                'doc_no'            => $number,
                'doc_date'          => $number === null ? '2026-08-19' : null,
                'sort_order'        => $sortOrder,
            ]);
        }
    }

    /**
     * Every old column of every row, so a before and after copy can be compared.
     *
     * @return array<int, array<string, mixed>>
     */
    private function oldColumns(string $table): array
    {
        return DB::table($table)->orderBy('id')->get()
            ->map(fn (object $row) => collect((array) $row)->except('party_document_no')->all())
            ->all();
    }

    public function test_it_numbers_each_row_from_its_saved_position_and_changes_nothing_else(): void
    {
        DB::table(self::INVOICES)->insert([
            ['export_booking_id' => 1, 'invoice_no' => 'PI-1', 'invoice_date' => '2026-08-22', 'sort_order' => 0],
            ['export_booking_id' => 1, 'invoice_no' => 'PI-2', 'invoice_date' => null, 'sort_order' => 1],
            ['export_booking_id' => 2, 'invoice_no' => 'PI-9', 'invoice_date' => null, 'sort_order' => 0],
        ]);
        $this->addDocumentRows([
            [1, 'export_bl', 'BL-1', 0],
            [1, 'shipping_bill', 'SB-1', 0],
            [1, 'shipping_bill', 'SB-2', 1],
            [2, 'hawb_hbl', 'HB-1', 0],
        ]);
        $invoicesBefore = $this->oldColumns(self::INVOICES);
        $documentsBefore = $this->oldColumns(self::DOCUMENTS);

        $this->migration()->up();

        $this->assertSame([1, 2, 1], DB::table(self::INVOICES)->orderBy('id')->pluck('party_document_no')->map(fn ($n) => (int) $n)->all());
        $this->assertSame([1, 1, 2, 1], DB::table(self::DOCUMENTS)->orderBy('id')->pluck('party_document_no')->map(fn ($n) => (int) $n)->all());
        $this->assertSame($invoicesBefore, $this->oldColumns(self::INVOICES), 'No old column of an invoice row changed.');
        $this->assertSame($documentsBefore, $this->oldColumns(self::DOCUMENTS), 'No old column of a document row changed.');
        $this->assertSame(3, DB::table(self::INVOICES)->count());
        $this->assertSame(4, DB::table(self::DOCUMENTS)->count());
    }

    public function test_a_booking_with_two_rows_of_one_type_becomes_two_party_documents(): void
    {
        $this->addDocumentRows([
            [91, 'exp', '2661-013281-2026', 0],
            [91, 'exp', '2661-013282-2026', 1],
        ]);

        $this->migration()->up();

        $this->assertSame(
            ['2661-013281-2026' => 1, '2661-013282-2026' => 2],
            DB::table(self::DOCUMENTS)->pluck('party_document_no', 'doc_no')->map(fn ($n) => (int) $n)->all()
        );
    }

    public function test_rows_saved_with_the_same_position_are_all_kept(): void
    {
        $this->addDocumentRows([
            [5, 'export_bl', 'BL-A', 0],
            [5, 'export_bl', null, 0],
            [5, 'export_bl', 'BL-B', 0],
        ]);

        $this->migration()->up();

        $this->assertSame(3, DB::table(self::DOCUMENTS)->count());
        $this->assertSame([1, 1, 1], DB::table(self::DOCUMENTS)->orderBy('id')->pluck('party_document_no')->map(fn ($n) => (int) $n)->all());
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->addDocumentRows([[1, 'export_bl', 'BL-1', 0], [1, 'export_bl', 'BL-2', 1]]);
        $migration = $this->migration();
        $migration->up();
        DB::table(self::DOCUMENTS)->where('doc_no', 'BL-2')->update(['party_document_no' => 7]);

        $migration->up();

        $this->assertSame(7, (int) DB::table(self::DOCUMENTS)->where('doc_no', 'BL-2')->value('party_document_no'));
        $this->assertSame(2, DB::table(self::DOCUMENTS)->count());
    }

    public function test_it_migrates_empty_tables(): void
    {
        $this->migration()->up();

        $this->assertTrue(Schema::hasColumn(self::INVOICES, 'party_document_no'));
        $this->assertTrue(Schema::hasColumn(self::DOCUMENTS, 'party_document_no'));
        $this->assertSame(0, DB::table(self::DOCUMENTS)->count());
    }

    public function test_a_new_row_without_a_number_defaults_to_the_first_party_document(): void
    {
        $this->migration()->up();

        DB::table(self::DOCUMENTS)->insert(['export_booking_id' => 1, 'doc_type' => 'exp', 'doc_no' => 'EXP-1']);

        $this->assertSame(1, (int) DB::table(self::DOCUMENTS)->value('party_document_no'));
    }

    public function test_down_drops_the_numbers_and_keeps_every_row(): void
    {
        DB::table(self::INVOICES)->insert(['export_booking_id' => 1, 'invoice_no' => 'PI-1', 'sort_order' => 0]);
        $this->addDocumentRows([[1, 'export_bl', 'BL-1', 0], [1, 'export_bl', 'BL-2', 1]]);
        $migration = $this->migration();
        $migration->up();
        $invoicesBefore = $this->oldColumns(self::INVOICES);
        $documentsBefore = $this->oldColumns(self::DOCUMENTS);

        $migration->down();

        $this->assertFalse(Schema::hasColumn(self::INVOICES, 'party_document_no'));
        $this->assertFalse(Schema::hasColumn(self::DOCUMENTS, 'party_document_no'));
        $this->assertSame($invoicesBefore, $this->oldColumns(self::INVOICES));
        $this->assertSame($documentsBefore, $this->oldColumns(self::DOCUMENTS));
    }
}
