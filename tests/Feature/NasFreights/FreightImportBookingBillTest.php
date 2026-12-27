<?php

namespace Tests\Feature\NasFreights;

use App\Http\Middleware\EnsureBranchSelected;
use App\Http\Middleware\EnsureCompanyAccess;
use App\Models\Accounting\AccFund;
use App\Models\NasFreights\NasFreightsBank;
use App\Models\NasFreights\NasFreightsBranch;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\NasFreights\NasFreightsFreightBooking;
use App\Models\NasFreights\NasFreightsFreightImportBookingBill as Bill;
use App\Models\User;
use App\Services\Accounting\Sources\NasFreights\ImportBookingBillSource;
use App\Services\Accounting\Sources\SourceRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Activitylog\Models\Activity;
use Tests\CreatesFundsTable;
use Tests\TestCase;

class FreightImportBookingBillTest extends TestCase
{
    use CreatesFundsTable;

    private const BRANCH = 1;

    private const MIGRATIONS = [
        '2026_11_12_111641_create_nas_freights_banks_table',
        '2026_12_23_150001_create_nas_freights_freight_import_booking_bills_table',
        '2026_12_27_221336_add_quantity_and_rate_to_nas_freights_freight_import_booking_bill_items_table',
    ];

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createActivityLogTable();
        $this->createSchema();

