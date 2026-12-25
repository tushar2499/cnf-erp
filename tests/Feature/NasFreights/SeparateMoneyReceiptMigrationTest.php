<?php

namespace Tests\Feature\NasFreights;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The plan 069 migrations: shared export and import receipts move to their own tables, and the receipts of
 * the old transport screen move to the transport tables.
 */
class SeparateMoneyReceiptMigrationTest extends TestCase
{
    private const EXPORT_BILLS = 'nas_freights_freight_export_booking_bills';

    private const IMPORT_BILLS = 'nas_freights_freight_import_booking_bills';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::enableForeignKeyConstraints();

        foreach ([
            self::EXPORT_BILLS, self::IMPORT_BILLS, 'nas_freights_banks', 'nas_freights_bookings',
            'nas_freights_freight_export_bookings', 'nas_freights_freight_bookings',
        ] as $name) {
            Schema::create($name, fn (Blueprint $table) => $table->id());
        }

        Schema::create('nas_freights_customer_bills', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->string('status');
        });

        Schema::create('nas_freights_money_receipts', function (Blueprint $table) {
            $table->id();
            foreach (['receipt_no', 'receipt_date', 'customer_name', 'bill_no', 'payment_mode', 'reference_no', 'note', 'hard_copy_no'] as $column) {
                $table->string($column)->nullable();
            }
            foreach (['branch_id', 'customer_id', 'bill_id', 'created_by', 'updated_by'] as $column) {
                $table->unsignedBigInteger($column)->nullable();
            }
            $table->decimal('amount_received', 14, 2)->default(0);
            $table->timestamps();
        });
    }

    private function migration(string $name): Migration
    {
        return require database_path("migrations/2026_12_24_{$name}.php");
    }

    public function test_shared_receipts_are_copied_with_their_ids_and_stop_blocking_their_bills(): void
    {
        $this->migration('000002_create_nas_freights_freight_receipts_tables')->up();
        DB::table(self::EXPORT_BILLS)->insert(['id' => 1]);
        DB::table(self::IMPORT_BILLS)->insert(['id' => 2]);

        foreach ([7 => 'export', 8 => 'import'] as $id => $direction) {
            DB::table('nas_freights_freight_receipts')->insert([
                'id'           => $id, 'direction' => $direction, 'receipt_no' => "R-{$id}", 'branch_id' => 1, 'receipt_date' => '2026-12-01',
                'receipt_type' => 'Bill', 'party_type' => 'Customer', 'customer_id' => 3, 'party_name' => 'Acme', 'total_amount' => 100,
            ]);
            DB::table('nas_freights_freight_receipt_items')->insert(['id' => $id + 10, 'receipt_id' => $id, 'payment_type' => 'Cash', 'amount' => 100]);
            DB::table('nas_freights_freight_receipt_allocations')->insert([
                'id' => $id + 20, 'receipt_id' => $id, "{$direction}_bill_id" => $direction === 'export' ? 1 : 2, 'amount' => 100,
            ]);
        }

        foreach (['100001_create_nas_freights_export', '100003_create_nas_freights_import'] as $prefix) {
            $this->migration("{$prefix}_money_receipt_tables")->up();
        }

        $copies = [$this->migration('100002_copy_nas_freights_export_money_receipts'), $this->migration('100004_copy_nas_freights_import_money_receipts')];

        // A second run adds nothing.
        foreach ([...$copies, ...$copies] as $copy) {
            $copy->up();
        }

        foreach (['export' => [7, 1], 'import' => [8, 2]] as $x => [$id, $billId]) {
            $this->assertSame([$id], DB::table("nas_freights_{$x}_money_receipts")->pluck('id')->all());
            $this->assertSame([$id + 10], DB::table("nas_freights_{$x}_money_receipt_items")->pluck('id')->all());
            $allocation = DB::table("nas_freights_{$x}_money_receipt_allocations")->sole();
            $this->assertSame([$id + 20, $id, $billId], [$allocation->id, $allocation->receipt_id, $allocation->bill_id]);

            // The new allocation still holds its bill.
            $this->assertThrows(fn () => DB::table($x === 'export' ? self::EXPORT_BILLS : self::IMPORT_BILLS)->where('id', $billId)->delete(), QueryException::class);
        }

        $this->migration('100005_drop_foreign_keys_of_nas_freights_shared_receipt_tables')->up();
        DB::table('nas_freights_export_money_receipts')->delete();
        DB::table(self::EXPORT_BILLS)->where('id', 1)->delete();

        $this->assertSame(0, DB::table(self::EXPORT_BILLS)->count());
        $this->assertSame(2, DB::table('nas_freights_freight_receipt_allocations')->count(), 'The backup rows stay.');
    }

    public function test_old_transport_receipts_are_copied_and_short_bills_go_back_to_confirmed(): void
    {
        DB::table('nas_freights_customer_bills')->insert([
            ['id' => 1, 'branch_id' => 2, 'total_amount' => 1000, 'status' => 'Paid'],
            ['id' => 2, 'branch_id' => 1, 'total_amount' => 500, 'status' => 'Paid'],
        ]);
        $old = fn (int $id, ?int $billId, float $amount, array $extra = []) => DB::table('nas_freights_money_receipts')->insert($extra + [
            'id'            => $id, 'receipt_no' => "MR-00000{$id}", 'receipt_date' => '2026-12-01', 'bill_id' => $billId, 'bill_no' => "B-{$id}",
            'customer_id'   => 3, 'customer_name' => 'Acme', 'amount_received' => $amount, 'payment_mode' => 'Online', 'reference_no' => 'TX-1',
        ]);
        $old(4, 1, 400);
        $old(5, 2, 600, ['branch_id' => 1, 'payment_mode' => 'Cash', 'note' => 'Over paid']);
        $old(6, null, 50, ['note' => 'Lost']);

        $this->migration('100006_create_nas_freights_transport_money_receipt_tables')->up();
        $copy = $this->migration('100008_copy_nas_freights_old_transport_money_receipts');
        $copy->up();
        $copy->up();

        $receipts = DB::table('nas_freights_transport_money_receipts')->orderBy('id')->get();
        $this->assertSame([4, 5, 6], $receipts->pluck('id')->all());
        $this->assertSame([2, 1, 1], $receipts->pluck('branch_id')->all(), 'The bill gives the branch when the receipt has none.');
        $this->assertSame('Lost — Old bill B-6', $receipts->last()->description);
        $this->assertSame(
            ['Mobile Banking', 'Cash', 'Mobile Banking'],
            DB::table('nas_freights_transport_money_receipt_items')->orderBy('id')->pluck('payment_type')->all(),
        );
        $this->assertSame(2, DB::table('nas_freights_transport_money_receipt_allocations')->count());

        $bills = DB::table('nas_freights_customer_bills')->orderBy('id')->get();
        $this->assertSame(['Approved', 'Paid'], $bills->pluck('status')->all());
        $this->assertSame([[400.0, 0.0], [600.0, 100.0]], $bills->map(fn ($b) => [(float) $b->received_amount, (float) $b->excess_amount])->all());
    }

    public function test_edit_and_delete_permissions_are_added_once(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('company_id');
            $table->string('guard_name');
            $table->string('module');
            $table->integer('sorting_order');
            $table->timestamps();
        });

        $migration = $this->migration('100007_add_nas_freights_transport_money_receipt_permissions');
        $migration->up();
        $migration->up();

        $this->assertSame(
            ['freight.money-receipt.edit', 'freight.money-receipt.delete'],
            DB::table('permissions')->where('company_id', 2)->orderBy('sorting_order')->pluck('name')->all(),
        );
    }
}
