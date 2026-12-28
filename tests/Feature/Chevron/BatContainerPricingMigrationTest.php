<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronCustomer;
use App\Services\Chevron\CustomerBillingRules;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Audit\AuditTestCase;

/**
 * The data migration that prices British American Tobacco's bills by the number of containers
 * (context/plans/093): run, run again, roll back.
 */
class BatContainerPricingMigrationTest extends AuditTestCase
{
    private const BAT = 1;

    private const OTHER = 2;

    private const TABLES = ['chevron_customers', 'chevron_customer_head_amounts', 'chevron_customer_commission_rules', 'chevron_customer_bill_rules', 'chevron_expense_heads'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('Chevron');
        $this->addAuditColumns();
        Schema::create('chevron_expense_head_employees', function (Blueprint $table) {
            $table->unsignedBigInteger('expense_head_id');
            $table->unsignedBigInteger('employee_id');
        });
        $this->migration('create_chevron_fix_093_table')->up();
        $this->oldRules();
    }

    public function test_it_gives_bat_the_charges_of_the_sheet_and_its_print_format(): void
    {
        $this->pricing()->up();

        $this->assertSame('bat', DB::table('chevron_customers')->where('id', self::BAT)->value('bill_format'));
        // 17 rows of the sheet and the 2 Manik rows that stay, after them
        $this->assertSame(19, DB::table('chevron_customer_head_amounts')->where('customer_id', self::BAT)->count());
        $this->assertSame(
            ['17' => '52000', '18' => '53000'],
            DB::table('chevron_customer_head_amounts')->where('customer_id', self::BAT)->where('case_label', 'like', '%Manik%')->orderBy('id')->pluck('amount', 'sort_order')->all()
        );
        $this->assertSame(0, DB::table('chevron_customer_commission_rules')->where('customer_id', self::BAT)->count());
        $this->assertSame(['Extra service charge (sea)'], DB::table('chevron_customer_bill_rules')->where('customer_id', self::BAT)->pluck('charge')->all());

        $newHeads = DB::table('chevron_expense_heads')->where('name', 'like', 'SEA PER ADDITIONAL CONTAINER AFTER _ CONTAINER%')->get();
        $this->assertCount(2, $newHeads);
        foreach ($newHeads as $head) {
            $this->assertEquals([625, 1, 1, 'External'], [$head->expense_category_id, $head->is_bill, $head->is_active, $head->type]);
        }

        // The other customer keeps everything
        $this->assertSame(1, DB::table('chevron_customer_head_amounts')->where('customer_id', self::OTHER)->count());
        $this->assertSame(1, DB::table('chevron_customer_commission_rules')->where('customer_id', self::OTHER)->count());
        $this->assertNull(DB::table('chevron_customers')->where('id', self::OTHER)->value('bill_format'));
    }

    public function test_the_new_charges_work_out_to_the_amounts_of_the_sheet(): void
    {
        $this->pricing()->up();
        $rows = ChevronCustomer::findOrFail(self::BAT)->headAmounts;
        $total = fn (string $case, ?int $containers): float => round((float) collect(app(CustomerBillingRules::class)->heads($rows, $case, $containers))->sum('amount'), 2);

        // 5 x 40 ft FCL: 49,117.01 with VAT; one LCL consignment; one 20 ft box to Gazipur: 45,800 with VAT
        $this->assertSame(42710.44, $total('FCL', 5));
        $this->assertSame(19623.48, $total('LCL', null));
        $this->assertSame(39826.09, $total('20 ft: Gazipur', 1));
        $this->assertSame(203043.50, $total('40 ft: Gazipur', 5));
    }

    public function test_running_it_again_changes_nothing(): void
    {
        $this->pricing()->up();
        DB::table('chevron_customer_head_amounts')->where('case_label', 'Cover van')->update(['amount' => 24000]);
        $after = $this->rows();

        $this->pricing()->up();

        $this->assertEquals($after, $this->rows());
    }

    public function test_rolling_it_back_puts_the_old_rules_back(): void
    {
        $before = $this->rows();

        $this->pricing()->up();
        $this->pricing()->down();

        $this->assertEquals($before, $this->rows());
        $this->assertSame(0, DB::table('chevron_fix_093')->count());

        $this->migration('create_chevron_fix_093_table')->down();
        $this->assertFalse(Schema::hasTable('chevron_fix_093'));
    }

