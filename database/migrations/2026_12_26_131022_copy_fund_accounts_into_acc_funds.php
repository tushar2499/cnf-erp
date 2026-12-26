<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Old table => its company, and acc_funds column => old column. Chevron is first and keeps its ids, so the
     * ledger links and posting rules that hold a fund id stay correct.
     */
    private const SOURCES = [
        'chevron_accounts' => ['company' => 'chevron-lines', 'keep_id' => true, 'columns' => [
            'fund_type'   => 'account_type', 'account_name' => 'account_name', 'account_no' => 'account_no', 'bank_name' => 'bank_name',
            'branch_name' => 'branch_name',
        ]],
        'nas_freights_banks' => ['company' => 'nas-freights', 'keep_id' => false, 'columns' => [
            'account_name' => 'account_name', 'account_no' => 'account_number', 'account_category' => 'account_type',
            'bank_name'    => 'bank_name', 'branch_name' => 'bank_branch', 'routing_number' => 'routing_number',
        ]],
        'nas_trading_banks' => ['company' => 'nas-trading', 'keep_id' => false, 'columns' => [
            'account_name' => 'name', 'account_no' => 'account_no', 'bank_name' => 'name', 'branch_name' => 'branch', 'swift_code' => 'swift_code',
        ]],
    ];

    /**
     * Copies every old account once, in one transaction, and checks the result. Written with the query builder,
     * so no observer runs and no ledger is made. Safe to run again.
     */
    public function up(): void
    {
        DB::transaction(function () {
            foreach (self::SOURCES as $source => $rule) {
                $this->copy($source, $rule);
            }
        });
    }

    public function down(): void
    {
        DB::table('acc_funds')->whereIn('legacy_source', array_keys(self::SOURCES))->delete();
    }

    /**
     * @param  array{company: string, keep_id: bool, columns: array<string, string>}  $rule
     */
    private function copy(string $source, array $rule): void
    {
        $rows = Schema::hasTable($source) ? DB::table($source)->orderBy('id')->get() : collect();
        if ($rows->isEmpty()) {
            return;
        }

        $companyId = DB::table('companies')->where('slug', $rule['company'])->value('id')
            ?? throw new RuntimeException("Company {$rule['company']} is missing, so {$source} cannot be copied.");

        $numberColumn = $rule['columns']['account_no'];
        $repeated = $rows->filter(fn (object $row) => trim((string) $row->{$numberColumn}) !== '')
            ->groupBy(fn (object $row) => mb_strtolower(trim((string) $row->{$numberColumn})))
            ->filter(fn ($group) => $group->count() > 1);
        if ($repeated->isNotEmpty()) {
            $list = $repeated->map(fn ($group, $number) => "{$number} (ids {$group->pluck('id')->implode(', ')})")->implode('; ');

            throw new RuntimeException("{$source} has the same account number more than once: {$list}. Fix it, then run the migration again.");
        }

        $done = DB::table('acc_funds')->where('legacy_source', $source)->pluck('id', 'legacy_id');

        foreach ($rows as $row) {
            if ($done->has($row->id)) {
                continue;
            }

            $values = [];
            foreach ($rule['columns'] as $column => $old) {
                $value = $row->{$old} ?? null;
                $values[$column] = $value === '' ? null : $value;
            }

            DB::table('acc_funds')->insert(($rule['keep_id'] ? ['id' => $row->id] : []) + $values + [
                'company_id'    => $companyId,
                'fund_type'     => $values['fund_type'] ?? 'Bank',
                'is_active'     => property_exists($row, 'status') ? $row->status === 'Active' : (bool) $row->is_active,
                'legacy_source' => $source,
                'legacy_id'     => $row->id,
                'created_by'    => $row->created_by ?? null,
                'updated_by'    => $row->updated_by ?? null,
                'created_at'    => $row->created_at,
                'updated_at'    => $row->updated_at,
            ]);
        }

        $copied = DB::table('acc_funds')->where('legacy_source', $source)->where('company_id', $companyId)->whereIn('legacy_id', $rows->pluck('id'))->count();
        if ($copied !== $rows->count()) {
            throw new RuntimeException("Only {$copied} of {$rows->count()} rows of {$source} are in acc_funds. Nothing was kept.");
        }
    }
};
