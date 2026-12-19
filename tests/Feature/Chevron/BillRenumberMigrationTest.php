<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronBill;
use App\Services\Chevron\BillNumber;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Feature\Audit\AuditTestCase;

/**
 * The migrations that give every customer a prefix and every bill its ERP number (context/plans/048).
 */
class BillRenumberMigrationTest extends AuditTestCase
{
    private const CHITTAGONG = 6;

    private const DHAKA = 5;

    private const MIGRATIONS = [
        '2026_12_19_155727_save_chevron_values_before_bill_number_fix',
        '2026_12_19_155728_set_chevron_customer_prefixes',
        '2026_12_19_155729_make_chevron_customer_prefix_unique',
        '2026_12_19_155730_add_series_columns_to_chevron_bills_table',
        '2026_12_19_155731_renumber_chevron_bills_by_prefix_and_job_branch',
        '2026_12_19_155732_add_series_unique_key_to_chevron_bills_table',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'Accounting', 'Chevron');

        // The bill table as it is before these migrations: a unique serial and no series.
        Schema::table('chevron_bills', fn (Blueprint $table) => $table->dropColumn(['bill_serial', 'serial_branch_id', 'bill_year', 'bill_suffix', 'statement_bill_no']));
        (require database_path('migrations/2026_12_08_181021_add_bill_serial_to_chevron_bills_table.php'))->up();

