<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * created_by and updated_by on every business record (context/plans/019).
 *
 * A missing table or an existing column is skipped, so the migration can run again after a
 * partial failure, and tests can run it against the few tables they build.
 */
return new class extends Migration
{
    /** @var list<string> */
    public const TABLES = [
        // Transactions and accounting
        'chevron_jobs', 'chevron_bills', 'chevron_job_expenses', 'chevron_money_receipts',
        'nas_freights_bookings', 'nas_freights_freight_bookings', 'nas_freights_freight_booking_expenses',
        'nas_freights_freight_export_bookings', 'nas_freights_freight_export_booking_bills', 'nas_freights_customer_bills',
        'nas_freights_supplier_bills', 'nas_freights_money_receipts', 'nas_freights_supplier_payments', 'nas_freights_rfqs',
        'nas_trading_lcs', 'nas_trading_lc_expenses', 'nas_trading_shipments', 'nas_trading_deliveries',
        'nas_trading_customer_bills', 'nas_trading_lc_bill_statements', 'nas_trading_money_receipts',
        'acc_vouchers', 'acc_accounts', 'acc_transaction_mappings', 'acc_party_control_heads', 'acc_party_ledgers',
        // Masters
        'chevron_accounts', 'chevron_branches', 'chevron_customers', 'chevron_departments', 'chevron_designations',
        'chevron_employees', 'chevron_expense_categories', 'chevron_expense_heads', 'chevron_items', 'chevron_job_types',
        'chevron_ports', 'chevron_services',
        'nas_freights_banks', 'nas_freights_bill_item_descriptions', 'nas_freights_branches', 'nas_freights_container_types',
        'nas_freights_customers', 'nas_freights_departments', 'nas_freights_designations', 'nas_freights_employees',
        'nas_freights_expense_categories', 'nas_freights_expense_heads', 'nas_freights_overseas_agents',
        'nas_freights_package_types', 'nas_freights_shipping_carriers', 'nas_freights_suppliers', 'nas_freights_vehicles',
        'nas_trading_banks', 'nas_trading_branches', 'nas_trading_cnf_agents', 'nas_trading_customers',
        'nas_trading_departments', 'nas_trading_designations', 'nas_trading_employees', 'nas_trading_expense_heads',
        'nas_trading_importers', 'nas_trading_items', 'nas_trading_ports', 'nas_trading_psi_companies',
        'nas_trading_suppliers', 'nas_trading_transport_companies',
        // Shared
        'users', 'roles', 'companies', 'designations', 'employees',
    ];

    /** These had created_by before this migration, so down() keeps it. */
    private const HAD_CREATED_BY = [
        'acc_accounts', 'acc_party_control_heads', 'acc_transaction_mappings', 'acc_vouchers',
        'nas_trading_customer_bills', 'nas_trading_lc_bill_statements', 'nas_trading_lcs', 'nas_trading_money_receipts',
        'nas_trading_shipments',
    ];

    /** Existing keys that set the name to NULL when a user is deleted. */
    private const SET_NULL_KEYS = [
        ['acc_accounts', 'created_by'],
        ['acc_party_control_heads', 'created_by'],
        ['acc_transaction_mappings', 'created_by'],
        ['acc_vouchers', 'created_by'],
        ['acc_vouchers', 'cancelled_by'],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $missing = array_values(array_filter(['created_by', 'updated_by'], fn (string $column) => ! Schema::hasColumn($table, $column)));

            if ($missing !== []) {
                Schema::table($table, function (Blueprint $blueprint) use ($missing) {
                    foreach ($missing as $column) {
                        $blueprint->unsignedBigInteger($column)->nullable();
                    }
                });
            }

            foreach (['created_by', 'updated_by'] as $column) {
                $this->addKey($table, $column);
            }
        }

        foreach (self::SET_NULL_KEYS as [$table, $column]) {
            $this->replaceKey($table, $column, 'restrict');
        }
    }

    public function down(): void
    {
        foreach (self::SET_NULL_KEYS as [$table, $column]) {
            $this->replaceKey($table, $column, 'set null');
        }

        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $hadCreatedBy = in_array($table, self::HAD_CREATED_BY, true);

            // The older acc_* tables keep the key they already had on created_by.
            if (! ($hadCreatedBy && str_starts_with($table, 'acc_'))) {
                $this->dropKey($table, 'created_by');
            }
            $this->dropKey($table, 'updated_by');

            $columns = array_values(array_filter(
                $hadCreatedBy ? ['updated_by'] : ['created_by', 'updated_by'],
                fn (string $column) => Schema::hasColumn($table, $column),
            ));

            if ($columns !== []) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($columns));
            }
        }
    }

    /**
     * A user who has records cannot be deleted, so the name survives. On users itself the key clears the
     * value instead, because a user who changed their own password refers to themselves.
     * A column that already holds an unknown user id gets no key: no value is thrown away.
     */
    private function addKey(string $table, string $column): void
    {
        if (! $this->usesForeignKeys() || $this->key($table, $column) !== null) {
            return;
        }

        $hasUnknownUser = DB::table("{$table} as records")
            ->whereNotNull("records.{$column}")
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('users')->whereColumn('users.id', "records.{$column}"))
            ->exists();

        if ($hasUnknownUser) {
            return;
        }

        $this->createKey($table, $column, $table === 'users' ? 'set null' : 'restrict');
    }

    private function replaceKey(string $table, string $column, string $onDelete): void
    {
        if (! $this->usesForeignKeys() || ! Schema::hasTable($table)) {
            return;
        }

        $key = $this->key($table, $column);

        if ($key === null || strtolower($key['on_delete']) === $onDelete) {
            return;
        }

        Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropForeign($key['name']));
        $this->createKey($table, $column, $onDelete);
    }

    private function createKey(string $table, string $column, string $onDelete): void
    {
        Schema::table($table, function (Blueprint $blueprint) use ($column, $onDelete) {
            $blueprint->foreign($column)->references('id')->on('users')->onDelete($onDelete);
        });
    }

    private function dropKey(string $table, string $column): void
    {
        if (! $this->usesForeignKeys()) {
            return;
        }

        if ($key = $this->key($table, $column)) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropForeign($key['name']));
        }
    }

    /**
     * @return array{name: string, on_delete: string}|null
     */
    private function key(string $table, string $column): ?array
    {
        return collect(Schema::getForeignKeys($table))->first(fn (array $key) => $key['columns'] === [$column]);
    }

    /** SQLite (tests) cannot add a key to an existing table without rebuilding it. */
    private function usesForeignKeys(): bool
    {
        return in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);
    }
};
