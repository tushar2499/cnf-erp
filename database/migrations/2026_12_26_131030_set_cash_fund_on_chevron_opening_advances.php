<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Opening advances came from the old bill files without a receiving account, so they could not be posted.
     * Until they are reconciled, each is held against "Cash In Hand" of its branch (account CASH-<branch code>).
     * A row that already has an account is not changed. Safe to run again.
     */
    public function up(): void
    {
        if (! $this->ready()) {
            return;
        }

        DB::transaction(function () {
            foreach ($this->cashFunds() as $branchId => $fundId) {
                $this->openingRows($branchId)->whereNull('fund_id')->update(['fund_id' => $fundId]);
            }
        });

        $left = $this->openingRows()->whereNull('fund_id')->count();
        if ($left > 0) {
            $message = "{$left} opening advances stay without an account: their branch has no active Cash account named CASH-<branch code>.";
            Log::warning($message);
            if (! app()->runningUnitTests()) {
                echo PHP_EOL.'  '.$message.PHP_EOL;
            }
        }
    }

    /**
     * Empties the account again on receipts that are not posted.
     */
    public function down(): void
    {
        if (! $this->ready()) {
            return;
        }

        foreach ($this->cashFunds() as $branchId => $fundId) {
            $this->openingRows($branchId)
                ->where('fund_id', $fundId)
                ->whereNotIn('receipt_id', DB::table('acc_vouchers')->select('source_id')->where('source_type', 'chevron.money_receipt')->where('status', 'posted'))
                ->update(['fund_id' => null]);
        }
    }

    private function ready(): bool
    {
        return Schema::hasTable('acc_funds')
            && Schema::hasTable('chevron_branches')
            && Schema::hasTable('chevron_money_receipts')
            && Schema::hasTable('chevron_money_receipt_items')
            && Schema::hasColumn('chevron_money_receipt_items', 'fund_id');
    }

    /**
     * @return array<int, int> branch id => its cash fund id
     */
    private function cashFunds(): array
    {
        $funds = DB::table('acc_funds')
            ->where('company_id', DB::table('companies')->where('slug', 'chevron-lines')->value('id'))
            ->where('fund_type', 'Cash')
            ->where('is_active', true)
            ->pluck('id', 'account_no');

        return DB::table('chevron_branches')->pluck('code', 'id')
            ->map(fn (?string $code) => $funds->get('CASH-'.$code))
            ->filter()
            ->all();
    }

    private function openingRows(?int $branchId = null): Builder
    {
        return DB::table('chevron_money_receipt_items')
            ->where('payment_type', 'Opening Advance')
            ->whereIn('receipt_id', DB::table('chevron_money_receipts')->select('id')->when($branchId, fn (Builder $query) => $query->where('branch_id', $branchId)));
    }
};