    public function test_a_new_head_that_a_bill_line_uses_stays_after_the_rollback(): void
    {
        $this->pricing()->up();
        $head = DB::table('chevron_expense_heads')->where('name', 'SEA PER ADDITIONAL CONTAINER AFTER 1 CONTAINER CTG')->value('id');
        DB::table('chevron_bill_items')->insert(['bill_id' => 1, 'expense_head_id' => $head, 'amount' => 3304.35]);

        $this->pricing()->down();

        $this->assertSame(1, DB::table('chevron_expense_heads')->where('id', $head)->count());
        $this->assertSame(0, DB::table('chevron_expense_heads')->where('name', 'SEA PER ADDITIONAL CONTAINER AFTER 3 CONTAINERS CTG')->count());
    }

    public function test_it_changes_nothing_when_a_head_is_missing(): void
    {
        DB::table('chevron_expense_heads')->where('name', 'STAMP CHARGE WITH COMMISSION')->delete();

        $this->assertNothingChanges();
    }

    public function test_it_changes_nothing_when_the_customer_is_missing(): void
    {
        DB::table('chevron_customers')->where('id', self::BAT)->update(['name' => 'BRITISH COUNCIL']);

        $this->assertNothingChanges();
    }

    private function assertNothingChanges(): void
    {
        $before = $this->rows();

        $this->pricing()->up();
        $this->assertEquals($before, $this->rows());

        $this->pricing()->down();
        $this->assertEquals($before, $this->rows());
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function rows(): array
    {
        return collect(self::TABLES)->mapWithKeys(fn (string $table) => [
            $table => DB::table($table)->orderBy('id')->get()->map(fn (object $row) => (array) $row)->all(),
        ])->all();
    }

    private function migration(string $name): Migration
    {
        return require glob(database_path("migrations/*_{$name}.php"))[0];
    }

    private function pricing(): Migration
    {
        return $this->migration('price_chevron_bat_bills_by_container_count');
    }

    /**
     * BAT as it is before the migration (the name with a double space), and one other customer.
     */
    private function oldRules(): void
    {
        DB::table('chevron_customers')->insert([
            ['id' => self::BAT, 'customer_id' => 'CUS-1', 'name' => 'BRITISH AMERICAN TOBACCO BD.  CO. LTD.'],
            ['id' => self::OTHER, 'customer_id' => 'CUS-2', 'name' => 'Example Co. Ltd'],
        ]);

        $head = fn (string $name): int => (int) DB::table('chevron_expense_heads')->insertGetId([
            'name' => $name, 'expense_category_id' => 625, 'is_bill' => 1, 'is_job' => 0, 'type' => 'External', 'is_active' => 1,
        ]);
        foreach (['SEA AGENCY COMMISSION FOR ST CONTAINER CTG', 'SEA PER ADDITIONAL CONTAINER AFTER CONTAINER CTG', 'EXAMINATION AT PORT UP TO CONTAINERS',
            'ON CHASSIS DELIVERY PERMISSION FOR TAKING OUT FCL CONTAINERS PER CONSIGNMENT', 'STAMP CHARGE WITH COMMISSION', 'CTG PORT TO'] as $name) {
            $head($name);
        }
        $examination = $head('100% EXAMINATION AT PORT');
        $transport = $head('TRANSPORT CHARGE');

        foreach ([
            [self::BAT, $examination, 'LCL', 5000],
            [self::BAT, $transport, '20 ft: Dhaka, Savar, Gazipur', 43000],
            [self::BAT, $transport, '20 ft: Manik', 52000],
            [self::BAT, $transport, '40 ft: Manik', 53000],
            [self::OTHER, $transport, 'LCL', 1000],
        ] as $position => [$customer, $headId, $case, $amount]) {
            DB::table('chevron_customer_head_amounts')->insert([
                'customer_id'  => $customer, 'sort_order' => $position, 'expense_head_id' => $headId, 'case_label' => $case, 'amount' => $amount,
                'charge_basis' => 'consignment', 'free_containers' => 0,
            ]);
        }

        foreach ([self::BAT, self::OTHER] as $customer) {
            DB::table('chevron_customer_commission_rules')->insert([
                'customer_id' => $customer, 'sort_order' => 0, 'case_label' => 'LCL', 'base' => 'INVOICE VALUE', 'fixed_amount' => '10000.00', 'is_sliced' => 0,
            ]);
        }

        foreach (['Sea per additional container after 1 container (CTG)', 'Sea per additional container after 3 containers (CTG)', 'Extra service charge (sea)'] as $position => $charge) {
            DB::table('chevron_customer_bill_rules')->insert(['customer_id' => self::BAT, 'sort_order' => $position, 'charge' => $charge, 'instruction' => '3,800']);
        }
    }
}