        DB::table('chevron_branches')->insert([
            ['id' => self::CHITTAGONG, 'name' => 'Chittagong', 'code' => 'CTG'],
            ['id' => self::DHAKA, 'name' => 'Head Office', 'code' => 'DK'],
        ]);
    }

    public function test_every_customer_gets_a_prefix_of_its_own(): void
    {
        foreach ([
            ['CUS-000021', 'EVEREST PHARMACEUTICALS LTD.', 'evpl'],
            ['CUS-000297', 'EON PHARMACEUTICAL LTD.', 'EPL '],
            ['CUS-000387', 'NAS Freights & Logistics Ltd.', null],
            ['CUS-000900', 'Zed Traders', ''],
            ['CUS-000901', 'Repeat One', 'RP'],
            ['CUS-000902', 'Repeat Two', 'rp '],
        ] as [$customerId, $name, $prefix]) {
            $this->customer($customerId, $name, $prefix);
        }
        $before = $this->prefixes();

        $this->migrate();

        $this->assertSame(['EPL', 'EONPL', 'NFL', 'ZT', 'RP', 'RP2'], $this->prefixes());

        $this->rollBack();

        $this->assertSame($before, $this->prefixes());
    }

    public function test_every_bill_gets_its_number_serial_and_series_and_can_be_put_back(): void
    {
        $everest = $this->customer('CUS-000021', 'EVEREST PHARMACEUTICALS LTD.', 'EVPL');
        $barind = $this->customer('CUS-000408', 'BARIND MEDICAL COLLEGE & HOSPITAL LTD', null);
        $unnamed = $this->customer('CUS-000403', '845', null);
        $chittagongJob = $this->job(self::CHITTAGONG, $everest);
        $dhakaJob = $this->job(self::DHAKA, $everest);

        $this->bill('2026/000501_PB', $chittagongJob, $everest);
        $this->bill('2026/000501-PB1', $chittagongJob, $everest);
        $this->bill('2025/000501', $chittagongJob, $everest);
        $this->bill('2026/100235', $dhakaJob, $everest);
        $this->bill('2026/200044', $chittagongJob, $everest);
        // Its new number is the number an ERP bill has now.
        $dhakaTwo = $this->bill('2026/100002', $dhakaJob, $everest);
        $typedHigh = $this->bill('3120/EPL/DK/2026', $chittagongJob, $everest, serial: 1);
        $typedLow = $this->bill('0002/EPL/DK/2026', $chittagongJob, $everest, serial: 2);
        $this->bill('2026/002678', $this->job(self::CHITTAGONG, $barind), $unnamed);
        $this->bill('BIL000001', $chittagongJob, $everest);

        $voucher = fn (int $billId, string $number) => DB::table('acc_vouchers')->insertGetId([
            'source_type' => ChevronBill::ACCOUNTING_SOURCE, 'source_id' => $billId, 'source_doc_no' => $number, 'narration' => "C&F bill {$number} — job J",
        ]);
        $uploadedVoucher = $voucher($dhakaTwo, '2026/100002');
        $madeVoucher = $voucher($typedLow, '0002/EPL/DK/2026');
        DB::table('acc_voucher_lines')->insert(['voucher_id' => $madeVoucher, 'narration' => 'Sales of 0002/EPL/DK/2026']);
        $before = $this->bills();

        $this->migrate();

        $this->assertSame([
            '0501_PB/EPL/CTG/2026',
            '0501_PB1/EPL/CTG/2026',
            '0501/EPL/CTG/2025',
            '0235/EPL/DK/2026',
            '0044_T/EPL/CTG/2026',
            '0002/EPL/DK/2026',
            '3120/EPL/CTG/2026',
            '3121/EPL/CTG/2026',
            '2678/BMCH/CTG/2026',
            'BIL000001',
        ], array_column($this->bills(), 'bill_no'));
        $this->assertSame([501, 501, 501, 235, 44, 2, 3120, 3121, 2678, null], array_map(
            fn (?string $serial) => $serial === null ? null : (int) $serial, array_column($this->bills(), 'bill_serial'),
        ));
        $this->assertSame($barind, (int) DB::table('chevron_bills')->where('bill_no', '2678/BMCH/CTG/2026')->value('customer_id'));
        $this->assertSame('2026/000501_PB', DB::table('chevron_bills')->where('bill_no', '0501_PB/EPL/CTG/2026')->value('statement_bill_no'));
        $this->assertNull(DB::table('chevron_bills')->where('id', $typedHigh)->value('statement_bill_no'));
        $this->assertSame('3120/EPL/DK/2026', DB::table('chevron_bills')->where('id', $typedHigh)->value('old_bill_no'));
        $this->assertSame(['2026-01-01 00:00:00'], DB::table('chevron_bills')->distinct()->pluck('updated_at')->all());

        $this->assertSame('0002/EPL/DK/2026', DB::table('acc_vouchers')->where('id', $uploadedVoucher)->value('source_doc_no'));
        $this->assertSame('3121/EPL/CTG/2026', DB::table('acc_vouchers')->where('id', $madeVoucher)->value('source_doc_no'));
        $this->assertSame('C&F bill 3121/EPL/CTG/2026 — job J', DB::table('acc_vouchers')->where('id', $madeVoucher)->value('narration'));
        $this->assertSame('Sales of 3121/EPL/CTG/2026', DB::table('acc_voucher_lines')->value('narration'));

        // The next bills made in the ERP carry on from here.
        $this->assertSame(3122, ChevronBill::nextBillSerial(self::CHITTAGONG, 2026));
        $this->assertSame(236, ChevronBill::nextBillSerial(self::DHAKA, 2026));

        // The importers number a statement bill by the same rule as the migration.
        foreach (DB::table('chevron_bills')->whereNotNull('statement_bill_no')->get() as $bill) {
            $number = BillNumber::parseStatement($bill->statement_bill_no);
            $code = DB::table('chevron_branches')->where('id', $bill->serial_branch_id)->value('code');
            $prefix = DB::table('chevron_customers')->where('id', $bill->customer_id)->value('prefix');

            $this->assertSame($bill->bill_no, BillNumber::format($number['serial'], $prefix, $code, $number['year'], $number['suffix']));
        }

        $this->rollBack();

        $this->assertSame($before, $this->bills());
        $this->assertSame('2026/100002', DB::table('acc_vouchers')->where('id', $uploadedVoucher)->value('source_doc_no'));
        $this->assertSame('0002/EPL/DK/2026', DB::table('acc_vouchers')->where('id', $madeVoucher)->value('source_doc_no'));
        $this->assertSame('Sales of 0002/EPL/DK/2026', DB::table('acc_voucher_lines')->value('narration'));
        $this->assertFalse(Schema::hasColumn('chevron_bills', 'statement_bill_no'));
        $this->assertFalse(Schema::hasTable('chevron_fix_048'));
    }

    public function test_nothing_is_renumbered_when_a_bill_cannot_be_numbered(): void
    {
        $customer = $this->customer('C1', 'Example Co. Ltd', 'ECL');
        $job = $this->job(self::CHITTAGONG, $customer);
        $this->bill('2026/000001', $job, $customer);
        $this->bill('2026/000002', null, $customer);

        $this->assertStopsWith('2026/000002');

        // Two bills with one serial in one series.
        DB::table('chevron_bills')->where('bill_no', '2026/000002')->update(['job_id' => $job, 'bill_no' => '2026/100001']);

        $this->assertStopsWith('2026/100001');
    }

    private function assertStopsWith(string $billNo): void
    {
        $migrations = array_map(fn (string $name) => require database_path("migrations/{$name}.php"), self::MIGRATIONS);
        foreach (array_slice($migrations, 0, 4) as $migration) {
            $migration->up();
        }
        $before = $this->bills();

        try {
            $migrations[4]->up();
            $this->fail('A bill that cannot be numbered must stop the migration.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString($billNo, $exception->getMessage());
        }

        $this->assertSame($before, $this->bills());

        foreach (array_reverse(array_slice($migrations, 0, 4)) as $migration) {
            $migration->down();
        }
    }

    private function migrate(): void
    {
        foreach (self::MIGRATIONS as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
    }

    private function rollBack(): void
    {
        foreach (array_reverse(self::MIGRATIONS) as $migration) {
            (require database_path("migrations/{$migration}.php"))->down();
        }
    }

    private function customer(string $customerId, string $name, ?string $prefix): int
    {
        return DB::table('chevron_customers')->insertGetId(['customer_id' => $customerId, 'name' => $name, 'prefix' => $prefix]);
    }

    private function job(int $branchId, int $customerId): int
    {
        return DB::table('chevron_jobs')->insertGetId(['job_no' => 'JOB-'.(DB::table('chevron_jobs')->count() + 1), 'branch_id' => $branchId, 'customer_id' => $customerId]);
    }

    private function bill(string $billNo, ?int $jobId, int $customerId, ?int $serial = null): int
    {
        return DB::table('chevron_bills')->insertGetId([
            'bill_no' => $billNo, 'bill_serial' => $serial, 'job_id' => $jobId, 'customer_id' => $customerId, 'updated_at' => '2026-01-01 00:00:00',
        ]);
    }

    /**
     * @return list<?string>
     */
    private function prefixes(): array
    {
        return DB::table('chevron_customers')->orderBy('id')->pluck('prefix')->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function bills(): array
    {
        return DB::table('chevron_bills')->orderBy('id')->get(['bill_no', 'bill_serial', 'old_bill_no', 'customer_id'])
            ->map(fn (object $bill) => (array) $bill)->all();
    }
}
