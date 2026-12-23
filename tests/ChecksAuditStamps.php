<?php

namespace Tests;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Checks created_by and updated_by after every write request a test makes (context/plans/019):
 * a new row names the signed-in user in both, a changed row names the user in updated_by, and
 * created_by never changes. Test tables are built by hand, so the real audit migration adds the
 * columns to them before the first write request.
 */
trait ChecksAuditStamps
{
    /** The system works these out by itself, so a change to them is not an edit by a user. */
    private const SYSTEM_COLUMNS = ['updated_at', 'updated_by', 'remember_token', 'advance_balance', 'received_amount', 'received_ait', 'received_vat', 'settled_amount', 'excess_amount', 'next_serial'];

    protected bool $checksAuditStamps = true;

    /**
     * PHPUnit runs this after setUp and before the test, so tables built in setUp have the columns
     * even for tests that call a controller or a service without a request.
     */
    protected function assertPreConditions(): void
    {
        parent::assertPreConditions();

        $this->addAuditColumns();
    }

    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $send = fn () => parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);

        if (! $this->checksAuditStamps || in_array(strtoupper($method), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $send();
        }

        $this->addAuditColumns();

        $tables = $this->auditedTables();
        $before = $this->auditSnapshot($tables);

        // Cleared first, so a row last written by the same user cannot hide a missing stamp.
        foreach ($tables as $table) {
            DB::table($table)->update(['updated_by' => null]);
        }

        $response = $send();
        $after = $this->auditSnapshot($tables);
        $this->restoreUntouchedStamps($before, $after);

        if (($userId = auth()->id()) !== null) {
            $this->assertSame([], $this->auditProblems($before, $after, (int) $userId), 'Audit columns after '.strtoupper($method).' '.$uri);
        }

        return $response;
    }

    /**
     * Put back the updated_by of rows the request did not stamp, so the test sees them as the app left them.
     *
     * @param  array<string, array<int, array<string, mixed>>>  $before
     * @param  array<string, array<int, array<string, mixed>>>  $after
     */
    private function restoreUntouchedStamps(array $before, array $after): void
    {
        foreach ($before as $table => $rows) {
            foreach ($rows as $id => $row) {
                if ($row['updated_by'] !== null && array_key_exists($id, $after[$table] ?? []) && $after[$table][$id]['updated_by'] === null) {
                    DB::table($table)->where('id', $id)->update(['updated_by' => $row['updated_by']]);
                }
            }
        }
    }

    /**
     * Tests build their tables by hand. This runs the real audit migration, which adds created_by
     * and updated_by to the ones that need them. Call it after building tables that a test writes to
     * without a request.
     */
    protected function addAuditColumns(): void
    {
        (require $this->auditMigrationPath())->up();
    }

    private function auditMigrationPath(): string
    {
        return glob(database_path('migrations/*_add_audit_user_columns.php'))[0];
    }

    /**
     * @return list<string>
     */
    private function auditedTables(): array
    {
        $tables = (require $this->auditMigrationPath())::TABLES;

        return array_values(array_filter($tables, fn (string $table) => Schema::hasTable($table) && Schema::hasColumn($table, 'updated_by')));
    }

    /**
     * @param  list<string>  $tables
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function auditSnapshot(array $tables): array
    {
        $snapshot = [];

        foreach ($tables as $table) {
            if (Schema::hasTable($table)) {
                $snapshot[$table] = DB::table($table)->get()->mapWithKeys(fn (object $row) => [$row->id => (array) $row])->all();
            }
        }

        return $snapshot;
    }

    /**
     * @param  array<string, array<int, array<string, mixed>>>  $before
     * @param  array<string, array<int, array<string, mixed>>>  $after
     * @return list<string>
     */
    private function auditProblems(array $before, array $after, int $userId): array
    {
        $problems = [];
        $show = fn (mixed $value): string => $value === null ? 'NULL' : (string) $value;

        foreach ($after as $table => $rows) {
            foreach ($rows as $id => $row) {
                $old = $before[$table][$id] ?? null;

                // An import that empties a table first gives its new rows the old ids.
                if ($old === null || (string) ($old['created_at'] ?? '') !== (string) ($row['created_at'] ?? '')) {
                    if ((int) $row['created_by'] !== $userId || (int) $row['updated_by'] !== $userId) {
                        $problems[] = "new {$table} #{$id}: created_by {$show($row['created_by'])}, updated_by {$show($row['updated_by'])}, user {$userId}";
                    }

                    continue;
                }

                if ((string) $old['created_by'] !== (string) $row['created_by']) {
                    $problems[] = "{$table} #{$id}: created_by changed from {$show($old['created_by'])} to {$show($row['created_by'])}";
                }

                $changed = array_keys(array_filter(
                    array_diff_key($row, array_flip([...self::SYSTEM_COLUMNS, 'created_by'])),
                    fn (mixed $value, string $column) => $show($value) !== $show($old[$column] ?? null),
                    ARRAY_FILTER_USE_BOTH,
                ));

                if ($changed !== [] && (int) $row['updated_by'] !== $userId) {
                    $problems[] = "{$table} #{$id}: changed ".implode(', ', $changed).' without updated_by';
                }
            }
        }

        return $problems;
    }
}
