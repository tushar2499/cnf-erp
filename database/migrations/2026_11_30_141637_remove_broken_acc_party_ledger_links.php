<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * A party ledger link whose account no longer exists breaks the ledger head cards and stops the party getting a
     * new ledger. Such links are removed and written to the log. A link is kept when voucher entries still name the
     * account, because that account has to be restored.
     */
    public function up(): void
    {
        $broken = DB::table('acc_party_ledgers as l')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('acc_accounts as a')->whereColumn('a.id', 'l.account_id'))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('acc_voucher_lines as v')->whereColumn('v.account_id', 'l.account_id'))
            ->get(['l.*']);

        if ($broken->isEmpty()) {
            return;
        }

        Log::warning('Removing party ledger links to accounts that no longer exist.', [
            'links' => $broken->map(fn (object $link) => (array) $link)->all(),
        ]);

        DB::table('acc_party_ledgers')->whereIn('id', $broken->pluck('id'))->delete();
    }

    /**
     * The removed links pointed at nothing, so there is nothing to restore.
     */
    public function down(): void {}
};