        $this->user = $this->makeUser('boss', true);
        $this->actingAs($this->user)->withSession([
            'active_company_id'        => 2,
            'active_company_slug'      => 'nas-freights',
            'active_company_name'      => 'NAS Freights',
            'active_company_type'      => 'freight',
            'nas_freights_branch_id'   => self::BRANCH,
            'nas_freights_branch_name' => 'Corporate',
            'nas_freights_branch_code' => 'COR',
        ]);
    }

    /**
     * The bill and bank tables come from their migrations; every other NAS Freights table gets
     * the columns its model may fill (the full migration chain is MySQL-only).
     */
    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable()->unique();
            $table->string('email')->nullable()->unique();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_super')->default(false);
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        $fromMigrations = [(new Bill)->getTable(), (new Bill)->items()->getRelated()->getTable(), (new NasFreightsBank)->getTable()];
        $columns = ['employees' => ['name'], 'companies' => ['name', 'slug']];

        foreach (glob(app_path('Models/NasFreights/*.php')) as $file) {
            $class = 'App\\Models\\NasFreights\\'.basename($file, '.php');
            /** @var Model $model */
            $model = new $class;

            if (! in_array($model->getTable(), $fromMigrations, true)) {
                $columns[$model->getTable()] = array_unique([...($columns[$model->getTable()] ?? []), ...$model->getFillable()]);
            }
        }

        foreach ($columns as $name => $fillable) {
            Schema::create($name, function (Blueprint $table) use ($fillable) {
                $table->id();
                foreach (array_diff($fillable, ['id', 'created_at', 'updated_at']) as $column) {
                    str_ends_with($column, '_id') ? $table->unsignedBigInteger($column)->nullable() : $table->string($column)->nullable();
                }
                $table->timestamps();
            });
        }

        foreach (self::MIGRATIONS as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        // The money receipt migration adds these, and the list totals read them.
        Schema::table((new Bill)->getTable(), function (Blueprint $table) {
            foreach (['received_amount', 'received_ait', 'received_vat', 'settled_amount', 'excess_amount'] as $column) {
                $table->decimal($column, 15, 2)->default(0);
            }
        });

        $this->createFundsTable();
    }

    private function makeUser(string $username, bool $isSuper): User
    {
        $user = User::create(['name' => $username, 'username' => $username, 'email' => "{$username}@example.com", 'password' => 'secret']);
        $user->forceFill(['is_super' => $isSuper])->save();

        return $user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function job(array $attributes = []): NasFreightsFreightBooking
    {
        $customer = NasFreightsCustomer::create(['name' => 'Acme Imports', 'branch_id' => self::BRANCH]);

        return NasFreightsFreightBooking::create($attributes + [
            'freight_booking_no' => 'FIB-0001', 'branch_id' => self::BRANCH, 'customer_id' => $customer->id,
            'booking_date'       => '2026-12-01', 'service_type' => 'Sea', 'currency' => 'BDT', 'status' => 'Draft',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(NasFreightsFreightBooking $job, array $overrides = []): array
    {
        return $overrides + [
            'freight_booking_id' => $job->id,
            'bill_date'          => '2026-12-23',
            'currency'           => 'BDT',
            'items'              => [['name' => 'Ocean freight', 'quantity' => 1, 'rate' => 1000], ['name' => 'D/O charge', 'quantity' => 1, 'rate' => 250.5, 'note' => '1 x 40HC']],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeBill(NasFreightsFreightBooking $job, array $overrides = []): Bill
    {
        $this->post(route('nas-freights.freight-import-booking-bills.store'), $this->form($job, $overrides))->assertSessionHasNoErrors();

        return Bill::latest('id')->firstOrFail();
    }

    public function test_store_saves_totals_vat_and_bill_number(): void
    {
        $bill = $this->makeBill($this->job(), ['currency' => 'USD', 'exchange_rate' => 120, 'vat_title' => 'VAT 15%', 'vat_amount' => 10, 'remarks' => 'First']);

        $this->assertSame('FIB-BILL-'.now()->format('Y').'-0001', $bill->bill_no);
        $this->assertSame('1250.50', $bill->total_amount);
        $this->assertSame('150060.00', $bill->total_bdt_amount);
        $this->assertSame('1200.00', $bill->vat_amount_bdt);
        $this->assertSame(['First', self::BRANCH, $this->user->id, $this->user->id], [$bill->remarks, (int) $bill->branch_id, $bill->created_by, $bill->updated_by]);
        $this->assertSame(['Ocean freight', 'D/O charge'], $bill->items->pluck('name')->all());
        $this->assertTrue($bill->isPlain());
        $this->assertSame(1, Activity::where('log_name', 'nas_freights_import_booking_bill')->where('event', 'CREATE')->count());
    }

    public function test_a_bdt_bill_ignores_a_posted_exchange_rate(): void
    {
        $bill = $this->makeBill($this->job(), ['exchange_rate' => 99]);

        $this->assertSame('1.0000', $bill->exchange_rate);
        $this->assertSame('1250.50', $bill->total_bdt_amount);
    }

    public function test_only_one_bill_of_a_job_may_be_without_a_prefix(): void
    {
        $job = $this->job();
        $this->makeBill($job);

        $this->post(route('nas-freights.freight-import-booking-bills.store'), $this->form($job, ['bill_prefix_ref' => '  ', 'bill_prefix_job' => '']))
            ->assertSessionHasErrors('bill_prefix');
        $this->assertSame(1, Bill::count());

        $partial = $this->makeBill($job, ['bill_prefix_ref' => '_PB', 'bill_prefix_job' => '_PJ']);

        $this->assertSame($partial->bill_no.'_PB', $partial->billRefNo());
        $this->assertSame('FIB-0001_PJ', $partial->jobRefNo());
    }

    public function test_update_keeps_the_prefix_rule(): void
    {
        $job = $this->job();
        $first = $this->makeBill($job);
        $partial = $this->makeBill($job, ['bill_prefix_ref' => '_PB']);

        $this->put(route('nas-freights.freight-import-booking-bills.update', $partial), $this->form($job))
            ->assertSessionHasErrors('bill_prefix');
        $this->assertSame('_PB', $partial->fresh()->bill_prefix_ref);

        $this->put(route('nas-freights.freight-import-booking-bills.update', $first), $this->form($job, ['save_action' => 'stay', 'items' => [['name' => 'Ocean freight', 'quantity' => 1, 'rate' => 5]]]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('nas-freights.freight-import-booking-bills.edit', $first));
        $this->assertSame('5.00', $first->fresh()->total_amount);
        $this->assertSame(1, $first->items()->count());
    }

    public function test_another_branch_cannot_reach_a_bill_or_its_job(): void
    {
        $job = $this->job();
        $bill = $this->makeBill($job);
        $this->withSession(['nas_freights_branch_id' => 9]);

        foreach (['show', 'edit', 'print'] as $page) {
            $this->get(route("nas-freights.freight-import-booking-bills.{$page}", $bill))->assertNotFound();
        }

        $this->put(route('nas-freights.freight-import-booking-bills.update', $bill), $this->form($job))->assertSessionHasErrors('freight_booking_id');
        $this->deleteJson(route('nas-freights.freight-import-booking-bills.destroy', $bill))->assertNotFound();
        $this->post(route('nas-freights.freight-import-booking-bills.store'), $this->form($job))->assertSessionHasErrors('freight_booking_id');
        $this->get(route('nas-freights.freight-import-booking-bills.create', ['booking_id' => $job->id]))->assertNotFound();
        $this->assertSame(1, Bill::count());
    }

    public function test_every_action_needs_its_permission(): void
    {
        $job = $this->job();
        $bill = $this->makeBill($job);
        $this->withoutMiddleware([EnsureCompanyAccess::class, EnsureBranchSelected::class])->actingAs($this->makeUser('clerk', false));

        foreach (['index', 'create', 'search-bookings'] as $page) {
            $this->get(route("nas-freights.freight-import-booking-bills.{$page}"))->assertForbidden();
        }

        foreach (['show', 'edit', 'print'] as $page) {
            $this->get(route("nas-freights.freight-import-booking-bills.{$page}", $bill))->assertForbidden();
        }

        $this->post(route('nas-freights.freight-import-booking-bills.store'), $this->form($job))->assertForbidden();
        $this->put(route('nas-freights.freight-import-booking-bills.update', $bill), $this->form($job))->assertForbidden();
        $this->deleteJson(route('nas-freights.freight-import-booking-bills.destroy', $bill))->assertForbidden();
    }

    public function test_the_form_prefills_the_prefix_of_a_partial_bill(): void
    {
        $job = $this->job();
        $url = route('nas-freights.freight-import-booking-bills.create', ['booking_id' => $job->id]);

        $this->get($url)->assertOk()->assertDontSee('value="_PB"', false)->assertSee('data-job-plain-bills="0"', false);

        $first = $this->makeBill($job);

        $this->get($url)->assertOk()->assertSee('value="_PB"', false)->assertSee('value="_PJ"', false)->assertSee('data-job-plain-bills="1"', false);
        $this->get(route('nas-freights.freight-import-booking-bills.edit', $first))->assertOk()->assertDontSee('value="_PB"', false);
    }

    public function test_list_view_and_delete(): void
    {
        $job = $this->job();
        $this->makeBill($job);
        $partial = $this->makeBill($job, ['bill_prefix_job' => '_PJ']);

        $this->get(route('nas-freights.freight-import-booking-bills.index'))->assertOk()->assertSee('Import Booking/Job Bills');
        $rows = $this->getJson(route('nas-freights.freight-import-booking-bills.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['FIB-0001', 'FIB-0001_PJ'], array_column($rows, 'booking_no'));

        $this->get(route('nas-freights.freight-import-booking-bills.show', $partial))
            ->assertOk()
            ->assertSee('Partial Bill')
            ->assertSee('FIB-0001_PJ');

        $this->deleteJson(route('nas-freights.freight-import-booking-bills.destroy', $partial))->assertOk();
        $this->assertSame(1, Bill::count());
        $this->assertSame(1, Activity::where('log_name', 'nas_freights_import_booking_bill')->where('event', 'DELETE')->count());
    }

    public function test_print_shows_the_prefixed_numbers_and_the_job_shipment(): void
    {
        $job = $this->job([
            'mbl_mawb_no'         => 'MBL-77', 'hbl_hawb_no' => 'HBL-88', 'lc_tt_cad_no' => 'LC-99',
            'customer_invoice_no' => 'INV-5', 'customer_invoice_date' => '2026-11-30', 'pol' => 'Shanghai',
        ]);
        $bank = AccFund::factory()->create(['account_no' => '555000111']);
        $this->makeBill($job);
        $partial = $this->makeBill($job, [
            'bill_prefix_ref' => '_PB', 'bill_prefix_job' => '_PJ', 'currency' => 'USD', 'exchange_rate' => 100,
            'vat_amount'      => 5, 'fund_id' => $bank->id,
        ]);

        $this->get(route('nas-freights.freight-import-booking-bills.print', $partial))
            ->assertOk()
            ->assertSee('DEBIT NOTE')
            ->assertSee('BILL NO: INV-5_PB')
            ->assertSee('Date: 30/11/2026')
            ->assertSee('SHIPMENT REF. NO: FIB-0001_PJ')
            ->assertSeeInOrder(['Acme Imports', 'MBL-77', 'HBL-88', 'LC-99', 'Shanghai'])
            ->assertDontSee('Invoice No')
            ->assertDontSee('Invoice Date')
            ->assertSeeInOrder(['Sub Total in USD', '$ 1,250.50', 'Total Amount in USD', '$ 1,255.50'], false)
            ->assertSee('125,550.00')
            ->assertSee('555000111')
            ->assertDontSee('CONSIGNEE')
            ->assertDontSee('S.B. NO');
    }

    public function test_print_matches_the_sample_debit_note(): void
    {
        $job = $this->job(['service_type' => 'Road', 'incoterms' => 'EXW', 'consignment_note_no' => '213301']);
        $job->items()->create(['package_type' => 'Pallet', 'quantity' => 3, 'net_weight' => 1209.54, 'gross_weight' => 1389.6, 'weight_unit' => 'KG']);
        $bill = $this->makeBill($job, [
            'currency' => 'USD', 'exchange_rate' => 125.5,
            'items'    => [['name' => 'EXW Charges', 'quantity' => 1, 'rate' => 660], ['name' => 'Agency Commission', 'quantity' => 1, 'rate' => 15]],
        ]);

        $this->get(route('nas-freights.freight-import-booking-bills.print', $bill))
            ->assertOk()
            ->assertSee('BILL NO: '.$bill->bill_no)
            ->assertSee('Date: '.$bill->bill_date->format('d/m/Y'))
            ->assertSeeInOrder(['213301', '03 PALLETS', 'EXW / Road Shipment', '1209.54 KGS.', '1389.60 KGS.'])
            ->assertSeeInOrder(['EXW Charges', '$ 660.00', '01', '$ 660.00', 'Agency Commission', '$ 15.00'])
            ->assertSee('$ 675.00')
            ->assertSee('BDT 125.50')
            ->assertSee('84,712.50')
            ->assertSee('BDT EIGHTY-FOUR THOUSAND SEVEN HUNDRED TWELVE TAKA FIFTY PAISA ONLY.')
            ->assertDontSee('Sub Total')
            ->assertDontSee('Bank Details');
    }

    public function test_print_shows_the_branch_license_number_of_the_shipment_mode(): void
    {
        NasFreightsBranch::create([
            'id'             => self::BRANCH, 'name' => 'Corporate',
            'sea_license_no' => 'SEA-11', 'air_license_no' => 'AIR-22', 'road_license_no' => 'ROAD-33',
        ]);

        foreach (['Sea' => 'SEA-11', 'Air' => 'AIR-22', 'Road' => 'ROAD-33'] as $mode => $licenseNo) {
            $bill = $this->makeBill($this->job(['freight_booking_no' => "FIB-{$mode}", 'service_type' => $mode]));

            $this->get(route('nas-freights.freight-import-booking-bills.print', $bill))
                ->assertOk()
                ->assertSee("F/F LICENSE NO: {$licenseNo}");
        }
    }

    public function test_print_without_a_license_number_drops_the_bracket(): void
    {
        NasFreightsBranch::create(['id' => self::BRANCH, 'name' => 'Corporate']);
        $bill = $this->makeBill($this->job());

        $this->get(route('nas-freights.freight-import-booking-bills.print', $bill))
            ->assertOk()
            ->assertSeeText('payable in favor of NAS FREIGHTS AND LOGISTICS LTD.')
            ->assertDontSee('F/F LICENSE NO');
    }

    public function test_branch_form_saves_license_numbers_as_typed(): void
    {
        $this->postJson(route('nas-freights.settings.branches.store'), ['name' => 'Dhaka', 'sea_license_no' => '0683'])->assertOk();
        $branch = NasFreightsBranch::where('name', 'Dhaka')->firstOrFail();
        $this->assertSame(['0683', null], [$branch->sea_license_no, $branch->air_license_no]);

        $this->putJson(route('nas-freights.settings.branches.update', $branch), ['name' => 'Dhaka', 'air_license_no' => '0007/2027'])->assertOk();
        $this->assertSame([null, '0007/2027'], [$branch->fresh()->sea_license_no, $branch->fresh()->air_license_no]);

        $this->putJson(route('nas-freights.settings.branches.update', $branch), ['name' => 'Dhaka', 'road_license_no' => str_repeat('9', 51)])
            ->assertJsonValidationErrors('road_license_no');
    }

    public function test_print_of_a_bdt_bill_has_no_foreign_total_or_rate(): void
    {
        $bill = $this->makeBill($this->job());

        $this->get(route('nas-freights.freight-import-booking-bills.print', $bill))
            ->assertOk()
            ->assertSee('1,250.50')
            ->assertSee('Total Amount in BDT')
            ->assertDontSee('Total Amount in USD')
            ->assertDontSee('Rate of Exchange');
    }

    public function test_the_job_shows_its_bills_and_takes_them_with_it_when_deleted(): void
    {
        $job = $this->job();

        $this->get(route('nas-freights.freight-import-bookings.show', $job))->assertOk()->assertSee('No bill created yet');

        $this->makeBill($job);
        $partial = $this->makeBill($job, ['bill_prefix_ref' => '_PB', 'vat_amount' => 9]);

        $this->get(route('nas-freights.freight-import-bookings.show', $job))->assertOk()->assertSee('2 bills created')->assertSee($partial->bill_no)->assertSee('2,510.00');
        $this->get(route('nas-freights.freight-import-bookings.edit', $job))->assertOk()->assertSee('2 bills created');

        $row = $this->getJson(route('nas-freights.freight-import-bookings.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data.0');
        $this->assertSame('2,510.00', $row['bill_amount']);
        $this->assertStringContainsString('Its bills are deleted too.', $row['action']);

        $this->deleteJson(route('nas-freights.freight-import-bookings.destroy', $job))->assertOk();
        $this->assertSame(0, Bill::count());
        $this->assertSame(0, DB::table('nas_freights_freight_import_booking_bill_items')->count());
        $this->assertSame(2, Activity::where('log_name', 'nas_freights_import_booking_bill')->where('event', 'DELETE')->count());
    }

    public function test_amount_is_quantity_times_rate_and_a_posted_amount_is_ignored(): void
    {
        $bill = $this->makeBill($this->job(), [
            'currency' => 'USD', 'exchange_rate' => 100,
            'items'    => [
                ['name' => 'Ocean freight', 'quantity' => 3, 'rate' => 250, 'amount' => 1],
                ['name' => 'Handling', 'quantity' => 0.5, 'rate' => 2.01],
            ],
        ]);

        $this->assertSame(['3.000', '0.500'], $bill->items->pluck('quantity')->all());
        $this->assertSame(['250.00', '2.01'], $bill->items->pluck('rate')->all());
        $this->assertSame(['750.00', '1.01'], $bill->items->pluck('amount')->all());
        $this->assertSame(['75000.00', '101.00'], $bill->items->pluck('amount_bdt')->all());
        $this->assertSame(['751.01', '75101.00'], [$bill->total_amount, $bill->total_bdt_amount]);
        $this->assertStringContainsString('qty 3.000, rate 250.00', Activity::where('log_name', 'nas_freights_import_booking_bill')->sole()->properties['attributes']['rows']);
    }

    public function test_a_new_row_starts_with_the_cargo_quantity_of_the_job(): void
    {
        $job = $this->job();

        $this->get(route('nas-freights.freight-import-booking-bills.create', ['booking_id' => $job->id]))
            ->assertOk()->assertSee('data-job-qty="1"', false);

        $job->items()->create(['item_type' => 'container', 'quantity' => 2, 'package_qty' => 500]);
        $job->items()->create(['item_type' => 'package', 'quantity' => 3]);

        $this->get(route('nas-freights.freight-import-booking-bills.create', ['booking_id' => $job->id]))
            ->assertOk()->assertSee('data-job-qty="5"', false);
    }

    public function test_update_keeps_a_typed_quantity_and_needs_quantity_and_rate(): void
    {
        $job = $this->job();
        $job->items()->create(['item_type' => 'container', 'quantity' => 2]);
        $bill = $this->makeBill($job);

        $this->put(route('nas-freights.freight-import-booking-bills.update', $bill), $this->form($job, ['items' => [['name' => 'Ocean freight', 'quantity' => 7, 'rate' => 5]]]))
            ->assertSessionHasNoErrors();

        $this->assertSame(['7.000', '35.00'], [$bill->items()->sole()->quantity, $bill->fresh()->total_amount]);
        $this->get(route('nas-freights.freight-import-booking-bills.edit', $bill))->assertOk()->assertSee('"quantity":7', false);

        $this->put(route('nas-freights.freight-import-booking-bills.update', $bill), $this->form($job, ['items' => [['name' => 'Ocean freight', 'amount' => 5]]]))
            ->assertSessionHasErrors(['items.0.quantity', 'items.0.rate']);
    }

    public function test_print_shows_rate_quantity_and_amount(): void
    {
        $bill = $this->makeBill($this->job(), ['items' => [
            ['name' => 'Container charge', 'quantity' => 3, 'rate' => 125],
            ['name' => 'Weight charge', 'quantity' => 1209.5, 'rate' => 2],
        ]]);

        $this->get(route('nas-freights.freight-import-booking-bills.print', $bill))
            ->assertOk()
            ->assertSeeInOrder([
                'Container charge', '125.00', '<div class="line qty">03</div>', '375.00',
                'Weight charge', '2.00', '<div class="line qty">1209.5</div>', '2,419.00',
            ], false);
    }

    public function test_an_old_row_is_backfilled_as_one_unit_at_its_amount(): void
    {
        $bill = $this->makeBill($this->job());
        $items = DB::table('nas_freights_freight_import_booking_bill_items');
        $items->where('bill_id', $bill->id)->update(['rate' => 0]);
        DB::table('nas_freights_freight_import_booking_bill_items')->where('name', 'D/O charge')->update(['quantity' => 2, 'rate' => 9]);

        (require database_path('migrations/2026_12_27_221337_backfill_quantity_and_rate_on_nas_freights_freight_import_booking_bill_items.php'))->up();

        $rows = $bill->items()->get()->keyBy('name');

        $this->assertSame(['1.000', '1000.00'], [$rows['Ocean freight']->quantity, $rows['Ocean freight']->rate]);
        $this->assertSame(['2.000', '9.00'], [$rows['D/O charge']->quantity, $rows['D/O charge']->rate]);
    }

    public function test_bills_are_accounting_entries(): void
    {
        $job = $this->job();
        $bill = $this->makeBill($job, ['vat_amount' => 100]);

        $this->assertTrue((new SourceRegistry)->has('freights.import_bill'));

        $entry = app(ImportBookingBillSource::class)->entries(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'))->sole();

        $this->assertSame([$bill->bill_no, 'customer', (int) $job->customer_id, 'Acme Imports'], [$entry->docNo, $entry->partyType, $entry->partyId, $entry->partyName]);
        $this->assertSame(1350.5, round($entry->total(), 2));
    }
}
