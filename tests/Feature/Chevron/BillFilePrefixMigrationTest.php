<?php

namespace Tests\Feature\Chevron;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BillFilePrefixMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('chevron_customers', function (Blueprint $table) {
            $table->id();
            $table->string('customer_id');
            $table->string('prefix', 20)->unique();
        });
        Schema::create('chevron_bills', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->string('bill_no')->unique();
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

        DB::table('chevron_customers')->insert([
            ['id' => 1, 'customer_id' => 'CUS-000345', 'prefix' => 'RPLC'],
            ['id' => 2, 'customer_id' => 'CUS-000369', 'prefix' => 'DAIKI'],
            ['id' => 3, 'customer_id' => 'CUS-000414', 'prefix' => 'DABL'],
            ['id' => 4, 'customer_id' => 'CUS-000001', 'prefix' => 'BAT'],
        ]);
        DB::table('chevron_bills')->insert([
            ['id' => 1, 'customer_id' => 1, 'bill_no' => '0073_PB/RPLC/DK/2026'],
            ['id' => 2, 'customer_id' => 2, 'bill_no' => '0005/DAIKI/CTG/2026'],
            ['id' => 3, 'customer_id' => 4, 'bill_no' => '0001/BAT/DK/2026'],
        ]);
        DB::table('acc_vouchers')->insert([
            ['id' => 1, 'source_type' => 'chevron.bill', 'source_doc_no' => '0073_PB/RPLC/DK/2026', 'narration' => 'Bill 0073_PB/RPLC/DK/2026'],
            ['id' => 2, 'source_type' => 'chevron.receipt', 'source_doc_no' => 'MR-1', 'narration' => 'Against 0005/DAIKI/CTG/2026, 0001/BAT/DK/2026'],
        ]);
        DB::table('acc_voucher_lines')->insert(['id' => 1, 'voucher_id' => 2, 'narration' => '0005/DAIKI/CTG/2026']);
    }

    public function test_prefixes_and_bill_numbers_follow_the_files_and_come_back(): void
    {
        $migrations = $this->migrations();

        foreach ($migrations as $migration) {
            $migration->up();
        }
        // A second run changes nothing.
        $migrations[1]->up();
        $migrations[2]->up();

        $this->assertSame(['RP', 'DABL', 'DABL2', 'BAT'], DB::table('chevron_customers')->orderBy('id')->pluck('prefix')->all());
        $this->assertSame(['0073_PB/RP/DK/2026', '0005/DABL/CTG/2026', '0001/BAT/DK/2026'], DB::table('chevron_bills')->orderBy('id')->pluck('bill_no')->all());
        $this->assertSame('0073_PB/RP/DK/2026', DB::table('acc_vouchers')->where('id', 1)->value('source_doc_no'));
        $this->assertSame('Bill 0073_PB/RP/DK/2026', DB::table('acc_vouchers')->where('id', 1)->value('narration'));
        $this->assertSame('Against 0005/DABL/CTG/2026, 0001/BAT/DK/2026', DB::table('acc_vouchers')->where('id', 2)->value('narration'));
        $this->assertSame('0005/DABL/CTG/2026', DB::table('acc_voucher_lines')->value('narration'));

        $migrations[2]->down();
        $migrations[1]->down();
        $migrations[0]->down();

        $this->assertSame(['RPLC', 'DAIKI', 'DABL', 'BAT'], DB::table('chevron_customers')->orderBy('id')->pluck('prefix')->all());
        $this->assertSame(['0073_PB/RPLC/DK/2026', '0005/DAIKI/CTG/2026', '0001/BAT/DK/2026'], DB::table('chevron_bills')->orderBy('id')->pluck('bill_no')->all());
        $this->assertSame('0005/DAIKI/CTG/2026', DB::table('acc_voucher_lines')->value('narration'));
        $this->assertFalse(Schema::hasTable('chevron_fix_078'));
    }

    public function test_it_renames_nothing_when_another_bill_has_the_new_number(): void
    {
        DB::table('chevron_bills')->insert(['id' => 4, 'customer_id' => 4, 'bill_no' => '0005/DABL/CTG/2026']);
        $migrations = $this->migrations();
        $migrations[0]->up();
        $migrations[1]->up();

        try {
            $migrations[2]->up();
            $this->fail('The taken number was not noticed.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('0005/DABL/CTG/2026', $error->getMessage());
        }

        $this->assertSame('0073_PB/RPLC/DK/2026', DB::table('chevron_bills')->where('id', 1)->value('bill_no'));
    }

    /**
     * @return list<Migration>
     */
    private function migrations(): array
    {
        return array_map(
            fn (string $name) => require glob(database_path('migrations/*_'.$name.'.php'))[0],
            ['save_chevron_values_before_prefix_from_files', 'set_chevron_customer_prefixes_from_bill_files', 'rename_chevron_bills_to_file_prefixes'],
        );
    }
}
