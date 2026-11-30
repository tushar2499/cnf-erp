<?php

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fills created_by and updated_by on older records from what is already known (context/plans/019).
 *
 * Only empty columns are filled, with the query builder so updated_at does not move. What no source
 * knows stays NULL. There is no down(): the filled values cannot be told apart from later ones.
 */
return new class extends Migration
{
    /** Tables whose entry_by holds a user id, written when the record was created. */
    private const ENTRY_BY_ID = ['nas_trading_lc_expenses', 'nas_trading_deliveries'];

    /** Tables whose entry_by holds the user's name. */
    private const ENTRY_BY_NAME = [
        'nas_freights_bookings', 'nas_freights_customer_bills', 'nas_freights_supplier_bills',
        'nas_freights_money_receipts', 'nas_freights_supplier_payments',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        $users = DB::table('users')->get(['id', 'name']);

        // Most reliable first: each step fills only what is still empty.
        $this->fromActivityLog($users->pluck('id'));
        $this->fromCancelledVouchers();
        $this->fromEntryById($users->pluck('id'));
        $this->fromEntryByName($users);
    }

    /**
     * @param  Collection<int, int>  $userIds
     */
    private function fromActivityLog(Collection $userIds): void
    {
        if (! Schema::hasTable('activity_log')) {
            return;
        }

        $creators = [];
        $updaters = [];
        $entries = DB::table('activity_log')
            ->whereNotNull('subject_id')
            ->whereIn('causer_id', $userIds)
            ->where('causer_type', (new User)->getMorphClass())
            // Signing in is not a change to the user, and a deleted record has nothing to fill.
            ->where('log_name', '!=', 'auth')
            ->where('event', '!=', 'DELETE')
            ->orderBy('id')
            ->select(['subject_type', 'subject_id', 'causer_id', 'event']);

        foreach ($entries->cursor() as $entry) {
            if ($entry->event === 'CREATE') {
                $creators[$entry->subject_type][$entry->subject_id] = $entry->causer_id;
            }
            $updaters[$entry->subject_type][$entry->subject_id] = $entry->causer_id;
        }

        $this->fillFromLog('created_by', $creators);
        $this->fillFromLog('updated_by', $updaters);
    }

    /**
     * @param  array<string, array<int, int>>  $bySubject  subject type => record id => user id
     */
    private function fillFromLog(string $column, array $bySubject): void
    {
        foreach ($bySubject as $type => $records) {
            if (! class_exists($type) || ! is_subclass_of($type, Model::class)) {
                continue;
            }

            $table = (new $type)->getTable();

            if (! Schema::hasColumn($table, $column)) {
                continue;
            }

            foreach ($records as $id => $userId) {
                DB::table($table)->where('id', $id)->whereNull($column)->update([$column => $userId]);
            }
        }
    }

    private function fromCancelledVouchers(): void
    {
        if (Schema::hasColumn('acc_vouchers', 'updated_by')) {
            DB::table('acc_vouchers')->whereNull('updated_by')->whereNotNull('cancelled_by')
                ->update(['updated_by' => DB::raw('cancelled_by')]);
        }
    }

    /**
     * @param  Collection<int, int>  $userIds
     */
    private function fromEntryById(Collection $userIds): void
    {
        foreach (self::ENTRY_BY_ID as $table) {
            if (Schema::hasColumn($table, 'entry_by') && Schema::hasColumn($table, 'created_by')) {
                DB::table($table)->whereNull('created_by')->whereIn('entry_by', $userIds)
                    ->update(['created_by' => DB::raw('entry_by')]);
            }
        }

        $this->fromBookingExpenses($userIds);
    }

    /**
     * Import expenses keep the creator in entry_by. Export expenses write it again on every save, so it
     * is the last updater, and also the creator only when the expense was never saved a second time.
     *
     * @param  Collection<int, int>  $userIds
     */
    private function fromBookingExpenses(Collection $userIds): void
    {
        $table = 'nas_freights_freight_booking_expenses';

        if (! Schema::hasColumn($table, 'entry_by') || ! Schema::hasColumn($table, 'created_by')) {
            return;
        }

        $known = fn () => DB::table($table)->whereIn('entry_by', $userIds);

        $known()->whereNull('created_by')
            ->where(fn ($query) => $query->where('booking_type', '!=', 'export')->orWhereColumn('updated_at', 'created_at'))
            ->update(['created_by' => DB::raw('entry_by')]);

        $known()->whereNull('updated_by')->where('booking_type', 'export')->update(['updated_by' => DB::raw('entry_by')]);
    }

    /**
     * A name counts only when exactly one user has it.
     *
     * @param  Collection<int, object{id: int, name: string}>  $users
     */
    private function fromEntryByName(Collection $users): void
    {
        $unique = $users
            ->groupBy(fn (object $user) => mb_strtolower(trim($user->name)))
            // "System" is what a record got when nobody was signed in.
            ->filter(fn (Collection $same, string $name) => $same->count() === 1 && $name !== '' && $name !== 'system');

        foreach (self::ENTRY_BY_NAME as $table) {
            if (! Schema::hasColumn($table, 'entry_by') || ! Schema::hasColumn($table, 'created_by')) {
                continue;
            }

            foreach ($unique as $same) {
                $user = $same->first();
                DB::table($table)->whereNull('created_by')->where('entry_by', $user->name)->update(['created_by' => $user->id]);
            }
        }
    }
};
