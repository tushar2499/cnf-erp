<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The two tables whose rows are tied together into one Party Document by the new number.
     *
     * @var list<string>
     */
    private const TABLES = [
        'nas_freights_freight_export_booking_party_invoices',
        'nas_freights_freight_export_booking_documents',
    ];

    /**
     * Adds the Party Document number and fills it from the saved position (sort_order + 1).
     * No row is added, changed or deleted, and no column is dropped.
     */
    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasColumn($table, 'party_document_no')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->unsignedSmallInteger('party_document_no')->default(1)->after('export_booking_id');
                });

                DB::table($table)->update(['party_document_no' => DB::raw('sort_order + 1')]);
            }
        }

        $this->assertEveryRowHasANumber();
    }

    /**
     * The rows stay, flat as before; only the grouping number goes.
     */
    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasColumn($table, 'party_document_no')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->dropColumn('party_document_no');
                });
            }
        }
    }

    private function assertEveryRowHasANumber(): void
    {
        foreach (self::TABLES as $table) {
            $unnumbered = DB::table($table)->where('party_document_no', '<', 1)->count();

            if ($unnumbered > 0) {
                throw new RuntimeException("{$table}: {$unnumbered} rows have no Party Document number.");
            }
        }
    }
};
