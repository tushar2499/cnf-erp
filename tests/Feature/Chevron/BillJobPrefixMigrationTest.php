<?php

namespace Tests\Feature\Chevron;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BillJobPrefixMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('chevron_job_types', function (Blueprint $table) {
            $table->id();
            $table->string('code');
        });
        Schema::create('chevron_job_type_series', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('job_type_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('bill_prefix', 2);
        });
        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no');
            $table->string('job_category')->nullable();
            $table->unsignedBigInteger('job_type_id')->nullable();
            $table->unsignedBigInteger('branch_id');
        });
        Schema::create('chevron_bills', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('job_id')->nullable();
            $table->string('bill_no')->unique();
            $table->unsignedInteger('bill_serial')->nullable();
            $table->string('bill_suffix', 20)->nullable();
        });
        Schema::create('acc_vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('source_type')->nullable();
            $table->string('source_doc_no')->nullable();
            $table->string('narration')->nullable();
        });
        Schema::create('acc_voucher_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('voucher_id');
            $table->string('narration')->nullable();
        });

        DB::table('chevron_job_types')->insert([['id' => 1, 'code' => 'IM']]);
        // Dhaka (5) starts with 10. Chittagong (6) has no rule.
        DB::table('chevron_job_type_series')->insert(['job_type_id' => 1, 'branch_id' => 5, 'bill_prefix' => '10']);
        DB::table('chevron_jobs')->insert([
            ['id' => 1, 'job_no' => 'CF_IMDHK-2026-100001', 'job_category' => 'regular', 'job_type_id' => null, 'branch_id' => 5],
            ['id' => 2, 'job_no' => 'CF_IMCTG-2026-000001', 'job_category' => 'regular', 'job_type_id' => 1, 'branch_id' => 6],
            ['id' => 3, 'job_no' => 'TR_IMCTG-2026-200001', 'job_category' => 'transport', 'job_type_id' => 1, 'branch_id' => 6],
        ]);
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'job_id' => 1, 'bill_no' => '0235_PB/EPL/DK/2026', 'bill_serial' => 235, 'bill_suffix' => 'PB'],
            ['id' => 2, 'job_id' => 2, 'bill_no' => '2405/BPL/CTG/2026', 'bill_serial' => 2405, 'bill_suffix' => ''],
            ['id' => 3, 'job_id' => 3, 'bill_no' => '0031_T/SMCE/CTG/2026', 'bill_serial' => 31, 'bill_suffix' => 'T'],
            ['id' => 4, 'job_id' => 2, 'bill_no' => '003127/BPL/CTG/2026', 'bill_serial' => 3127, 'bill_suffix' => ''],
            ['id' => 5, 'job_id' => null, 'bill_no' => '2026/000009', 'bill_serial' => null, 'bill_suffix' => null],
        ]);
        DB::table('acc_vouchers')->insert(['id' => 1, 'source_type' => 'chevron.bill', 'source_doc_no' => '2405/BPL/CTG/2026', 'narration' => 'Bill 2405/BPL/CTG/2026']);
        DB::table('acc_voucher_lines')->insert(['id' => 1, 'voucher_id' => 1, 'narration' => '0235_PB/EPL/DK/2026']);
    }

    public function test_the_second_run_renames_what_the_first_one_left(): void
    {
        $before = $this->numbers();
        [$save] = $this->migrations();
        $again = require database_path('migrations/2026_12_27_135729_renumber_chevron_bills_with_job_type_prefix_again.php');

        $save->up();
        $again->up();
        $this->assertSame('100235_PB/EPL/DK/2026', DB::table('chevron_bills')->where('id', 1)->value('bill_no'));

        $again->down();
        $this->assertSame($before, $this->numbers());
    }

    public function test_each_bill_takes_the_prefix_of_its_job_type_and_comes_back(): void
    {
        $before = $this->numbers();
        [$save, $renumber] = $this->migrations();

        $save->up();
        $renumber->up();

        $this->assertSame([
            ['100235_PB/EPL/DK/2026', 100235, 'PB'],
            ['002405/BPL/CTG/2026', 2405, ''],
            ['200031/SMCE/CTG/2026', 200031, ''],
            ['003127/BPL/CTG/2026', 3127, ''],
            ['2026/000009', null, null],
        ], $this->numbers());
        $this->assertSame('002405/BPL/CTG/2026', DB::table('acc_vouchers')->value('source_doc_no'));
        $this->assertSame('Bill 002405/BPL/CTG/2026', DB::table('acc_vouchers')->value('narration'));
        $this->assertSame('100235_PB/EPL/DK/2026', DB::table('acc_voucher_lines')->value('narration'));

        $renumber->down();
        $save->down();

        $this->assertSame($before, $this->numbers());
        $this->assertSame('2405/BPL/CTG/2026', DB::table('acc_vouchers')->value('source_doc_no'));
        $this->assertFalse(Schema::hasTable('chevron_fix_078_serials'));
    }

    /**
     * @return list<array{0: string, 1: ?int, 2: ?string}>
     */
    private function numbers(): array
    {
        return DB::table('chevron_bills')->orderBy('id')->get()
            ->map(fn (object $bill) => [$bill->bill_no, $bill->bill_serial === null ? null : (int) $bill->bill_serial, $bill->bill_suffix])
            ->all();
    }

    /**
     * @return array{0: Migration, 1: Migration}
     */
    private function migrations(): array
    {
        return [
            require database_path('migrations/2026_12_26_230702_save_chevron_bill_serials_before_job_prefix.php'),
            require database_path('migrations/2026_12_26_230704_renumber_chevron_bills_with_job_type_prefix.php'),
        ];
    }
}
