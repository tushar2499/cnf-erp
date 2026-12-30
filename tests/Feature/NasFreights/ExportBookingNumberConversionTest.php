<?php

namespace Tests\Feature\NasFreights;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ExportBookingNumberConversionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('nas_freights_branches', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable();
            $table->string('export_job_code', 20)->nullable();
        });

        Schema::create('nas_freights_freight_export_bookings', function (Blueprint $table) {
            $table->id();
            $table->string('export_booking_no')->unique();
            $table->unsignedBigInteger('branch_id');
            $table->date('booking_date');
        });

        Schema::create('nas_freights_freight_booking_expenses', function (Blueprint $table) {
            $table->id();
            $table->string('booking_type', 20);
            $table->unsignedBigInteger('booking_id');
            $table->string('booking_no', 100)->nullable();
        });

        $this->migration('create_nas_freights_export_booking_no_changes_table')->up();

        DB::table('nas_freights_branches')->insert(['id' => 1, 'code' => 'DK', 'export_job_code' => 'DHK']);
    }

    public function test_old_numbers_take_the_new_format_and_keep_the_last_three_digits(): void
    {
        $expected = [
            'NASEXP26038'           => 'NF_EXDHK-2026-800038',
            'NASEXP26037_PJ'        => 'NF_EXDHK-2026-800037_PJ',
            'NASEXP26280-PJ3'       => 'NF_EXDHK-2026-800280-PJ3',
            'NAS EXP26017'          => 'NF_EXDHK-2026-800017',
            'NASEXP20284'           => 'NF_EXDHK-2026-800284',
            'NASWEXP26072'          => 'NF_EXDHK-2026-800072',
            '26254'                 => '26254',
            'NASEXP126 & 151'       => 'NASEXP126 & 151',
            'NASEXP261000'          => 'NASEXP261000',
            'NAS/TB/RENATA/01/2026' => 'NAS/TB/RENATA/01/2026',
        ];

        foreach (array_keys($expected) as $no) {
            $this->booking($no);
        }

        $this->migration('convert_nas_freights_export_booking_numbers')->up();

        $this->assertSame(array_values($expected), $this->numbers());
    }

    public function test_a_mistyped_number_never_takes_the_place_of_a_correct_one(): void
    {
        $this->booking('NASEXP20284');
        $this->booking('NASEXP26284');

        $this->migration('convert_nas_freights_export_booking_numbers')->up();

        $this->assertSame(['NASEXP20284', 'NF_EXDHK-2026-800284'], $this->numbers());
    }

    public function test_the_expense_copy_follows_and_down_puts_the_old_numbers_back(): void
    {
        $id = $this->booking('NASEXP26038');
        DB::table('nas_freights_freight_booking_expenses')->insert([
            ['booking_type' => 'export', 'booking_id' => $id, 'booking_no' => 'NASEXP26038'],
            ['booking_type' => 'import', 'booking_id' => $id, 'booking_no' => 'NASIMP26001'],
        ]);
        $migration = $this->migration('convert_nas_freights_export_booking_numbers');

        $migration->up();

        $expenseNos = fn () => DB::table('nas_freights_freight_booking_expenses')->orderBy('id')->pluck('booking_no')->all();
        $this->assertSame(['NF_EXDHK-2026-800038', 'NASIMP26001'], $expenseNos());

        $migration->down();

        $this->assertSame(['NASEXP26038'], $this->numbers());
        $this->assertSame(['NASEXP26038', 'NASIMP26001'], $expenseNos());
        $this->assertSame(0, DB::table('nas_freights_export_booking_no_changes')->count());
    }

    private function migration(string $name): object
    {
        return require glob(database_path("migrations/*_{$name}.php"))[0];
    }

    private function booking(string $no): int
    {
        return DB::table('nas_freights_freight_export_bookings')->insertGetId([
            'export_booking_no' => $no, 'branch_id' => 1, 'booking_date' => '2026-12-24',
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function numbers(): array
    {
        return DB::table('nas_freights_freight_export_bookings')->orderBy('id')->pluck('export_booking_no')->all();
    }
}
