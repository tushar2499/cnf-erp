<?php

namespace Tests\Feature\Audit;

use App\Models\Chevron\ChevronJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Older records are filled only from what is already known, without moving updated_at.
 */
class AuditBackfillTest extends AuditTestCase
{
    private const WHEN = '2026-01-01 00:00:00';

    private User $karim;

    private User $salam;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('Accounting', 'Chevron', 'NasFreights', 'NasTrading');
        $this->addAuditColumns();

        $this->karim = $this->user('karim');
        $this->salam = $this->user('salam');
    }

    private function backfill(): void
    {
        (require glob(database_path('migrations/*_backfill_audit_user_columns.php'))[0])->up();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function row(string $table, array $values = []): int
    {
        return DB::table($table)->insertGetId($values + ['created_at' => self::WHEN, 'updated_at' => self::WHEN]);
    }

    /**
     * @return array{?int, ?int}
     */
    private function stamps(string $table, int $id): array
    {
        $row = DB::table($table)->find($id);
        $this->assertSame(self::WHEN, $row->created_at);

        return [
            $row->created_by === null ? null : (int) $row->created_by,
            $row->updated_by === null ? null : (int) $row->updated_by,
        ];
    }

    public function test_a_name_counts_only_when_exactly_one_user_has_it(): void
    {
        User::create(['name' => 'Twin', 'username' => 'twin1', 'password' => 'secret-pass']);
        User::create(['name' => 'Twin', 'username' => 'twin2', 'password' => 'secret-pass']);
        $known = $this->row('nas_freights_bookings', ['entry_by' => 'Karim']);
        $twin = $this->row('nas_freights_bookings', ['entry_by' => 'Twin']);
        $unknown = $this->row('nas_freights_bookings', ['entry_by' => 'Someone Else']);
        $kept = $this->row('nas_freights_bookings', ['entry_by' => 'Karim', 'created_by' => $this->salam->id]);

        $this->backfill();

        $this->assertSame([$this->karim->id, null], $this->stamps('nas_freights_bookings', $known));
        $this->assertSame([null, null], $this->stamps('nas_freights_bookings', $twin));
        $this->assertSame([null, null], $this->stamps('nas_freights_bookings', $unknown));
        $this->assertSame([$this->salam->id, null], $this->stamps('nas_freights_bookings', $kept));
        $this->assertSame(self::WHEN, DB::table('nas_freights_bookings')->find($known)->updated_at);
    }

    public function test_entry_by_ids_and_export_expenses(): void
    {
        $lcExpense = $this->row('nas_trading_lc_expenses', ['entry_by' => $this->karim->id]);
        $gone = $this->row('nas_trading_lc_expenses', ['entry_by' => 999]);
        $import = $this->row('nas_freights_freight_booking_expenses', ['booking_type' => 'import', 'entry_by' => $this->karim->id]);
        $neverEdited = $this->row('nas_freights_freight_booking_expenses', ['booking_type' => 'export', 'entry_by' => $this->karim->id]);
        $edited = $this->row('nas_freights_freight_booking_expenses', ['booking_type' => 'export', 'entry_by' => $this->salam->id]);
        DB::table('nas_freights_freight_booking_expenses')->where('id', $edited)->update(['updated_at' => '2026-02-01 00:00:00']);

        $this->backfill();

        $this->assertSame([$this->karim->id, null], $this->stamps('nas_trading_lc_expenses', $lcExpense));
        $this->assertSame([null, null], $this->stamps('nas_trading_lc_expenses', $gone));
        $this->assertSame([$this->karim->id, null], $this->stamps('nas_freights_freight_booking_expenses', $import));
        $this->assertSame([$this->karim->id, $this->karim->id], $this->stamps('nas_freights_freight_booking_expenses', $neverEdited));
        // Saved again: entry_by is the last updater, and the creator is not known.
        $this->assertSame([null, $this->salam->id], $this->stamps('nas_freights_freight_booking_expenses', $edited));
    }

    public function test_the_activity_log_gives_creator_and_last_updater(): void
    {
        $job = $this->row('chevron_jobs');
        $signedIn = $this->karim->id;
        $log = fn (string $name, string $event, string $type, int $subject, int $causer) => DB::table('activity_log')->insert([
            'log_name'    => $name, 'description' => $event, 'event' => $event, 'subject_type' => $type, 'subject_id' => $subject,
            'causer_type' => User::class, 'causer_id' => $causer, 'created_at' => self::WHEN, 'updated_at' => self::WHEN,
        ]);
        $log('chevron_job', 'CREATE', ChevronJob::class, $job, $this->karim->id);
        $log('chevron_job', 'UPDATE', ChevronJob::class, $job, $this->salam->id);
        $log('auth', 'LOGIN', User::class, $signedIn, $signedIn);

        $this->backfill();

        $this->assertSame([$this->karim->id, $this->salam->id], $this->stamps('chevron_jobs', $job));
        $this->assertNull(DB::table('users')->find($signedIn)->updated_by, 'Signing in is not an update.');
    }

    public function test_a_cancelled_voucher_was_last_updated_by_who_cancelled_it(): void
    {
        $voucher = $this->row('acc_vouchers', ['created_by' => $this->karim->id, 'cancelled_by' => $this->salam->id]);

        $this->backfill();

        $this->assertSame([$this->karim->id, $this->salam->id], $this->stamps('acc_vouchers', $voucher));
    }
}
