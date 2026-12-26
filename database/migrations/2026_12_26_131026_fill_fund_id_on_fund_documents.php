<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Table => [old column, new column, old accounts table, its account number column]. */
    private const COLUMNS = [
        'chevron_money_receipt_items'                => ['account_id', 'fund_id', 'chevron_accounts', 'account_no'],
        'acc_statements'                             => ['chevron_account_id', 'fund_id', 'chevron_accounts', 'account_no'],
        'acc_statement_uploads'                      => ['chevron_account_id', 'fund_id', 'chevron_accounts', 'account_no'],
        'nas_freights_freight_export_booking_bills'  => ['bank_id', 'fund_id', 'nas_freights_banks', 'account_number'],
        'nas_freights_freight_import_booking_bills'  => ['bank_id', 'fund_id', 'nas_freights_banks', 'account_number'],
        'nas_freights_export_money_receipt_items'    => ['bank_id', 'fund_id', 'nas_freights_banks', 'account_number'],
        'nas_freights_import_money_receipt_items'    => ['bank_id', 'fund_id', 'nas_freights_banks', 'account_number'],
        'nas_freights_transport_money_receipt_items' => ['bank_id', 'fund_id', 'nas_freights_banks', 'account_number'],
        'nas_trading_lcs'                            => ['opening_bank_id', 'opening_fund_id', 'nas_trading_banks', 'account_no'],
    ];

    /**
     * Points every saved document at the copy of the account it already uses, in one transaction, and checks
     * that the account number is the same. A document whose account was deleted is left empty and listed. Safe to run again.
     */
    public function up(): void
    {
        DB::transaction(function () {
            foreach (self::COLUMNS as $table => [$old, $new, $source, $number]) {
                if (Schema::hasTable($table) && Schema::hasTable($source) && Schema::hasColumn($table, $old)) {
                    $this->fill($table, $old, $new, $source, $number);
                }
            }
        });
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => [, $new]) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $new)) {
                DB::table($table)->update([$new => null]);
            }
        }
    }

    private function fill(string $table, string $old, string $new, string $source, string $number): void
    {
        foreach (DB::table('acc_funds')->where('legacy_source', $source)->pluck('id', 'legacy_id') as $legacyId => $fundId) {
            DB::table($table)->where($old, $legacyId)->whereNull($new)->update([$new => $fundId]);
        }

        $orphans = DB::table($table)->whereNotNull($old)->whereNotIn($old, DB::table($source)->select('id'))->pluck('id');
        if ($orphans->isNotEmpty()) {
            $message = "{$table}: {$orphans->count()} rows point at a deleted account and stay empty (ids {$orphans->implode(', ')}).";
            Log::warning($message);
            if (! app()->runningUnitTests()) {
                echo PHP_EOL.'  '.$message.PHP_EOL;
            }
        }

        $wrong = DB::table("{$table} as d")
            ->join("{$source} as s", 's.id', '=', "d.{$old}")
            ->leftJoin('acc_funds as f', 'f.id', '=', "d.{$new}")
            ->where(fn ($q) => $q->whereNull('f.id')->orWhereRaw("COALESCE(s.{$number}, '') <> COALESCE(f.account_no, '')"))
            ->count();
        if ($wrong > 0) {
            throw new RuntimeException("{$table}: {$wrong} rows do not point at the same account number as before. Nothing was kept.");
        }
    }
};
