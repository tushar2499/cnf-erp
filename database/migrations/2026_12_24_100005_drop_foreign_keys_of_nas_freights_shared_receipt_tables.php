<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The shared receipt tables are only a backup now (context/plans/069). Their foreign keys would still block
 * deleting a bill or booking after its receipt is deleted, so they go.
 */
return new class extends Migration
{
    /** [table => [foreign key name => [column, referenced table, on delete]]] */
    private const FOREIGN_KEYS = [
        'nas_freights_freight_receipt_items' => [
            'nf_fr_items_receipt_fk' => ['receipt_id', 'nas_freights_freight_receipts', 'cascade'],
            'nf_fr_items_bank_fk'    => ['bank_id', 'nas_freights_banks', 'set null'],
        ],
        'nas_freights_freight_receipt_allocations' => [
            'nf_fr_alloc_receipt_fk' => ['receipt_id', 'nas_freights_freight_receipts', 'cascade'],
            'nf_fr_alloc_ebill_fk'   => ['export_bill_id', 'nas_freights_freight_export_booking_bills', 'restrict'],
            'nf_fr_alloc_ibill_fk'   => ['import_bill_id', 'nas_freights_freight_import_booking_bills', 'restrict'],
            'nf_fr_alloc_ebook_fk'   => ['export_booking_id', 'nas_freights_freight_export_bookings', 'restrict'],
            'nf_fr_alloc_ibook_fk'   => ['import_booking_id', 'nas_freights_freight_bookings', 'restrict'],
        ],
    ];

    public function up(): void
    {
        foreach (self::FOREIGN_KEYS as $tableName => $keys) {
            $existing = collect(Schema::getForeignKeys($tableName))->pluck('columns')->flatten();

            Schema::table($tableName, function (Blueprint $table) use ($keys, $existing) {
                foreach ($keys as $name => [$column]) {
                    if ($existing->contains($column)) {
                        // SQLite (tests) only knows a foreign key by its column, MySQL by its name.
                        $table->dropForeign(DB::getDriverName() === 'sqlite' ? [$column] : $name);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::FOREIGN_KEYS as $tableName => $keys) {
            Schema::table($tableName, function (Blueprint $table) use ($keys) {
                foreach ($keys as $name => [$column, $on, $onDelete]) {
                    $table->foreign($column, $name)->references('id')->on($on)->onDelete($onDelete);
                }
            });
        }
    }
};
