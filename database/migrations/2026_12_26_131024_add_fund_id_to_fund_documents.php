<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Table => [old column, new column that points at acc_funds]. The old column stays until plan 071 phase 7. */
    private const COLUMNS = [
        'chevron_money_receipt_items'                => ['account_id', 'fund_id'],
        'acc_statements'                             => ['chevron_account_id', 'fund_id'],
        'acc_statement_uploads'                      => ['chevron_account_id', 'fund_id'],
        'nas_freights_freight_export_booking_bills'  => ['bank_id', 'fund_id'],
        'nas_freights_freight_import_booking_bills'  => ['bank_id', 'fund_id'],
        'nas_freights_export_money_receipt_items'    => ['bank_id', 'fund_id'],
        'nas_freights_import_money_receipt_items'    => ['bank_id', 'fund_id'],
        'nas_freights_transport_money_receipt_items' => ['bank_id', 'fund_id'],
        'nas_trading_lcs'                            => ['opening_bank_id', 'opening_fund_id'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $name => [$old, $new]) {
            if (! Schema::hasTable($name) || Schema::hasColumn($name, $new)) {
                continue;
            }

            Schema::table($name, function (Blueprint $table) use ($name, $old, $new) {
                $column = $table->foreignId($new)->nullable();
                if (Schema::hasColumn($name, $old)) {
                    $column->after($old);
                }
                $column->constrained('acc_funds')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $name => [, $new]) {
            if (Schema::hasTable($name) && Schema::hasColumn($name, $new)) {
                Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId($new));
            }
        }
    }
};
