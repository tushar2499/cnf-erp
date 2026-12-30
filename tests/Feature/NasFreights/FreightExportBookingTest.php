<?php

namespace Tests\Feature\NasFreights;

use App\Enums\NasFreights\LookupTypeEnum;
use App\Models\NasFreights\NasFreightsFreightExportBooking;
use App\Models\NasFreights\NasFreightsFreightExportBookingBill;
use App\Models\NasFreights\NasFreightsFreightExportBookingDocument;
use App\Models\NasFreights\NasFreightsFreightExportBookingPartyInvoice;
use App\Models\NasFreights\NasFreightsLookup;
use App\Models\NasFreights\NasFreightsOverseasAgent;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\CreatesExportReceiptAllocations;
use Tests\CreatesFundsTable;
use Tests\CreatesLookupsTable;
use Tests\TestCase;

class FreightExportBookingTest extends TestCase
{
    use CreatesExportReceiptAllocations;
    use CreatesFundsTable;
    use CreatesLookupsTable;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createActivityLogTable();

        DB::connection()->getPdo()->sqliteCreateFunction(
            'REGEXP',
            fn ($pattern, $value) => (int) preg_match('/'.$pattern.'/', (string) $value),
            2
        );

        DB::connection()->getPdo()->sqliteCreateFunction(
            'DATE_FORMAT',
            fn ($date, $format) => $date === null ? null : Carbon::parse($date)->format(strtr($format, ['%d' => 'd', '%b' => 'M', '%Y' => 'Y'])),
            2
        );
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts), -1);

        $this->createSchema();
        $this->createExportReceiptAllocationTable();
        $this->seedUserAndCompany();
        $this->createFundsTable();
        $this->createLookupsTable();
    }

    /**
     * Signs in a non-super user whose role holds exactly the given permissions.
     *
     * @param  array<int, string>  $permissions
     */
    private function actingAsUserWith(array $permissions): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        $roleId = DB::table('roles')->insertGetId(['name' => 'Export']);

        foreach ($permissions as $permission) {
            DB::table('role_has_permissions')->insert([
                'role_id'       => $roleId,
                'permission_id' => DB::table('permissions')->insertGetId(['name' => $permission]),
            ]);
        }

        $user = User::create(['name' => 'Export User', 'username' => 'export', 'password' => bcrypt('secret'), 'is_active' => true]);
        $user->forceFill(['role_id' => $roleId])->save();

        $this->actingAs($user);
    }

    public function test_dashboard_shows_export_figures_of_the_active_branch(): void
    {
        $this->actingAsUserWith(['freight.export-booking.list', 'freight.export-booking-bill.list']);
        $this->withSession($this->sessionWithBranch());

        $billed = $this->createBooking(['export_booking_no' => 'EXP-BILLED', 'status' => 'Confirmed']);
        $this->createBooking(['export_booking_no' => 'EXP-OPEN']);
        $this->createBooking(['export_booking_no' => 'EXP-OTHER', 'branch_id' => 2]);
        $billed->bills()->create([
            'bill_no'          => 'FEB-1', 'branch_id' => 1, 'bill_type' => 'Customer', 'bill_date' => now()->toDateString(),
            'total_bdt_amount' => 1000, 'vat_amount_bdt' => 150, 'status' => 'Draft',
        ]);

        $response = $this->get(route('nas-freights.dashboard'))
            ->assertOk()
            ->assertSee('Recent Export Jobs')
            ->assertSee('Recent Export Bills')
            ->assertSee('EXP-OPEN')
            ->assertDontSee('EXP-OTHER')
            ->assertDontSee('Export Expense (Month)')
            ->assertDontSee('Transport (Month)');

        $export = $response->viewData('export');

        $this->assertSame(2, $export['jobsTotal']);
        $this->assertSame(1, $export['unbilledJobs']);
        $this->assertSame(1150.0, $export['billedMonth']);
    }

    public function test_dashboard_shows_only_the_export_modules_the_user_holds(): void
    {
        $this->actingAsUserWith(['freight.export-booking.expense-manage']);
        $this->withSession($this->sessionWithBranch());

        $this->get(route('nas-freights.dashboard'))
            ->assertOk()
            ->assertSee('Export Expense (Month)')
            ->assertDontSee('Recent Export Jobs')
            ->assertDontSee('Recent Export Bills');
    }

    public function test_dashboard_hides_the_export_section_without_export_permissions(): void
    {
        $this->actingAsUserWith([]);
        $this->withSession($this->sessionWithBranch());

        $this->get(route('nas-freights.dashboard'))
            ->assertOk()
            ->assertDontSee('export-overview-title');
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable()->unique();
            $table->string('email')->nullable()->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_super')->default(false);
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('nas_freights_branches', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 20)->nullable();
            $table->string('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_30_170945_add_export_job_code_to_nas_freights_branches_table.php'))->up();

        Schema::create('nas_freights_customers', function (Blueprint $table) {
            $table->id();
            $table->string('business_type')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('customer_id')->unique();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('status')->default('Active');
            $table->timestamps();
        });

        Schema::create('nas_freights_employees', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('name');
            $table->string('code')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('nas_freights_overseas_agents', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('agent_code')->nullable();
            $table->string('country')->nullable();
            $table->string('city')->nullable();
            $table->text('address')->nullable();
            $table->string('contact_person', 150)->nullable();
            $table->string('designation', 100)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('mobile', 50)->nullable();
            $table->string('payment_terms', 100)->nullable();
            $table->text('remarks')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('nas_freights_shipping_carriers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('carrier_code')->nullable();
            $table->string('scac_code')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('nas_freights_container_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('nas_freights_package_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('nas_freights_rfqs', function (Blueprint $table) {
            $table->id();
            $table->string('rfq_no')->unique();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->date('rfq_date');
            $table->date('valid_until')->nullable();
            $table->string('type');
            $table->string('service_type')->nullable();
            $table->string('incoterms')->nullable();
            $table->string('currency')->nullable();
            $table->string('pol')->nullable();
            $table->string('pod')->nullable();
            $table->string('place_of_receipt')->nullable();
            $table->string('place_of_delivery')->nullable();
            $table->text('commodity_description')->nullable();
            $table->text('remarks')->nullable();
            $table->string('status')->default('Draft');
            $table->string('lost_reason')->nullable();
            $table->unsignedBigInteger('converted_freight_booking_id')->nullable();
            $table->unsignedBigInteger('salesperson_id')->nullable();
            $table->unsignedBigInteger('overseas_agent_id')->nullable();
            $table->unsignedBigInteger('shipping_carrier_id')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_rfq_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('rfq_id');
            $table->string('item_type');
            $table->string('container_size')->nullable();
            $table->string('package_type')->nullable();
            $table->string('hs_code')->nullable();
            $table->string('commodity')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('gross_weight', 10, 3)->nullable();
            $table->string('weight_unit')->default('KG');
            $table->decimal('volume_cbm', 10, 3)->nullable();
            $table->decimal('cargo_value', 14, 2)->nullable();
            $table->string('country_of_origin')->nullable();
            $table->boolean('is_dangerous_goods')->default(false);
            $table->string('special_handling')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_freight_export_booking_documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('export_booking_id');
            $table->unsignedSmallInteger('party_document_no')->default(1);
            $table->string('doc_type', 20);
            $table->string('doc_no')->nullable();
            $table->date('doc_date')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('nas_freights_freight_export_bookings', function (Blueprint $table) {
            $table->id();
            $table->string('export_booking_no')->index();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('rfq_id')->nullable();
            $table->string('rfq_no')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('party_bill_ref_no')->nullable();
            $table->date('party_bill_date')->nullable();
            $table->unsignedBigInteger('salesperson_id')->nullable();
            $table->unsignedBigInteger('overseas_agent_id')->nullable();
            $table->unsignedBigInteger('shipping_carrier_id')->nullable();
            $table->date('booking_date');
            $table->string('service_type');
            $table->string('incoterms')->nullable();
            $table->string('currency')->default('BDT');
            $table->decimal('exchange_rate', 14, 4)->nullable();
            $table->string('pol')->nullable();
            $table->string('pod')->nullable();
            $table->string('place_of_receipt')->nullable();
            $table->string('place_of_delivery')->nullable();
            $table->text('commodity_description')->nullable();
            $table->json('hs_codes')->nullable();
            $table->string('vessel_name')->nullable();
            $table->string('voyage_no')->nullable();
            $table->string('export_bl_no')->nullable();
            $table->string('booking_note_no')->nullable();
            $table->date('bl_date')->nullable();
            $table->string('hawb_hbl_no')->nullable();
            $table->date('hawb_hbl_date')->nullable();
            $table->string('exp_no')->nullable();
            $table->date('exp_date')->nullable();
            $table->string('invoice_no')->nullable();
            $table->date('invoice_date')->nullable();
            $table->string('lc_no')->nullable();
            $table->date('etd')->nullable();
            $table->date('eta')->nullable();
            $table->string('status')->default('Draft');
            $table->text('remarks')->nullable();
            $table->decimal('transport_amount', 14, 2)->default(0);
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_30_195843_add_partial_job_columns_to_nas_freights_freight_export_bookings_table.php'))->up();

        Schema::create('nas_freights_freight_export_booking_party_invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('export_booking_id');
            $table->unsignedSmallInteger('party_document_no')->default(1);
            $table->string('invoice_no');
            $table->date('invoice_date')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('nas_freights_freight_export_booking_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('export_booking_id');
            $table->string('item_type');
            $table->string('container_size')->nullable();
            $table->string('container_no')->nullable();
            $table->string('seal_no')->nullable();
            $table->string('package_type')->nullable();
            $table->unsignedInteger('package_qty')->nullable();
            $table->string('hs_code')->nullable();
            $table->string('commodity')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('gross_weight', 10, 3)->nullable();
            $table->decimal('chargeable_weight', 10, 3)->nullable();
            $table->string('weight_unit')->default('KG');
            $table->decimal('volume_cbm', 10, 3)->nullable();
            $table->string('country_of_origin')->nullable();
            $table->boolean('is_dangerous_goods')->default(false);
            $table->string('special_handling')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_banks', function (Blueprint $table) {
            $table->id();
            $table->string('account_name');
            $table->string('account_number')->unique();
            $table->string('account_type', 50);
            $table->string('bank_name');
            $table->string('bank_branch')->nullable();
            $table->string('routing_number', 50)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('nas_freights_freight_export_booking_bills', function (Blueprint $table) {
            $table->id();
            $table->string('bill_no')->unique();
            $table->unsignedBigInteger('export_booking_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('bill_type');
            $table->string('bill_prefix_ref', 100)->nullable();
            $table->string('bill_prefix_job', 100)->nullable();
            $table->date('bill_date')->nullable();
            $table->string('currency')->nullable();
            $table->decimal('exchange_rate', 14, 4)->default(1);
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->decimal('total_bdt_amount', 14, 2)->default(0);
            $table->string('vat_title')->nullable();
            $table->decimal('vat_amount', 15, 2)->default(0);
            $table->decimal('vat_amount_bdt', 15, 2)->default(0);
            foreach (['received_amount', 'received_ait', 'received_vat', 'settled_amount', 'excess_amount'] as $column) {
                $table->decimal($column, 15, 2)->default(0);
            }
            $table->string('status')->default('Draft');
            $table->text('remarks')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_freight_export_booking_bill_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bill_id');
            $table->string('name');
            $table->string('note', 500)->nullable();
            $table->decimal('amount', 14, 2)->default(0);
            $table->decimal('amount_bdt', 14, 2)->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('nas_freights_freight_export_booking_transport_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('export_booking_id');
            $table->string('cover_van_no')->nullable();
            $table->string('challan_no')->nullable();
            $table->string('capacity')->nullable();
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->string('supplier_name')->nullable();
            $table->decimal('qty', 12, 2)->default(0);
            $table->decimal('supplier_rate', 12, 2)->default(0);
            $table->decimal('customer_rate', 12, 2)->default(0);
            $table->unsignedInteger('demurrage_days')->default(0);
            $table->decimal('cus_demurrage_charge', 12, 2)->default(0);
            $table->decimal('sup_demurrage_charge', 12, 2)->default(0);
            $table->decimal('amount', 14, 2)->default(0);
            $table->string('location_from')->nullable();
            $table->string('location_to')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_bill_item_descriptions', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('nas_freights_freight_booking_expenses', function (Blueprint $table) {
            $table->id();
            $table->string('expense_no')->nullable();
            $table->string('booking_type')->nullable();
            $table->unsignedBigInteger('booking_id')->nullable();
            $table->string('booking_no')->nullable();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->string('invoice_no')->nullable();
            $table->decimal('invoice_value_usd', 14, 2)->nullable();
            $table->string('bl_no')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->date('date')->nullable();
            $table->decimal('total_expense_amount', 14, 2)->default(0);
            $table->decimal('total_approved_amount', 14, 2)->default(0);
            $table->text('remarks')->nullable();
            $table->string('status')->nullable();
            $table->unsignedBigInteger('entry_by')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_freight_booking_expense_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('freight_booking_expense_id');
            $table->unsignedBigInteger('expense_head_id')->nullable();
            $table->string('receiptable')->nullable();
            $table->decimal('expense_amount', 14, 2)->default(0);
            $table->decimal('approved_amount', 14, 2)->default(0);
            $table->date('expense_date')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('nas_freights_expense_heads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type')->nullable();
            $table->unsignedBigInteger('expense_category_id')->nullable();
            $table->decimal('amount', 14, 2)->nullable();
            $table->string('status')->default('Active');
            $table->timestamps();
        });
    }

    private function seedUserAndCompany(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('type')->default('cnf');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $user = User::create([
            'name'      => 'Super User',
            'username'  => 'super',
            'email'     => 'super@example.com',
            'password'  => bcrypt('secret'),
            'is_active' => true,
        ]);
        $user->forceFill(['is_super' => true])->save();

        $this->actingAs($user);
    }

    private function sessionWithBranch(): array
    {
        return [
            'active_company_id'        => 1,
            'active_company_slug'      => 'nas-freights',
            'active_company_name'      => 'NAS Freights',
            'active_company_type'      => 'freight',
            'nas_freights_branch_id'   => 1,
            'nas_freights_branch_name' => 'Corporate',
            'nas_freights_branch_code' => 'COR',
        ];
    }

    private function createCustomer(): int
    {
        return DB::table('nas_freights_customers')->insertGetId([
            'customer_id' => 'CUS-0001',
            'name'        => 'ABC Exports',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
    }

    private function createBooking(array $attributes = []): NasFreightsFreightExportBooking
    {
        return NasFreightsFreightExportBooking::create(array_merge([
            'export_booking_no' => NasFreightsFreightExportBooking::generateExportBookingNo(1),
            'branch_id'         => 1,
            'booking_date'      => now()->toDateString(),
            'service_type'      => 'Sea',
        ], $attributes));
    }

    /**
     * Saves Export B/L, HAWB/HBL, EXP and S.B. rows on a booking, in the given order. A row goes to
     * the next free Party Document of its type unless a Party Document number is given.
     *
     * @param  array<int, array{0: string, 1: ?string, 2: ?string, 3?: int}>  $rows  [type, number, date, Party Document no]
     */
    private function addDocuments(NasFreightsFreightExportBooking $booking, array $rows): void
    {
        foreach ($rows as $row) {
            [$type, $number, $date] = $row;
            $position = $booking->documents()->where('doc_type', $type)->count();

            $booking->documents()->create([
                'doc_type'          => $type,
                'doc_no'            => $number,
                'doc_date'          => $date,
                'party_document_no' => $row[3] ?? $position + 1,
                'sort_order'        => $position,
            ]);
        }
    }

    /**
     * Saves a Party Invoice row on a booking in the given Party Document.
     */
    private function addPartyInvoice(NasFreightsFreightExportBooking $booking, string $number, ?string $date, int $partyDocumentNo): void
    {
        $booking->partyInvoices()->create([
            'invoice_no'        => $number,
            'invoice_date'      => $date,
            'party_document_no' => $partyDocumentNo,
            'sort_order'        => $partyDocumentNo - 1,
        ]);
    }

    /**
     * One Party Document as the form posts it. Each part is [number, date]; a part left out posts
     * empty values.
     *
     * @param  array<string, array{0: ?string, 1?: ?string}>  $parts
     * @return array<string, array{no: ?string, date: ?string}>
     */
    private function partyDocument(array $parts): array
    {
        return collect(array_keys(NasFreightsFreightExportBooking::PARTY_DOCUMENT_PARTS))
            ->mapWithKeys(fn (string $part) => [$part => ['no' => $parts[$part][0] ?? '', 'date' => $parts[$part][1] ?? '']])
            ->all();
    }

    /**
     * What the rows of a booking hold, one line per Party Document: `part:number|date` joined by ", ".
     *
     * @return array<int, string>
     */
    private function partyDocumentLines(NasFreightsFreightExportBooking $booking): array
    {
        $booking = $booking->fresh(['partyInvoices', 'documents']);

        return $booking->partyDocuments()
            ->map(fn (array $parts) => collect($parts)
                ->filter(fn (array $pair) => $pair['no'] !== null || $pair['date'] !== null)
                ->map(fn (array $pair, string $part) => $part.':'.$pair['no'].'|'.$pair['date']?->toDateString())
                ->implode(', '))
            ->all();
    }

    /**
     * A valid store/update payload; $extra adds or replaces fields.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function bookingPayload(array $extra = []): array
    {
        return [
            ...$this->partyBillFields(),
            'booking_date' => '2026-08-29',
            'service_type' => 'Sea',
            'customer_id'  => DB::table('nas_freights_customers')->value('id') ?? $this->createCustomer(),
            ...$extra,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function partyBillFields(): array
    {
        return [
            'party_bill_ref_no' => 'PB-DEFAULT',
            'party_bill_date'   => '2026-08-20',
        ];
    }

    public function test_store_allows_missing_party_bill_ref_no_and_date(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), [
            'booking_date' => '2026-08-29',
            'service_type' => 'Sea',
            'customer_id'  => $this->createCustomer(),
        ])->assertSessionHasNoErrors()
            ->assertRedirect(route('nas-freights.freight-export-bookings.index'));

        $booking = NasFreightsFreightExportBooking::firstOrFail();
        $this->assertNull($booking->party_bill_ref_no);
        $this->assertNull($booking->party_bill_date);
    }

    public function test_store_treats_blank_party_bill_ref_no_and_date_as_empty(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), [
            'booking_date'      => '2026-08-29',
            'service_type'      => 'Sea',
            'customer_id'       => $this->createCustomer(),
            'party_bill_ref_no' => '   ',
            'party_bill_date'   => '',
        ])->assertSessionHasNoErrors();

        $booking = NasFreightsFreightExportBooking::firstOrFail();
        $this->assertNull($booking->party_bill_ref_no);
        $this->assertNull($booking->party_bill_date);
    }

    public function test_update_allows_clearing_party_bill_ref_no_and_date(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking([
            'party_bill_ref_no' => 'PB-OLD',
            'party_bill_date'   => '2026-08-01',
        ]);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), [
            'customer_id'       => $this->createCustomer(),
            'booking_date'      => '2026-08-29',
            'service_type'      => 'Sea',
            'party_bill_ref_no' => '',
            'party_bill_date'   => '',
        ])->assertSessionHasNoErrors();

        $booking->refresh();
        $this->assertNull($booking->party_bill_ref_no);
        $this->assertNull($booking->party_bill_date);
    }

    public function test_update_can_change_booking_no(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['export_booking_no' => 'OLD-100']);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), [
            'export_booking_no' => 'NEW-200',
            'customer_id'       => $this->createCustomer(),
            'booking_date'      => '2026-08-29',
            'service_type'      => 'Sea',
        ])->assertSessionHasNoErrors();

        $this->assertSame('NEW-200', $booking->fresh()->export_booking_no);
    }

    public function test_update_allows_keeping_own_booking_no(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['export_booking_no' => 'KEEP-1']);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), [
            'export_booking_no' => 'KEEP-1',
            'customer_id'       => $this->createCustomer(),
            'booking_date'      => '2026-08-29',
            'service_type'      => 'Sea',
        ])->assertSessionHasNoErrors();

        $this->assertSame('KEEP-1', $booking->fresh()->export_booking_no);
    }

    public function test_update_rejects_booking_no_used_by_another_booking(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->createBooking(['export_booking_no' => 'TAKEN-1']);
        $booking = $this->createBooking(['export_booking_no' => 'MINE-1']);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), [
            'export_booking_no' => 'TAKEN-1',
            'customer_id'       => $this->createCustomer(),
            'booking_date'      => '2026-08-29',
            'service_type'      => 'Sea',
        ])->assertSessionHasErrors(['export_booking_no']);

        $this->assertSame('MINE-1', $booking->fresh()->export_booking_no);
    }

    public function test_update_rejects_blank_booking_no(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['export_booking_no' => 'MINE-2']);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), [
            'export_booking_no' => '   ',
            'customer_id'       => $this->createCustomer(),
            'booking_date'      => '2026-08-29',
            'service_type'      => 'Sea',
        ])->assertSessionHasErrors(['export_booking_no']);

        $this->assertSame('MINE-2', $booking->fresh()->export_booking_no);
    }

    public function test_update_without_booking_no_field_keeps_current_number(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['export_booking_no' => 'STAY-1']);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), [
            'customer_id'  => $this->createCustomer(),
            'booking_date' => '2026-08-29',
            'service_type' => 'Sea',
        ])->assertSessionHasNoErrors();

        $this->assertSame('STAY-1', $booking->fresh()->export_booking_no);
    }

    public function test_store_requires_exchange_rate_for_foreign_currency(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), [
            ...$this->partyBillFields(),
            'booking_date' => '2026-08-29',
            'service_type' => 'Sea',
            'customer_id'  => $this->createCustomer(),
            'currency'     => 'USD',
        ])->assertSessionHasErrors(['exchange_rate' => 'The Exchange Rate field is required.']);

        $this->assertSame(0, NasFreightsFreightExportBooking::count());
    }

    public function test_store_rejects_zero_or_non_numeric_exchange_rate(): void
    {
        $this->withSession($this->sessionWithBranch());

        $customerId = $this->createCustomer();

        foreach (['0', '-5', 'abc', '1.2345'] as $rate) {
            $this->post(route('nas-freights.freight-export-bookings.store'), [
                ...$this->partyBillFields(),
                'booking_date'  => '2026-08-29',
                'service_type'  => 'Sea',
                'customer_id'   => $customerId,
                'currency'      => 'USD',
                'exchange_rate' => $rate,
            ])->assertSessionHasErrors(['exchange_rate']);
        }

        $this->assertSame(0, NasFreightsFreightExportBooking::count());
    }

    public function test_store_saves_exchange_rate_for_foreign_currency(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), [
            ...$this->partyBillFields(),
            'booking_date'  => '2026-08-29',
            'service_type'  => 'Sea',
            'customer_id'   => $this->createCustomer(),
            'currency'      => 'USD',
            'exchange_rate' => '122.5',
        ])->assertRedirect(route('nas-freights.freight-export-bookings.index'));

        $booking = NasFreightsFreightExportBooking::first();
        $this->assertSame('USD', $booking->currency);
        $this->assertSame('122.5000', $booking->exchange_rate);
    }

    public function test_store_forces_exchange_rate_to_one_for_bdt(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), [
            ...$this->partyBillFields(),
            'booking_date'  => '2026-08-29',
            'service_type'  => 'Sea',
            'customer_id'   => $this->createCustomer(),
            'currency'      => 'BDT',
            'exchange_rate' => '99',
        ])->assertRedirect(route('nas-freights.freight-export-bookings.index'));

        $this->assertSame('1.0000', NasFreightsFreightExportBooking::first()->exchange_rate);
    }

    public function test_store_without_currency_defaults_to_bdt_with_rate_one(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), [
            ...$this->partyBillFields(),
            'booking_date' => '2026-08-29',
            'service_type' => 'Sea',
            'customer_id'  => $this->createCustomer(),
        ])->assertRedirect(route('nas-freights.freight-export-bookings.index'));

        $booking = NasFreightsFreightExportBooking::first();
        $this->assertSame('BDT', $booking->currency);
        $this->assertSame('1.0000', $booking->exchange_rate);
    }

    public function test_update_changes_exchange_rate_and_resets_to_one_when_back_to_bdt(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking([
            ...$this->partyBillFields(),
            'currency'      => 'USD',
            'exchange_rate' => 120,
        ]);

        $payload = [
            ...$this->partyBillFields(),
            'customer_id'  => $this->createCustomer(),
            'booking_date' => '2026-08-29',
            'service_type' => 'Sea',
        ];

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), [
            ...$payload,
            'currency'      => 'EUR',
            'exchange_rate' => '131.25',
        ])->assertSessionHasNoErrors();

        $this->assertSame('131.2500', $booking->fresh()->exchange_rate);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), [
            ...$payload,
            'currency'      => 'BDT',
            'exchange_rate' => '131.25',
        ])->assertSessionHasNoErrors();

        $this->assertSame('1.0000', $booking->fresh()->exchange_rate);
    }

    public function test_update_requires_exchange_rate_for_foreign_currency(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking([...$this->partyBillFields(), 'exchange_rate' => 1]);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), [
            ...$this->partyBillFields(),
            'customer_id'  => $this->createCustomer(),
            'booking_date' => '2026-08-29',
            'service_type' => 'Sea',
            'currency'     => 'GBP',
        ])->assertSessionHasErrors(['exchange_rate']);

        $this->assertSame('BDT', $booking->fresh()->currency);
    }

    public function test_form_shows_exchange_rate_after_currency_and_show_page_displays_it(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking([
            ...$this->partyBillFields(),
            'currency'      => 'USD',
            'exchange_rate' => 122.5,
        ]);

        $html = $this->get(route('nas-freights.freight-export-bookings.edit', $booking->id))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="fbCurrency".*id="fbExchangeRate"[^>]*value="122\.5"[^>]*\srequired/s', $html);

        $createHtml = $this->get(route('nas-freights.freight-export-bookings.create'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="fbExchangeRate"[^>]*value="1"[^>]*\sreadonly/s', $createHtml);

        $this->get(route('nas-freights.freight-export-bookings.show', $booking->id))
            ->assertOk()
            ->assertSee('1 USD = 122.500 BDT')
            ->assertDontSee('122.5000');
    }

    public function test_bill_print_shows_party_bill_ref_and_date_in_header_not_in_shipment_table(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking([
            'party_bill_ref_no' => '122122',
            'party_bill_date'   => '2026-11-09',
        ]);
        $booking->partyInvoices()->create(['invoice_no' => '222222221', 'invoice_date' => '2026-11-09']);
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0002',
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);

        $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->assertSee('BILL REF NO: 122122', false)
            ->assertSee('DATE: 09.11.2026', false)
            ->assertDontSee('BILL REF NO: FEB-BILL-2026-0002', false)
            ->assertDontSee('DATE: 08.11.2026', false)
            ->assertDontSee('PARTY BILL REF NO')
            ->assertDontSee('PARTY BILL DATE')
            ->assertSee('INVOICE NO')
            ->assertSee('INVOICE DATE')
            ->assertDontSee('PARTY INVOICE NO')
            ->assertDontSee('PARTY INVOICE DATE');
    }

    public function test_bill_print_shows_cargo_totals_under_commodity_with_weight_in_kgs(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['commodity_description' => 'MEDICINE']);
        $booking->items()->create([
            'item_type'    => 'container',
            'quantity'     => 1,
            'package_qty'  => 12,
            'package_type' => 'Carton',
            'gross_weight' => 9800,
            'weight_unit'  => 'KG',
            'volume_cbm'   => 33.5,
        ]);
        $booking->items()->create([
            'item_type'    => 'package',
            'quantity'     => 10,
            'package_type' => 'carton',
            'gross_weight' => 1.2,
            'weight_unit'  => 'MT',
            'volume_cbm'   => 2.25,
        ]);
        $booking->items()->create([
            'item_type'    => 'package',
            'quantity'     => 5,
            'package_type' => 'Bag',
        ]);
        $booking->items()->create([
            'item_type'    => 'container',
            'quantity'     => 2,
            'package_type' => 'Crate',
        ]);
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0004',
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);

        $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->assertSeeInOrder(['COMMODITY', 'MEDICINE', 'QUANTITY', '22 CARTON', '5 BAG', '2 CRATE', 'GROSS WEIGHT', '11,000 KGS', 'CBM', '36'], false)
            ->assertDontSee('11,000.00')
            ->assertDontSee('35.750')
            ->assertDontSee('CHARGEABLE WEIGHT');
    }

    public function test_bill_print_shows_total_chargeable_weight_in_kgs_after_gross_weight(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $booking->items()->create([
            'item_type'         => 'package',
            'quantity'          => 1,
            'gross_weight'      => 100,
            'chargeable_weight' => 120.5,
            'weight_unit'       => 'KG',
            'volume_cbm'        => 1,
        ]);
        $booking->items()->create([
            'item_type'         => 'package',
            'quantity'          => 1,
            'gross_weight'      => 1,
            'chargeable_weight' => 1.2,
            'weight_unit'       => 'MT',
        ]);
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0008',
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);

        $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->assertSeeInOrder(['GROSS WEIGHT', '1,100 KGS', 'CHARGEABLE WEIGHT', '1,320.5 KGS', 'CBM'], false);
    }

    public function test_bill_print_keeps_the_unit_when_every_weighed_item_uses_the_same_unit(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $booking->items()->create([
            'item_type'         => 'package',
            'quantity'          => 1,
            'gross_weight'      => 1.2,
            'chargeable_weight' => 1.5,
            'weight_unit'       => 'MT',
        ]);
        $booking->items()->create([
            'item_type'         => 'package',
            'quantity'          => 1,
            'gross_weight'      => 2.3,
            'chargeable_weight' => 2.5,
            'weight_unit'       => 'MT',
        ]);
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0010',
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);

        $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->assertSeeInOrder(['GROSS WEIGHT', '3.5 MT', 'CHARGEABLE WEIGHT', '4 MT'], false)
            ->assertDontSee('3,500 KGS')
            ->assertDontSee('4,000 KGS');
    }

    public function test_bill_print_keeps_pounds_when_every_weighed_item_is_in_pounds(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $booking->items()->create([
            'item_type'         => 'package',
            'quantity'          => 1,
            'gross_weight'      => 100,
            'chargeable_weight' => 110,
            'weight_unit'       => 'LB',
        ]);
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0011',
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);

        $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->assertSeeInOrder(['GROSS WEIGHT', '100 LBS', 'CHARGEABLE WEIGHT', '110 LBS'], false);
    }

    public function test_bill_print_decides_the_unit_only_from_items_that_have_a_weight(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $booking->items()->create([
            'item_type'    => 'package',
            'quantity'     => 1,
            'gross_weight' => 2,
            'weight_unit'  => 'MT',
        ]);
        $booking->items()->create([
            'item_type'    => 'package',
            'quantity'     => 1,
            'weight_unit'  => 'KG',
        ]);
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0012',
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);

        $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->assertSeeInOrder(['GROSS WEIGHT', '2 MT'], false)
            ->assertDontSee('2,000 KGS');
    }

    public function test_bill_print_converts_to_kgs_when_weighed_items_use_different_units(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $booking->items()->create([
            'item_type'         => 'package',
            'quantity'          => 1,
            'gross_weight'      => 500,
            'chargeable_weight' => 600,
            'weight_unit'       => 'KG',
        ]);
        $booking->items()->create([
            'item_type'         => 'package',
            'quantity'          => 1,
            'gross_weight'      => 1,
            'chargeable_weight' => 2,
            'weight_unit'       => 'MT',
        ]);
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0013',
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);

        $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->assertSeeInOrder(['GROSS WEIGHT', '1,500 KGS', 'CHARGEABLE WEIGHT', '2,600 KGS'], false);
    }

    public function test_bill_print_hides_chargeable_weight_when_no_item_has_it(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $booking->items()->create([
            'item_type'    => 'package',
            'quantity'     => 1,
            'gross_weight' => 100,
            'weight_unit'  => 'KG',
        ]);
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0009',
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);

        $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->assertSee('GROSS WEIGHT')
            ->assertDontSee('CHARGEABLE WEIGHT');
    }

    public function test_bill_print_quantity_uses_package_qty_else_quantity_per_package_type(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $booking->items()->create(['item_type' => 'container', 'quantity' => 1, 'package_qty' => 12, 'package_type' => 'Carton']);
        $booking->items()->create(['item_type' => 'container', 'quantity' => 1, 'package_qty' => 8, 'package_type' => 'Carton']);
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0006',
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);

        $html = $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/QUANTITY<\/td>\s*<td class="sep">:<\/td>\s*<td>\s*20 CARTON\s*<\/td>/', $html);
        $this->assertStringNotContainsString('1 CARTON', $html);
    }

    public function test_bill_print_does_not_show_overseas_agent_section_under_ref_no(): void
    {
        $this->withSession($this->sessionWithBranch());

        $agentId = DB::table('nas_freights_overseas_agents')->insertGetId([
            'name'       => 'DEREK OFORI',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $booking = $this->createBooking(['export_booking_no' => 'EXP-9001', 'overseas_agent_id' => $agentId]);
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0007',
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);

        $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->assertSee('REF NO: EXP-9001', false)
            ->assertDontSee('Overseas Agent:');
    }

    public function test_bill_print_hides_cargo_totals_when_booking_has_no_cargo_items(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['commodity_description' => 'MEDICINE']);
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0005',
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);

        $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->assertSee('COMMODITY')
            ->assertDontSee('QUANTITY')
            ->assertDontSee('GROSS WEIGHT')
            ->assertDontSee('CHARGEABLE WEIGHT')
            ->assertDontSee('KGS')
            ->assertDontSee('CBM');
    }

    public function test_bill_print_falls_back_to_bill_no_and_date_when_booking_has_no_party_bill(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0003',
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);

        $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->assertSee('BILL REF NO: FEB-BILL-2026-0003', false)
            ->assertSee('DATE: 08.11.2026', false);
    }

    public function test_bill_print_address_keeps_line_breaks_and_wraps_parts_as_units_and_escapes_html(): void
    {
        $this->withSession($this->sessionWithBranch());

        $customerId = DB::table('nas_freights_customers')->insertGetId([
            'customer_id' => 'CUS-0002',
            'name'        => 'Renata PLC (Mirpur)',
            'address'     => "Plot-01, Milk Vita Road, Section-07\nMirpur, Dhaka-1216, <b>Bangladesh</b>.",
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
        $booking = $this->createBooking(['customer_id' => $customerId]);
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0013',
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);

        $html = $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(
            '<div class="to-address"><span class="addr-part">Plot-01</span>, <span class="addr-part">Milk Vita Road</span>, <span class="addr-part">Section-07</span>'
            .'<br><span class="addr-part">Mirpur</span>, <span class="addr-part">Dhaka-1216</span>, <span class="addr-part">&lt;b&gt;Bangladesh&lt;/b&gt;.</span></div>',
            $html
        );
        $this->assertStringNotContainsString('<b>Bangladesh</b>', $html);
    }

    public function test_bill_print_omits_address_block_when_party_has_no_address(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['customer_id' => $this->createCustomer()]);
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0014',
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);

        $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->assertSee('ABC Exports')
            ->assertDontSee('<div class="to-address">', false);
    }

    /**
     * @return array<int, string>
     */
    private function listedBillJobNos(): array
    {
        $column = fn (string $name) => [
            'data'       => $name,
            'name'       => $name,
            'searchable' => 'false',
            'orderable'  => 'false',
        ];

        $response = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('nas-freights.freight-export-booking-bills.index', [
                'draw'    => 1,
                'start'   => 0,
                'length'  => 15,
                'columns' => [
                    $column('DT_RowIndex'),
                    $column('booking_no'),
                ],
            ]))
            ->assertOk();

        return collect($response->json('data'))->pluck('booking_no')->sort()->values()->all();
    }

    public function test_bill_list_shows_booking_job_no_with_bill_prefix_job(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['export_booking_no' => 'NASEXP26007']);
        foreach ([
            ['bill_no' => 'FEB-BILL-2026-0020', 'bill_prefix_job' => null],
            ['bill_no' => 'FEB-BILL-2026-0021', 'bill_prefix_job' => 'JOB-5'],
        ] as $row) {
            $booking->bills()->create($row + [
                'branch_id'        => 1,
                'bill_type'        => 'Customer',
                'bill_date'        => '2026-11-08',
                'currency'         => 'BDT',
                'total_amount'     => 500,
                'total_bdt_amount' => 500,
                'status'           => 'Draft',
            ]);
        }

        $this->assertSame(['NASEXP26007', 'NASEXP26007JOB-5'], $this->listedBillJobNos());
    }

    public function test_bill_print_shows_sb_no_above_mawb_bl_no(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $this->addDocuments($booking, [['shipping_bill', 'SB-2026-0001', null], ['export_bl', 'BL-555', null]]);
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0008',
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);

        $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->assertSeeInOrder(['S.B. NO', 'SB-2026-0001', 'MAWB / B/L NO.', 'BL-555'], false)
            ->assertDontSee('INV NO');
    }

    public function test_bill_print_shows_sb_date_between_sb_no_and_mawb_bl_no(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $this->addDocuments($booking, [['shipping_bill', 'SB-2026-0002', '2026-11-05'], ['export_bl', 'BL-556', null]]);
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0011',
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);

        $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->assertSeeInOrder(['S.B. NO', 'SB-2026-0002', 'S.B. DATE', '05.11.2026', 'MAWB / B/L NO.', 'BL-556'], false);
    }

    public function test_bill_print_hides_sb_date_row_when_sb_date_missing(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $this->addDocuments($booking, [['shipping_bill', 'SB-2026-0003', null], ['export_bl', 'BL-557', null]]);
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0012',
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);

        $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->assertSee('S.B. NO', false)
            ->assertDontSee('S.B. DATE', false);
    }

    public function test_bill_print_labels_footer_ref_as_job_ref_no_with_booking_job_no(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['export_booking_no' => 'NASEXP26007']);
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0009',
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);

        $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->assertSee('JOB REF NO: NASEXP26007', false);
    }

    public function test_bill_print_appends_bill_prefix_ref_and_job_to_booking_values(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking([
            'export_booking_no' => 'NASEXP26007',
            'party_bill_ref_no' => '122122',
        ]);
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0010',
            'bill_type'        => 'Customer',
            'bill_prefix_ref'  => 'PB-77',
            'bill_prefix_job'  => 'JOB-5',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);

        $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->assertSee('BILL REF NO: 122122PB-77', false)
            ->assertSee('JOB REF NO: NASEXP26007JOB-5', false);
    }

    public function test_bill_print_prefix_ref_and_job_apply_independently(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking([
            'export_booking_no' => 'NASEXP26007',
            'party_bill_ref_no' => '122122',
        ]);
        $onlyJob = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0011',
            'bill_type'        => 'Customer',
            'bill_prefix_job'  => 'JOB-5',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);
        $onlyRef = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0012',
            'bill_type'        => 'Customer',
            'bill_prefix_ref'  => 'PB-77',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);

        $this->get(route('nas-freights.freight-export-booking-bills.print', $onlyJob->id))
            ->assertOk()
            ->assertSee('BILL REF NO: 122122</span>', false)
            ->assertSee('JOB REF NO: NASEXP26007JOB-5</span>', false);

        $this->get(route('nas-freights.freight-export-booking-bills.print', $onlyRef->id))
            ->assertOk()
            ->assertSee('BILL REF NO: 122122PB-77</span>', false)
            ->assertSee('JOB REF NO: NASEXP26007</span>', false);
    }

    public function test_create_and_edit_pages_party_bill_fields_are_optional_and_booking_no_is_editable(): void
    {
        $this->withSession($this->sessionWithBranch());
        $booking = $this->createBooking([
            'export_booking_no' => 'EDIT-ME-1',
            'party_bill_ref_no' => 'PB-OLD',
            'party_bill_date'   => '2026-08-01',
        ]);

        foreach ([
            route('nas-freights.freight-export-bookings.create'),
            route('nas-freights.freight-export-bookings.edit', $booking->id),
        ] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertMatchesRegularExpression('/for="fbPartyBillRefNo">Party Bill Ref No<\/label>/', $html);
            $this->assertMatchesRegularExpression('/for="fbPartyBillRefDate">Party Bill Ref Date<\/label>/', $html);
            $this->assertDoesNotMatchRegularExpression('/id="fbPartyBillRefNo"[^>]*\srequired/', $html);
            $this->assertDoesNotMatchRegularExpression('/id="fbPartyBillRefDate"[^>]*\srequired/', $html);
        }

        $editHtml = $this->get(route('nas-freights.freight-export-bookings.edit', $booking->id))->getContent();
        $this->assertMatchesRegularExpression('/id="fbBookingNo"[^>]*value="EDIT-ME-1"[^>]*\srequired/s', $editHtml);

        $createHtml = $this->get(route('nas-freights.freight-export-bookings.create'))->getContent();
        $this->assertDoesNotMatchRegularExpression('/id="fbBookingNo"[^>]*\srequired/s', $createHtml);
        $this->assertMatchesRegularExpression('/id="fbBookingNo" name="export_booking_no"/', $editHtml);
        $this->assertDoesNotMatchRegularExpression('/id="fbBookingNo"[^>]*\sreadonly/s', $editHtml);
    }

    public function test_store_creates_export_booking_with_bl_and_booking_note(): void
    {
        $this->withSession($this->sessionWithBranch());
        $this->addPort(LookupTypeEnum::EXPORT_POL, 'Chittagong');
        $this->addPort(LookupTypeEnum::EXPORT_POD, 'Hamburg');

        $response = $this->post(route('nas-freights.freight-export-bookings.store'), [
            'booking_date'       => '2026-08-29',
            'service_type'       => 'Sea',
            'customer_id'        => $this->createCustomer(),
            'party_bill_ref_no'  => 'PB-0001',
            'party_bill_date'    => '2026-08-20',
            'party_documents'    => [$this->partyDocument([
                'party_invoice' => ['PI-0001', '2026-08-22'],
                'export_bl'     => ['CHT-456', ''],
            ])],
            'pol'                => 'Chittagong',
            'pod'                => 'Hamburg',
            'booking_note_no'    => 'BN-7788',
            'etd'                => '2026-09-05',
            'eta'                => '2026-09-25',
            'status'             => 'Confirmed',
            'items'              => [[
                'item_type'         => 'container',
                'container_size'    => '40HC',
                'container_no'      => 'MAEU9988776',
                'seal_no'           => 'SEAL5544',
                'quantity'          => 1,
                'gross_weight'      => 9800,
                'weight_unit'       => 'KG',
                'country_of_origin' => 'BD',
            ]],
        ]);

        $response->assertRedirect(route('nas-freights.freight-export-bookings.index'));

        $booking = NasFreightsFreightExportBooking::first();
        $this->assertNotNull($booking);
        $this->assertStringStartsWith('NF_EX', $booking->export_booking_no);
        $this->assertSame('CHT-456', $booking->documentNumbers('export_bl'));
        $this->assertSame('BN-7788', $booking->booking_note_no);
        $this->assertSame('Confirmed', $booking->status);
        $this->assertSame(1, $booking->branch_id);
        $this->assertSame('PB-0001', $booking->party_bill_ref_no);
        $this->assertSame('2026-08-20', $booking->party_bill_date->toDateString());
        $this->assertSame(1, $booking->partyInvoices()->count());
        $this->assertSame('PI-0001', $booking->partyInvoices()->first()->invoice_no);
        $this->assertSame('2026-08-22', $booking->partyInvoices()->first()->invoice_date->toDateString());
        $this->assertSame(1, $booking->items()->count());
        $this->assertSame('MAEU9988776', $booking->items()->first()->container_no);
        $this->assertSame('SEAL5544', $booking->items()->first()->seal_no);
        $this->assertSame('BD', $booking->items()->first()->country_of_origin);
    }

    /**
     * @return array<int, string>
     */
    private function listedBookingNos(string $direction): array
    {
        $column = fn (string $name, bool $orderable) => [
            'data'       => $name,
            'name'       => $name,
            'searchable' => 'false',
            'orderable'  => $orderable ? 'true' : 'false',
        ];

        $response = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('nas-freights.freight-export-bookings.index', [
                'draw'    => 1,
                'start'   => 0,
                'length'  => 15,
                'columns' => [
                    $column('DT_RowIndex', false),
                    $column('action', false),
                    $column('export_booking_no', true),
                ],
                'order' => [['column' => 2, 'dir' => $direction]],
            ]))
            ->assertOk();

        return collect($response->json('data'))->pluck('export_booking_no')->all();
    }

    public function test_index_orders_by_job_number_numerically_with_mixed_formats(): void
    {
        $this->withSession($this->sessionWithBranch());

        $descending = [
            'NF_EXDHK-2027-800001',
            'NF_EXCTG-2026-800380',
            'NF_EXDHK-2026-800379_PJ',
            'NF_EXDHK-2026-800379',
            'NASEXP261000',
            'NASEXP26101_PJ1',
            'NASEXP26101_PJ',
            'NASEXP26101',
            'NAS EXP26017',
            'NASEXP26010',
            'NASEXP26009',
            'NAS/TB/RENATA/06/2026',
            'FEB-20260914-0001',
            '1122233',
        ];

        foreach (collect($descending)->shuffle()->all() as $no) {
            $this->createBooking(['export_booking_no' => $no]);
        }

        $this->assertSame($descending, $this->listedBookingNos('desc'));
        $this->assertSame(array_reverse($descending), $this->listedBookingNos('asc'));
    }

    public function test_store_uses_manual_booking_no_when_provided(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), [
            ...$this->partyBillFields(),
            'export_booking_no' => 'MANUAL-001',
            'booking_date'      => '2026-08-29',
            'service_type'      => 'Sea',
            'customer_id'       => $this->createCustomer(),
        ])->assertRedirect(route('nas-freights.freight-export-bookings.index'));

        $this->assertSame('MANUAL-001', NasFreightsFreightExportBooking::first()->export_booking_no);
    }

    public function test_store_auto_generates_booking_no_when_blank(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), [
            ...$this->partyBillFields(),
            'export_booking_no' => '',
            'booking_date'      => '2026-08-29',
            'service_type'      => 'Sea',
            'customer_id'       => $this->createCustomer(),
        ])->assertRedirect(route('nas-freights.freight-export-bookings.index'))
            ->assertSessionHas('success', 'Freight Export Booking/Job NF_EXXX-'.now()->year.'-800001 created successfully.');

        $this->assertSame('NF_EXXX-'.now()->year.'-800001', NasFreightsFreightExportBooking::first()->export_booking_no);
    }

    public function test_booking_no_continues_after_the_older_nasexp_series(): void
    {
        $this->createBranch(1, 'DK', 'DHK');
        $year = now()->format('Y');
        $short = now()->format('y');

        $this->assertSame("NF_EXDHK-{$year}-800001", NasFreightsFreightExportBooking::generateExportBookingNo(1));

        // Last year's numbers and other formats do not count.
        $this->createBooking(['export_booking_no' => 'NF_EXDHK-'.($year - 1).'-800900']);
        $this->createBooking(['export_booking_no' => 'NASEXP'.($short - 1).'500']);
        $this->createBooking(['export_booking_no' => 'NAS/TB/RENATA/06/'.$year]);
        $this->createBooking(['export_booking_no' => "NASEXP{$short}378"]);

        $this->assertSame("NF_EXDHK-{$year}-800379", NasFreightsFreightExportBooking::generateExportBookingNo(1));

        $this->createBooking(['export_booking_no' => "NASEXP{$short}380_PJ1"]);

        $this->assertSame("NF_EXDHK-{$year}-800381", NasFreightsFreightExportBooking::generateExportBookingNo(1));

        $this->createBooking(['export_booking_no' => "NF_EXDHK-{$year}-800500_PJ"]);

        $this->assertSame("NF_EXDHK-{$year}-800501", NasFreightsFreightExportBooking::generateExportBookingNo(1));
    }

    public function test_each_branch_has_its_own_booking_no_series(): void
    {
        $this->createBranch(1, 'DK', 'DHK');
        $this->createBranch(2, 'CTG', null);
        $year = now()->format('Y');
        $this->createBooking(['export_booking_no' => 'NASEXP'.now()->format('y').'378']);
        $this->createBooking(['export_booking_no' => "NF_EXDHK-{$year}-800379"]);

        $this->assertSame("NF_EXCTG-{$year}-800001", NasFreightsFreightExportBooking::generateExportBookingNo(2));
    }

    public function test_create_page_previews_the_next_booking_no_without_sending_it(): void
    {
        $this->createBranch(1, 'DK', 'DHK');
        $this->withSession($this->sessionWithBranch());
        $next = 'NF_EXDHK-'.now()->year.'-800001';

        $html = $this->get(route('nas-freights.freight-export-bookings.create'))->assertOk()->getContent();

        preg_match('/<input[^>]*id="fbBookingNo"[^>]*>/s', $html, $input);
        $this->assertStringContainsString('value="'.$next.'"', $input[0]);
        $this->assertMatchesRegularExpression('/\sreadonly/', $input[0]);
        $this->assertStringNotContainsString('name=', $input[0]);
        $this->assertStringContainsString('id="fbBookingNoMode"', $html);
    }

    public function test_head_office_migration_sets_dhk_only_on_the_dk_branch(): void
    {
        $this->createBranch(1, 'DK', null);
        $this->createBranch(2, 'CTG', null);

        (require database_path('migrations/2026_12_30_170946_set_nas_freights_head_office_export_job_code.php'))->up();

        $this->assertSame(
            ['DHK', null],
            DB::table('nas_freights_branches')->orderBy('id')->pluck('export_job_code')->all(),
        );
    }

    private function createBranch(int $id, string $code, ?string $exportJobCode): void
    {
        DB::table('nas_freights_branches')->insert([
            'id' => $id, 'name' => $code, 'code' => $code, 'export_job_code' => $exportJobCode,
        ]);
    }

    public function test_store_rejects_duplicate_manual_booking_no(): void
    {
        $this->withSession($this->sessionWithBranch());
        $this->createBooking(['export_booking_no' => 'DUP-1']);

        $this->post(route('nas-freights.freight-export-bookings.store'), [
            ...$this->partyBillFields(),
            'export_booking_no' => 'DUP-1',
            'booking_date'      => '2026-08-29',
            'service_type'      => 'Sea',
            'customer_id'       => $this->createCustomer(),
        ])->assertSessionHasErrors('export_booking_no');
    }

    public function test_store_saves_multiple_hs_codes_trimmed_and_deduplicated(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), [
            ...$this->partyBillFields(),
            'booking_date' => '2026-08-29',
            'service_type' => 'Sea',
            'customer_id'  => $this->createCustomer(),
            'hs_codes'     => ['  6109.10 ', '', '6109.10', '4203.21'],
        ])->assertRedirect(route('nas-freights.freight-export-bookings.index'));

        $this->assertSame(['6109.10', '4203.21'], NasFreightsFreightExportBooking::first()->hs_codes);
    }

    public function test_store_saves_null_hs_codes_when_all_inputs_blank(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), [
            ...$this->partyBillFields(),
            'booking_date' => '2026-08-29',
            'service_type' => 'Sea',
            'customer_id'  => $this->createCustomer(),
            'hs_codes'     => ['', '  '],
        ])->assertRedirect(route('nas-freights.freight-export-bookings.index'));

        $this->assertNull(NasFreightsFreightExportBooking::first()->hs_codes);
    }

    public function test_store_ignores_item_level_hs_code_and_commodity(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), [
            ...$this->partyBillFields(),
            'booking_date' => '2026-08-29',
            'service_type' => 'Sea',
            'customer_id'  => $this->createCustomer(),
            'items'        => [[
                'item_type' => 'package',
                'hs_code'   => '610910',
                'commodity' => 'GARMENTS',
                'quantity'  => 2,
            ]],
        ])->assertRedirect(route('nas-freights.freight-export-bookings.index'));

        $item = NasFreightsFreightExportBooking::first()->items()->first();
        $this->assertNull($item->hs_code);
        $this->assertNull($item->commodity);
    }

    public function test_store_rejects_invalid_party_dates_and_hs_codes(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), [
            ...$this->partyBillFields(),
            'booking_date'       => '2026-08-29',
            'service_type'       => 'Sea',
            'customer_id'        => $this->createCustomer(),
            'party_bill_date'    => 'not-a-date',
            'party_documents'    => [$this->partyDocument(['party_invoice' => ['PI-1', 'also-bad']])],
            'hs_codes'           => [str_repeat('9', 51)],
        ])->assertSessionHasErrors(['party_bill_date', 'party_documents.0.party_invoice.date', 'hs_codes.0']);

        $this->assertSame(0, NasFreightsFreightExportBooking::count());
    }

    public function test_export_booking_numbers_increment(): void
    {
        $first = NasFreightsFreightExportBooking::create([
            'export_booking_no' => NasFreightsFreightExportBooking::generateExportBookingNo(1),
            'branch_id'         => 1,
            'booking_date'      => now()->toDateString(),
            'service_type'      => 'Sea',
        ]);
        $second = NasFreightsFreightExportBooking::create([
            'export_booking_no' => NasFreightsFreightExportBooking::generateExportBookingNo(1),
            'branch_id'         => 1,
            'booking_date'      => now()->toDateString(),
            'service_type'      => 'Sea',
        ]);

        $this->assertNotSame($first->export_booking_no, $second->export_booking_no);
        $this->assertStringStartsWith('NF_EX', $second->export_booking_no);
    }

    public function test_update_modifies_export_booking_and_rewrites_items(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking([
            'booking_note_no' => 'OLD-BN',
            'hs_codes'        => ['1111.11'],
        ]);
        $booking->partyInvoices()->create(['invoice_no' => 'OLD-PI']);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), [
            ...$this->partyBillFields(),
            'customer_id'        => $this->createCustomer(),
            'booking_date'       => '2026-08-29',
            'service_type'       => 'Sea',
            'booking_note_no'    => 'NEW-BN',
            'party_documents'    => [$this->partyDocument(['party_invoice' => ['NEW-PI', '2026-09-01']])],
            'hs_codes'           => ['2222.22', '3333.33'],
            'items'              => [[
                'item_type'    => 'package',
                'package_type' => 'Carton',
                'quantity'     => 8,
            ]],
        ])->assertRedirect();

        $booking = $booking->fresh();
        $this->assertSame('NEW-BN', $booking->booking_note_no);
        $this->assertSame(['NEW-PI'], $booking->partyInvoices()->pluck('invoice_no')->all());
        $this->assertSame('2026-09-01', $booking->partyInvoices()->first()->invoice_date->toDateString());
        $this->assertSame(['2222.22', '3333.33'], $booking->hs_codes);
        $this->assertSame(1, $booking->items()->count());
        $this->assertSame('Carton', $booking->items()->first()->package_type);
    }

    public function test_update_keeps_hs_codes_when_the_form_does_not_send_them(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['hs_codes' => ['1111.11']]);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), [
            ...$this->partyBillFields(),
            'customer_id'  => $this->createCustomer(),
            'booking_date' => '2026-08-29',
            'service_type' => 'Sea',
        ])->assertRedirect();

        $this->assertSame(['1111.11'], $booking->fresh()->hs_codes);
    }

    public function test_edit_page_shows_party_dates_and_no_hs_code_input(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking([
            'party_bill_ref_no' => 'PB-0001',
            'party_bill_date'   => '2026-08-20',
            'hs_codes'          => ['6109.10', '4203.21'],
        ]);
        $this->addPartyInvoice($booking, 'PI-0001', '2026-08-22', 1);
        $this->addPartyInvoice($booking, 'PI-0002', '2026-08-23', 2);

        $response = $this->get(route('nas-freights.freight-export-bookings.edit', $booking->id));

        $response->assertOk()
            ->assertSeeInOrder(['Party Bill Ref No', 'Party Bill Ref Date'])
            ->assertSee('value="2026-08-20"', false)
            ->assertSee('id="partyDocumentList"', false)
            ->assertSee('name="party_documents[0][party_invoice][no]"', false)
            ->assertSee('value="PI-0001"', false)
            ->assertSee('value="2026-08-22"', false)
            ->assertSee('name="party_documents[1][party_invoice][no]"', false)
            ->assertSee('value="PI-0002"', false)
            ->assertSee('value="2026-08-23"', false)
            ->assertDontSee('HS Code')
            ->assertDontSee('Add More')
            ->assertDontSee('name="hs_codes[]"', false)
            ->assertDontSee('[hs_code]', false)
            ->assertDontSee('[commodity]', false);
    }

    public function test_store_saves_package_qty_and_unit_for_container_rows(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), [
            ...$this->partyBillFields(),
            'booking_date' => '2026-08-29',
            'service_type' => 'Sea',
            'customer_id'  => $this->createCustomer(),
            'items'        => [[
                'item_type'      => 'container',
                'container_size' => '40GP',
                'container_no'   => 'MAEU9988776',
                'quantity'       => 1,
                'package_qty'    => 500,
                'package_unit'   => 'Carton',
            ]],
        ])->assertRedirect(route('nas-freights.freight-export-bookings.index'));

        $item = NasFreightsFreightExportBooking::first()->items()->first();
        $this->assertSame('40GP', $item->container_size);
        $this->assertSame(1, $item->quantity);
        $this->assertSame(500, $item->package_qty);
        $this->assertSame('Carton', $item->package_type);
    }

    public function test_store_ignores_package_qty_for_package_rows_and_keeps_package_type(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), [
            ...$this->partyBillFields(),
            'booking_date' => '2026-08-29',
            'service_type' => 'Sea',
            'customer_id'  => $this->createCustomer(),
            'items'        => [[
                'item_type'    => 'package',
                'package_type' => 'Pallet',
                'quantity'     => 12,
                'package_qty'  => 999,
                'package_unit' => 'Carton',
            ]],
        ])->assertRedirect(route('nas-freights.freight-export-bookings.index'));

        $item = NasFreightsFreightExportBooking::first()->items()->first();
        $this->assertSame('Pallet', $item->package_type);
        $this->assertSame(12, $item->quantity);
        $this->assertNull($item->package_qty);
    }

    public function test_store_allows_container_row_without_package_qty(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), [
            ...$this->partyBillFields(),
            'booking_date' => '2026-08-29',
            'service_type' => 'Sea',
            'customer_id'  => $this->createCustomer(),
            'items'        => [[
                'item_type'      => 'container',
                'container_size' => '20GP',
                'quantity'       => 1,
                'package_qty'    => '',
                'package_unit'   => '',
            ]],
        ])->assertRedirect(route('nas-freights.freight-export-bookings.index'));

        $item = NasFreightsFreightExportBooking::first()->items()->first();
        $this->assertNull($item->package_qty);
        $this->assertNull($item->package_type);
    }

    public function test_store_rejects_invalid_package_qty(): void
    {
        $this->withSession($this->sessionWithBranch());

        $customerId = $this->createCustomer();

        foreach ([0, -5, 'abc', 1.5] as $bad) {
            $this->post(route('nas-freights.freight-export-bookings.store'), [
                ...$this->partyBillFields(),
                'booking_date' => '2026-08-29',
                'service_type' => 'Sea',
                'customer_id'  => $customerId,
                'items'        => [['item_type' => 'container', 'package_qty' => $bad]],
            ])->assertSessionHasErrors('items.0.package_qty');
        }

        $this->assertSame(0, NasFreightsFreightExportBooking::count());
    }

    public function test_update_rewrites_package_qty_and_unit(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $booking->items()->create(['item_type' => 'container', 'package_qty' => 100, 'package_type' => 'Box']);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), [
            ...$this->partyBillFields(),
            'customer_id'  => $this->createCustomer(),
            'booking_date' => '2026-08-29',
            'service_type' => 'Sea',
            'items'        => [[
                'item_type'    => 'container',
                'package_qty'  => 250,
                'package_unit' => 'Carton',
            ]],
        ])->assertRedirect();

        $item = $booking->items()->first();
        $this->assertSame(250, $item->package_qty);
        $this->assertSame('Carton', $item->package_type);
    }

    public function test_edit_page_prefills_package_qty_and_unit_and_renders_columns(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $booking->items()->create([
            'item_type'      => 'container',
            'container_size' => '40GP',
            'package_qty'    => 500,
            'package_type'   => 'Carton',
        ]);

        $this->get(route('nas-freights.freight-export-bookings.edit', $booking->id))
            ->assertOk()
            ->assertSeeInOrder(['Container Size / Pkg', 'Pkg Qty', 'Pkg Unit', 'Container No'])
            ->assertSee('name="items[0][package_qty]"', false)
            ->assertSee('name="items[0][package_unit]"', false)
            ->assertSee('"package_qty":500', false)
            ->assertSee('"package_unit":"Carton"', false)
            ->assertSee('"package_type":null', false);
    }

    public function test_show_page_displays_package_qty_and_unit_for_container_rows(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $booking->items()->create([
            'item_type'      => 'container',
            'container_size' => '40GP',
            'package_qty'    => 1500,
            'package_type'   => 'Carton',
        ]);
        $booking->items()->create(['item_type' => 'package', 'package_type' => 'Pallet', 'quantity' => 4]);

        $this->get(route('nas-freights.freight-export-bookings.show', $booking->id))
            ->assertOk()
            ->assertSeeInOrder(['Pkg Qty', 'Pkg Unit', '1,500', 'Carton'])
            ->assertDontSee('Pkg Qty / Unit');
    }

    public function test_edit_page_shows_update_button_above_bills_expense_and_transport(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['transport_amount' => 5000]);

        DB::table('nas_freights_freight_export_booking_transport_items')->insert([
            'export_booking_id' => $booking->id,
            'cover_van_no'      => 'DHK-METRO-1234',
            'amount'            => 5000,
            'created_at'        => now(),
            'updated_at'        => now(),
        ]);

        $headId = DB::table('nas_freights_expense_heads')->insertGetId([
            'name' => 'Port Handling', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $expenseId = DB::table('nas_freights_freight_booking_expenses')->insertGetId([
            'booking_type'         => 'export', 'booking_id' => $booking->id,
            'total_expense_amount' => 1200, 'total_approved_amount' => 1000,
            'created_at'           => now(), 'updated_at' => now(),
        ]);
        DB::table('nas_freights_freight_booking_expense_items')->insert([
            'freight_booking_expense_id' => $expenseId, 'expense_head_id' => $headId,
            'receiptable'                => 'Yes', 'expense_amount' => 1200, 'approved_amount' => 1000,
            'created_at'                 => now(), 'updated_at' => now(),
        ]);

        $response = $this->get(route('nas-freights.freight-export-bookings.edit', $booking->id))
            ->assertOk()
            ->assertSeeInOrder([
                'Cancel', 'fa fa-save me-1"></i> Update', '</form>',
                'Bills', 'Expense Details', 'Port Handling',
                'Cover Van / Transport Details', 'DHK-METRO-1234',
            ], false);

        $html = $response->getContent();
        $formEnd = strpos($html, '</form>', strpos($html, 'name="booking_date"'));
        $this->assertLessThan($formEnd, strpos($html, 'fa fa-save me-1"></i> Update'));
        $this->assertGreaterThan($formEnd, strpos($html, 'Expense Details'));
        $this->assertGreaterThan($formEnd, strpos($html, 'Cover Van / Transport Details'));
        $this->assertGreaterThan($formEnd, strpos($html, 'id="bookingBillsSection"'));
    }

    public function test_edit_page_says_no_bill_created_when_booking_has_no_bills(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();

        $this->get(route('nas-freights.freight-export-bookings.edit', $booking->id))
            ->assertOk()
            ->assertSee('No bill created yet')
            ->assertSee('Create Bill')
            ->assertSee(route('nas-freights.freight-export-booking-bills.create', ['booking_id' => $booking->id]), false)
            ->assertDontSee('bills created');
    }

    public function test_edit_page_lists_existing_bill_and_marks_missing_type_not_created(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0001',
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-09-10',
            'currency'         => 'USD',
            'exchange_rate'    => 120,
            'total_amount'     => 100,
            'total_bdt_amount' => 12000,
            'status'           => 'Confirmed',
        ]);

        $this->get(route('nas-freights.freight-export-bookings.edit', $booking->id))
            ->assertOk()
            ->assertSee('1 bill created')
            ->assertDontSee('No bill created yet')
            ->assertSee('FEB-BILL-2026-0001')
            ->assertSee('10 Sep 2026')
            ->assertSee('12,000.00')
            ->assertSee('100.00 USD')
            ->assertSee('Confirmed')
            ->assertSee('Not created')
            ->assertSee(route('nas-freights.freight-export-booking-bills.show', $bill->id), false)
            ->assertSee(route('nas-freights.freight-export-booking-bills.print', $bill->id), false)
            ->assertSee(route('nas-freights.freight-export-booking-bills.edit', $bill->id), false)
            ->assertSee('Create Bill');
    }

    public function test_booking_pages_label_the_shipping_bill_part_as_sb(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $this->addDocuments($booking, [['shipping_bill', 'SB-2026-0001', '2026-09-03']]);

        foreach ([
            route('nas-freights.freight-export-bookings.create'),
            route('nas-freights.freight-export-bookings.edit', $booking->id),
        ] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertStringContainsString('<label class="pd-row-label" for="pd0ShippingBillNo">S.B.</label>', $html);
            $this->assertStringContainsString('aria-label="S.B. Date, Party Document 1"', $html);
            $this->assertStringNotContainsString('>Invoice No</', $html);
            $this->assertStringNotContainsString('>Invoice Date</', $html);
        }

        $this->get(route('nas-freights.freight-export-bookings.show', $booking->id))
            ->assertOk()
            ->assertSee('S.B.')
            ->assertSee('SB-2026-0001')
            ->assertSee('03 Sep 2026')
            ->assertDontSee('<div class="info-label">Invoice No</div>', false)
            ->assertDontSee('<div class="info-label">Invoice Date</div>', false);
    }

    public function test_store_reports_invalid_sb_date_with_sb_label(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload([
            'party_documents' => [$this->partyDocument(['shipping_bill' => ['SB-1', 'nope']])],
        ]))->assertSessionHasErrors(['party_documents.0.shipping_bill.date' => 'The Party Document 1 S.B. Date field must be a valid date.']);
    }

    public function test_edit_page_keeps_create_bill_when_both_bill_types_exist(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        foreach (['Customer' => 'FEB-BILL-2026-0001', 'Overseas Agent' => 'FEB-BILL-2026-0002'] as $type => $no) {
            $booking->bills()->create([
                'bill_no'  => $no, 'bill_type' => $type, 'bill_date' => '2026-09-10',
                'currency' => 'BDT', 'total_amount' => 500, 'total_bdt_amount' => 500, 'status' => 'Draft',
            ]);
        }

        $this->get(route('nas-freights.freight-export-bookings.edit', $booking->id))
            ->assertOk()
            ->assertSee('2 bills created')
            ->assertSee('FEB-BILL-2026-0001')
            ->assertSee('FEB-BILL-2026-0002')
            ->assertDontSee('Not created')
            ->assertSee('Create Bill');
    }

    public function test_edit_and_show_pages_total_the_bdt_amount_of_every_bill(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $booking->bills()->create([
            'bill_no'    => 'FEB-BILL-2026-0001', 'bill_type' => 'Customer', 'bill_date' => '2026-09-10',
            'currency'   => 'USD', 'exchange_rate' => 120, 'total_amount' => 1000, 'total_bdt_amount' => 120000, 'status' => 'Draft',
            'vat_amount' => 150, 'vat_amount_bdt' => 18000,
        ]);
        $booking->bills()->create([
            'bill_no'  => 'FEB-BILL-2026-0002', 'bill_type' => 'Customer', 'bill_date' => '2026-09-11',
            'currency' => 'BDT', 'total_amount' => 40000.50, 'total_bdt_amount' => 40000.50, 'status' => 'Confirmed',
        ]);
        $booking->bills()->create([
            'bill_no'  => 'FEB-BILL-2026-0003', 'bill_type' => 'Overseas Agent', 'bill_date' => '2026-09-12',
            'currency' => 'BDT', 'total_amount' => 1000.25, 'total_bdt_amount' => 1000.25, 'status' => 'Draft',
        ]);

        foreach ([
            route('nas-freights.freight-export-bookings.edit', $booking->id),
            route('nas-freights.freight-export-bookings.show', $booking->id),
        ] as $url) {
            $html = $this->get($url)->assertOk()->assertSee('3 bills created')->getContent();

            $start = strpos($html, 'id="bookingBillsTotalRow"');
            $this->assertNotFalse($start);
            $this->assertGreaterThan(strpos($html, 'FEB-BILL-2026-0003'), $start);

            $row = substr($html, $start, strpos($html, '</tr>', $start) - $start);
            $this->assertStringContainsString('>179,000.75<', $row);
            $this->assertStringContainsString('data-label="Total incl. VAT (BDT)"', $row);
            $this->assertStringContainsString('138,000.00', $html);
            $this->assertStringContainsString('1,150.00 USD', $html);
            $this->assertStringContainsString('VAT 18,000.00', $html);
        }
    }

    public function test_edit_and_show_pages_total_a_single_bill(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $booking->bills()->create([
            'bill_no'  => 'FEB-BILL-2026-0001', 'bill_type' => 'Customer', 'bill_date' => '2026-09-10',
            'currency' => 'BDT', 'total_amount' => 500, 'total_bdt_amount' => 500, 'status' => 'Draft',
        ]);

        foreach ([
            route('nas-freights.freight-export-bookings.edit', $booking->id),
            route('nas-freights.freight-export-bookings.show', $booking->id),
        ] as $url) {
            $this->get($url)->assertOk()->assertSee('id="bookingBillsTotalRow"', false);
        }
    }

    public function test_edit_and_show_pages_have_no_bill_total_row_without_bills(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();

        foreach ([
            route('nas-freights.freight-export-bookings.edit', $booking->id),
            route('nas-freights.freight-export-bookings.show', $booking->id),
        ] as $url) {
            $this->get($url)->assertOk()->assertDontSee('id="bookingBillsTotalRow"', false);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function multipleCustomerBillRows(): array
    {
        $row = fn (string $no, string $type, string $date, float $amount, array $extra = []) => array_merge([
            'bill_no'  => $no, 'bill_type' => $type, 'bill_date' => $date,
            'currency' => 'BDT', 'total_amount' => $amount, 'total_bdt_amount' => $amount, 'status' => 'Draft',
        ], $extra);

        return [
            $row('FEB-BILL-2026-0001', 'Customer', '2026-09-10', 500),
            $row('FEB-BILL-2026-0002', 'Customer', '2026-09-11', 750, ['bill_prefix_ref' => 'PB-77', 'bill_prefix_job' => 'EXP-0005']),
            $row('FEB-BILL-2026-0003', 'Customer', '2026-09-12', 900, ['bill_prefix_ref' => 'PB-88']),
            $row('FEB-BILL-2026-0004', 'Overseas Agent', '2026-09-13', 300),
        ];
    }

    public function test_edit_and_show_pages_list_every_customer_bill_of_a_booking(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $ids = [];
        foreach ($this->multipleCustomerBillRows() as $attributes) {
            $ids[] = $booking->bills()->create($attributes)->id;
        }

        foreach (['edit', 'show'] as $page) {
            $response = $this->get(route('nas-freights.freight-export-bookings.'.$page, $booking->id))
                ->assertOk()
                ->assertSee('4 bills created')
                ->assertDontSee('Not created')
                ->assertSee('Create Bill')
                ->assertSeeInOrder([
                    'FEB-BILL-2026-0001', 'FEB-BILL-2026-0002', 'FEB-BILL-2026-0003', 'FEB-BILL-2026-0004',
                ])
                ->assertSee('Bill Ref: PB-77 · Job No: EXP-0005')
                ->assertSee('Bill Ref: PB-88')
                ->assertSee('500.00')
                ->assertSee('750.00')
                ->assertSee('900.00');

            foreach ($ids as $id) {
                $response->assertSee(route('nas-freights.freight-export-booking-bills.show', $id), false)
                    ->assertSee(route('nas-freights.freight-export-booking-bills.print', $id), false)
                    ->assertSee(route('nas-freights.freight-export-booking-bills.edit', $id), false);
            }
        }
    }

    public function test_pages_marks_missing_customer_type_not_created_when_only_agent_bill_exists(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $booking->bills()->create([
            'bill_no'  => 'FEB-BILL-2026-0009', 'bill_type' => 'Overseas Agent', 'bill_date' => '2026-09-10',
            'currency' => 'USD', 'total_amount' => 10, 'total_bdt_amount' => 1200, 'status' => 'Draft',
        ]);

        $this->get(route('nas-freights.freight-export-bookings.edit', $booking->id))
            ->assertOk()
            ->assertSee('1 bill created')
            ->assertDontSee('1 bills created')
            ->assertSee('Not created')
            ->assertSee('FEB-BILL-2026-0009');
    }

    public function test_create_page_does_not_show_bills_expense_or_transport_sections(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->get(route('nas-freights.freight-export-bookings.create'))
            ->assertOk()
            ->assertDontSee('id="bookingBillsSection"', false)
            ->assertDontSee('Expense Details')
            ->assertDontSee('Cover Van / Transport Details');
    }

    public function test_pages_use_booking_job_wording(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['booking_note_no' => 'BN-1']);

        $this->get(route('nas-freights.freight-export-bookings.index'))
            ->assertOk()
            ->assertSee('Freight Export Booking/Jobs')
            ->assertSee('New Booking/Job')
            ->assertSee('Booking/Job No');

        $this->get(route('nas-freights.freight-export-bookings.create'))
            ->assertOk()
            ->assertSee('Freight Export Booking/Job Entry')
            ->assertSee('Booking/Job Information')
            ->assertSee('Booking/Job No')
            ->assertSee('Booking/Job Date')
            ->assertSee('Booking Note No');

        $this->get(route('nas-freights.freight-export-bookings.show', $booking->id))
            ->assertOk()
            ->assertSee('Freight Export Booking/Job')
            ->assertSee('Booking/Job Information')
            ->assertSee('Booking/Job No')
            ->assertSee('Booking/Job Date')
            ->assertSee('Booking Note No');

        $this->get(route('nas-freights.freight-export-bookings.edit', $booking->id))
            ->assertOk()
            ->assertSee('Freight Export Booking/Job Entry');
    }

    public function test_store_saves_shipping_and_trade_document_fields(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload([
            'party_documents' => [$this->partyDocument([
                'export_bl'     => ['BL-1', '2026-09-01'],
                'exp'           => ['EXP-2026-0001', '2026-09-02'],
                'shipping_bill' => ['INV-2026-0001', '2026-09-03'],
            ])],
            'lc_no'           => 'LC-2026-0001',
        ]))->assertRedirect(route('nas-freights.freight-export-bookings.index'));

        $booking = NasFreightsFreightExportBooking::first();
        $this->assertSame('2026-09-01', $booking->documentsOfType('export_bl')->first()->doc_date->toDateString());
        $this->assertSame('EXP-2026-0001', $booking->documentNumbers('exp'));
        $this->assertSame('2026-09-02', $booking->documentsOfType('exp')->first()->doc_date->toDateString());
        $this->assertSame('INV-2026-0001', $booking->documentNumbers('shipping_bill'));
        $this->assertSame('2026-09-03', $booking->documentsOfType('shipping_bill')->first()->doc_date->toDateString());
        $this->assertSame('LC-2026-0001', $booking->lc_no);
    }

    public function test_update_saves_and_clears_shipping_and_trade_document_fields(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['lc_no' => 'OLD-LC']);
        $this->addDocuments($booking, [['exp', 'OLD-EXP', null]]);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), $this->bookingPayload([
            'party_documents' => [$this->partyDocument(['exp' => ['NEW-EXP', '']])],
            'lc_no'           => '',
        ]))->assertRedirect();

        $booking = $booking->fresh();
        $this->assertSame('NEW-EXP', $booking->documentNumbers('exp'));
        $this->assertNull($booking->lc_no);
    }

    public function test_store_rejects_invalid_document_dates(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload([
            'party_documents' => [$this->partyDocument([
                'export_bl'     => ['BL-1', 'nope'],
                'exp'           => ['EXP-1', 'nope'],
                'shipping_bill' => ['SB-1', 'nope'],
            ])],
        ]))->assertSessionHasErrors([
            'party_documents.0.export_bl.date',
            'party_documents.0.exp.date',
            'party_documents.0.shipping_bill.date',
        ]);
    }

    public function test_edit_page_prefills_document_fields_without_group_headings(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['lc_no' => 'LC-2026-0001']);
        $this->addDocuments($booking, [
            ['export_bl', 'BL-1', '2026-09-01'],
            ['exp', 'EXP-2026-0001', null],
            ['shipping_bill', 'INV-2026-0001', '2026-09-03'],
        ]);

        $this->get(route('nas-freights.freight-export-bookings.edit', $booking->id))
            ->assertOk()
            ->assertSeeInOrder([
                'Booking/Job No', 'Customer (Exporter)', 'Party Bill Ref No', 'Shipping Carrier',
                'Vessel Name', 'Commodity Description', 'Party Documents', 'Export B/L', 'EXP', 'Remarks',
            ], false)
            ->assertDontSee('fb-group-title', false)
            ->assertSee('value="EXP-2026-0001"', false)
            ->assertSee('value="INV-2026-0001"', false)
            ->assertSee('value="2026-09-03"', false)
            ->assertSee('value="LC-2026-0001"', false)
            ->assertSee('value="BL-1"', false)
            ->assertSee('value="2026-09-01"', false)
            ->assertSee('<label class="fb-label" for="fbBookingDate">', false)
            ->assertSee('id="fbBookingDate" name="booking_date"', false);
    }

    public function test_store_saves_hawb_hbl_no_and_date(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload([
            'party_documents' => [$this->partyDocument([
                'export_bl' => ['BL-1', '2026-09-01'],
                'hawb_hbl'  => ['HBL-2026-0042', '2026-09-04'],
            ])],
        ]))->assertRedirect(route('nas-freights.freight-export-bookings.index'));

        $booking = NasFreightsFreightExportBooking::first();
        $this->assertSame('HBL-2026-0042', $booking->documentNumbers('hawb_hbl'));
        $this->assertSame('2026-09-04', $booking->documentsOfType('hawb_hbl')->first()->doc_date->toDateString());
        $this->assertSame('2026-09-01', $booking->documentsOfType('export_bl')->first()->doc_date->toDateString());
    }

    public function test_update_changes_and_clears_hawb_hbl_fields(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $this->addDocuments($booking, [['hawb_hbl', 'OLD-HBL', '2026-09-04']]);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), $this->bookingPayload([
            'party_documents' => [$this->partyDocument(['hawb_hbl' => ['NEW-HBL', '']])],
        ]))->assertRedirect();

        $row = $booking->fresh()->documentsOfType('hawb_hbl')->sole();
        $this->assertSame('NEW-HBL', $row->doc_no);
        $this->assertNull($row->doc_date);
    }

    public function test_store_rejects_invalid_hawb_hbl_date(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload([
            'party_documents' => [$this->partyDocument(['hawb_hbl' => ['HBL-1', 'nope']])],
        ]))->assertSessionHasErrors(['party_documents.0.hawb_hbl.date']);
    }

    public function test_edit_page_shows_export_bl_date_and_hawb_hbl_fields_prefilled(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $this->addDocuments($booking, [
            ['export_bl', 'EXP-BL-1', '2026-09-01'],
            ['hawb_hbl', 'HBL-2026-0042', '2026-09-04'],
        ]);

        $this->get(route('nas-freights.freight-export-bookings.edit', $booking->id))
            ->assertOk()
            ->assertSeeInOrder(['Export B/L', 'HAWB/HBL', 'Booking Note No'], false)
            ->assertSee('id="pd0HawbHblNo"', false)
            ->assertSee('name="party_documents[0][hawb_hbl][no]"', false)
            ->assertSee('value="HBL-2026-0042"', false)
            ->assertSee('value="2026-09-04"', false)
            ->assertSee('value="EXP-BL-1"', false)
            ->assertSee('value="2026-09-01"', false);
    }

    public function test_show_page_displays_export_bl_date_and_hawb_hbl_fields(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $this->addDocuments($booking, [
            ['export_bl', 'BL-7', '2026-09-01'],
            ['hawb_hbl', 'HBL-2026-0042', '2026-09-04'],
        ]);

        $this->get(route('nas-freights.freight-export-bookings.show', $booking->id))
            ->assertOk()
            ->assertSeeInOrder(['Export B/L', 'BL-7', '01 Sep 2026', 'HAWB/HBL', 'HBL-2026-0042', '04 Sep 2026'], false);
    }

    private function seedExpenseAndTransport(NasFreightsFreightExportBooking $booking): void
    {
        DB::table('nas_freights_freight_export_booking_transport_items')->insert([
            'export_booking_id' => $booking->id,
            'cover_van_no'      => 'DHK-METRO-1234',
            'amount'            => 5000,
            'created_at'        => now(),
            'updated_at'        => now(),
        ]);

        $headId = DB::table('nas_freights_expense_heads')->insertGetId([
            'name' => 'Port Handling', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $expenseId = DB::table('nas_freights_freight_booking_expenses')->insertGetId([
            'booking_type'         => 'export', 'booking_id' => $booking->id,
            'total_expense_amount' => 1200, 'total_approved_amount' => 1000,
            'created_at'           => now(), 'updated_at' => now(),
        ]);
        DB::table('nas_freights_freight_booking_expense_items')->insert([
            'freight_booking_expense_id' => $expenseId, 'expense_head_id' => $headId,
            'receiptable'                => 'Yes', 'expense_amount' => 1200, 'approved_amount' => 1000,
            'created_at'                 => now(), 'updated_at' => now(),
        ]);
    }

    public function test_edit_page_tables_carry_responsive_card_markup(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['transport_amount' => 5000]);
        $booking->bills()->create([
            'bill_no'  => 'FEB-BILL-2026-0001', 'bill_type' => 'Customer', 'bill_date' => '2026-09-10',
            'currency' => 'BDT', 'total_amount' => 500, 'total_bdt_amount' => 500, 'status' => 'Draft',
        ]);
        $this->seedExpenseAndTransport($booking);

        $response = $this->get(route('nas-freights.freight-export-bookings.edit', $booking->id))->assertOk();

        $response
            ->assertSee('sub-table-wrap sub-table-wrap--bills', false)
            ->assertSee('sub-table-wrap sub-table-wrap--expense', false)
            ->assertSee('sub-table-wrap sub-table-wrap--transport', false)
            ->assertSee('data-label="Bill No"', false)
            ->assertSee('data-label="Expense Amount"', false)
            ->assertSee('data-label="Cover Van No"', false)
            ->assertSee('data-label="Total Transport Amount"', false)
            ->assertSee('@container (max-width: 1080px)', false)
            ->assertDontSee('min-width:900px', false)
            ->assertDontSee('min-width:700px', false);

        $this->assertSame(1, substr_count($response->getContent(), '.sub-table-wrap {'));
    }

    public function test_expense_page_renders_the_expense_form(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $this->seedExpenseAndTransport($booking);

        $this->get(route('nas-freights.freight-export-bookings.expense.edit', $booking->id))
            ->assertOk()
            ->assertSee('action="'.route('nas-freights.freight-export-bookings.expense.update', $booking->id).'"', false)
            ->assertSee(route('nas-freights.freight-export-bookings.show', $booking->id), false)
            ->assertSee('id="rowsTable"', false)
            ->assertSee('var existingRows', false)
            ->assertSee('Update Expense')
            ->assertSee('No expense lines. Save to keep this job with no expense.')
            ->assertDontSee('Approved Amount')
            ->assertDontSee('Total Approved')
            ->assertDontSee('approved_amount', false)
            ->assertDontSee('At least one row required.');
    }

    public function test_expense_can_be_saved_with_every_line_removed(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $this->seedExpenseAndTransport($booking);
        DB::table('nas_freights_freight_booking_expenses')->update(['expense_no' => 'FBE000009', 'status' => 'Approved']);

        // The browser sends no `rows` key at all when the table is empty.
        $this->putJson(route('nas-freights.freight-export-bookings.expense.update', $booking), ['date' => '2026-09-02'])
            ->assertOk();

        $expense = DB::table('nas_freights_freight_booking_expenses')->where('booking_id', $booking->id)->sole();
        $this->assertSame('FBE000009', $expense->expense_no);
        $this->assertEquals(0, $expense->total_expense_amount);
        $this->assertEquals(0, $expense->total_approved_amount);
        $this->assertSame('Draft', $expense->status);
        $this->assertSame(0, DB::table('nas_freights_freight_booking_expense_items')->count());

        $this->get(route('nas-freights.freight-export-bookings.expense.edit', $booking->id))
            ->assertOk()
            ->assertSee('var existingRows  = [];', false);
        $this->get(route('nas-freights.freight-export-bookings.show', $booking->id))
            ->assertOk()
            ->assertSee('No expense added yet.');
    }

    public function test_expense_can_be_saved_with_no_lines_on_a_job_without_an_expense(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();

        $this->putJson(route('nas-freights.freight-export-bookings.expense.update', $booking), [
            'date' => '2026-09-02', 'remarks' => 'No expense on this job',
        ])->assertOk();

        $expense = DB::table('nas_freights_freight_booking_expenses')->where('booking_id', $booking->id)->sole();
        $this->assertSame('No expense on this job', $expense->remarks);
        $this->assertEquals(0, $expense->total_expense_amount);
        $this->assertSame('Draft', $expense->status);
    }

    public function test_expense_approved_amount_follows_the_expense_amount(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $headId = DB::table('nas_freights_expense_heads')->insertGetId([
            'name' => 'Wharf', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->putJson(route('nas-freights.freight-export-bookings.expense.update', $booking), [
            'date' => '2026-09-02',
            'rows' => [['expense_head_id' => $headId, 'expense_amount' => 100, 'approved_amount' => 10]],
        ])->assertOk();

        $expense = DB::table('nas_freights_freight_booking_expenses')->where('booking_id', $booking->id)->sole();
        $this->assertEquals(100, $expense->total_approved_amount);
        $this->assertSame('Approved', $expense->status);
        $this->assertEquals(100, DB::table('nas_freights_freight_booking_expense_items')->value('approved_amount'));
    }

    public function test_migration_approves_export_expenses_and_leaves_import_ones(): void
    {
        $booking = $this->createBooking();
        $this->seedExpenseAndTransport($booking);
        $exportId = DB::table('nas_freights_freight_booking_expenses')->value('id');
        $importId = DB::table('nas_freights_freight_booking_expenses')->insertGetId([
            'booking_type'         => 'import', 'booking_id' => 999,
            'total_expense_amount' => 500, 'total_approved_amount' => 0,
            'created_at'           => now(), 'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_29_113718_approve_nas_freights_export_expense_amounts.php');
        $migration->up();
        $migration->up();

        $expenses = DB::table('nas_freights_freight_booking_expenses')->get()->keyBy('id');
        $this->assertEquals(1200, $expenses[$exportId]->total_approved_amount);
        $this->assertSame('Approved', $expenses[$exportId]->status);
        $this->assertEquals(0, $expenses[$importId]->total_approved_amount);
        $this->assertEquals(1200, DB::table('nas_freights_freight_booking_expense_items')->value('approved_amount'));
    }

    public function test_show_page_renders_expense_and_transport_through_shared_partials(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['transport_amount' => 5000]);
        $this->seedExpenseAndTransport($booking);

        $this->get(route('nas-freights.freight-export-bookings.show', $booking->id))
            ->assertOk()
            ->assertSee('Expense Details')
            ->assertSee('Port Handling')
            ->assertSee('Cover Van / Transport Details')
            ->assertSee('DHK-METRO-1234')
            ->assertSee('sub-table-wrap sub-table-wrap--expense', false)
            ->assertSee('sub-table-wrap sub-table-wrap--transport', false)
            ->assertSee('id="bookingBillsSection"', false)
            ->assertSeeInOrder(['id="bookingBillsSection"', 'Expense Details', 'Cover Van / Transport Details'], false);
    }

    public function test_bill_show_page_lists_the_job_expense(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $bill = $booking->bills()->create([
            'bill_no'  => 'FEB-BILL-2026-0001', 'bill_type' => 'Customer', 'bill_date' => '2026-09-10',
            'currency' => 'BDT', 'total_amount' => 500, 'total_bdt_amount' => 500, 'status' => 'Draft',
        ]);
        $this->seedExpenseAndTransport($booking);

        $this->get(route('nas-freights.freight-export-booking-bills.show', $bill->id))
            ->assertOk()
            ->assertSeeInOrder(['Bill Items', 'Expense Details', 'Total: 1,200.00', 'Port Handling'])
            ->assertDontSee('Approved Amount')
            ->assertDontSee('Approved: 1,000.00')
            ->assertSee('sub-table-wrap sub-table-wrap--expense', false)
            ->assertSee('data-label="Expense Amount"', false)
            ->assertDontSee('Edit Expense')
            ->assertDontSee(route('nas-freights.freight-export-bookings.expense.edit', $booking->id), false);
    }

    public function test_bill_show_page_says_no_expense_when_job_has_none(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $bill = $booking->bills()->create([
            'bill_no'  => 'FEB-BILL-2026-0002', 'bill_type' => 'Customer', 'bill_date' => '2026-09-10',
            'currency' => 'BDT', 'total_amount' => 500, 'total_bdt_amount' => 500, 'status' => 'Draft',
        ]);

        $this->get(route('nas-freights.freight-export-booking-bills.show', $bill->id))
            ->assertOk()
            ->assertSee('Expense Details')
            ->assertSee('No expense added yet.')
            ->assertDontSee('Add Expense');
    }

    public function test_bill_create_and_edit_pages_show_the_job_expense(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $bill = $booking->bills()->create([
            'bill_no'  => 'FEB-BILL-2026-0003', 'bill_type' => 'Customer', 'bill_date' => '2026-09-10',
            'currency' => 'BDT', 'total_amount' => 500, 'total_bdt_amount' => 500, 'status' => 'Draft',
        ]);
        $this->seedExpenseAndTransport($booking);

        foreach ([
            route('nas-freights.freight-export-booking-bills.create', ['booking_id' => $booking->id]),
            route('nas-freights.freight-export-booking-bills.edit', $bill->id),
        ] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('id="bookingExpenseWrap"', false)
                ->assertSeeInOrder(['Job Expense', 'Port Handling', 'Receipt', '1,200.00', 'Total'])
                ->assertDontSee('1,000.00')
                ->assertDontSee(route('nas-freights.freight-export-bookings.expense.edit', $booking->id), false)
                ->assertDontSee('Edit Expense');
        }
    }

    public function test_bill_create_page_says_no_expense_and_hides_panel_without_a_booking(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();

        $this->get(route('nas-freights.freight-export-booking-bills.create', ['booking_id' => $booking->id]))
            ->assertOk()
            ->assertSee('Job Expense')
            ->assertSee('No expense added yet for this booking/job.')
            ->assertDontSee('Add Expense')
            ->assertDontSee(route('nas-freights.freight-export-bookings.expense.edit', $booking->id), false);

        $this->get(route('nas-freights.freight-export-booking-bills.create'))
            ->assertOk()
            ->assertSee('id="bookingExpenseWrap"', false)
            ->assertDontSee('No expense added yet')
            ->assertDontSee('Port Handling');
    }

    public function test_show_page_follows_create_page_field_order(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking([
            'party_bill_ref_no' => 'PB-77',
            'lc_no'             => 'LC-2026-0001',
            'remarks'           => 'Handle with care',
        ]);
        $this->addPartyInvoice($booking, 'PI-77', '2026-09-04', 1);
        $this->addDocuments($booking, [
            ['export_bl', 'BL-2026-0001', '2026-09-01'],
            ['exp', 'EXP-2026-0001', null],
            ['shipping_bill', 'INV-2026-0001', null],
        ]);

        $this->get(route('nas-freights.freight-export-bookings.show', $booking->id))
            ->assertOk()
            ->assertSeeInOrder([
                'Booking/Job No', 'Booking/Job Date', 'Service Type/Mode', 'Currency', 'Incoterms', 'Status',
                'Customer (Exporter)', 'Overseas Agent / Consignee', 'Salesperson',
                'Party Bill Ref No', 'Party Bill Ref Date',
                'Shipping Carrier', 'Port of Loading (POL)', 'Port of Discharge (POD)', 'Place of Receipt',
                'Vessel Name', 'Voyage No', 'ETD / Flight Date', 'ETA',
                'Commodity Description', 'HS Code',
                'Party Documents', 'Party Document 1', 'Party Invoice', 'Export B/L', 'HAWB/HBL',
                'EXP', 'S.B.', 'Booking Note No', 'LC No', 'Remarks',
                'Cargo / Shipment Details',
            ])
            ->assertSee('PB-77')
            ->assertSee('04 Sep 2026')
            ->assertSee('01 Sep 2026')
            ->assertSee('EXP-2026-0001')
            ->assertSee('INV-2026-0001')
            ->assertSee('LC-2026-0001')
            ->assertSee('Handle with care');
    }

    public function test_show_page_cargo_columns_follow_create_page_order(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $booking->items()->create([
            'item_type'    => 'container', 'container_size' => '40GP', 'container_no' => 'MSCU1234567',
            'seal_no'      => 'SL1', 'package_qty' => 10, 'package_type' => 'Carton', 'quantity' => 2,
            'gross_weight' => 1500, 'chargeable_weight' => 1750, 'weight_unit' => 'KG', 'volume_cbm' => 3.5,
        ]);

        $this->get(route('nas-freights.freight-export-bookings.show', $booking->id))
            ->assertOk()
            ->assertSeeInOrder([
                'Item Type', 'Qty', 'Container Size / Pkg', 'Pkg Qty', 'Pkg Unit', 'Container No',
                'Seal No', 'Gross Weight', 'Chargeable Weight', 'Unit', 'CBM', 'Country of Origin', 'DG', 'Special Handling',
                '40GP', 'Carton', 'MSCU1234567', 'SL1', '1,500', '1,750', 'KG', '3.5',
            ])
            ->assertDontSee('1,500.00')
            ->assertDontSee('3.500');
    }

    public function test_show_page_keeps_decimals_only_when_needed_for_weights_and_cbm(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $booking->items()->create([
            'item_type'    => 'package', 'package_type' => 'Carton', 'quantity' => 1,
            'gross_weight' => 201, 'chargeable_weight' => 250.125, 'weight_unit' => 'KG', 'volume_cbm' => 0.75,
        ]);

        $this->get(route('nas-freights.freight-export-bookings.show', $booking->id))
            ->assertOk()
            ->assertSeeInOrder(['>201<', '>250.125<', 'KG', '>0.75<'], false)
            ->assertDontSee('201.00')
            ->assertDontSee('0.750');
    }

    public function test_update_redirects_to_show_page(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), [
            ...$this->partyBillFields(),
            'customer_id'  => $this->createCustomer(),
            'booking_date' => '2026-08-29',
            'service_type' => 'Sea',
        ])
            ->assertRedirect(route('nas-freights.freight-export-bookings.show', $booking->id))
            ->assertSessionHas('success');
    }

    public function test_store_forces_container_quantity_to_one_but_keeps_package_quantity(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), [
            ...$this->partyBillFields(),
            'booking_date' => '2026-08-29',
            'service_type' => 'Sea',
            'customer_id'  => $this->createCustomer(),
            'items'        => [
                ['item_type' => 'container', 'quantity' => 9, 'container_size' => '20GP'],
                ['item_type' => 'container', 'container_size' => '40HC'],
                ['item_type' => 'package', 'quantity' => 12, 'package_type' => 'Carton'],
            ],
        ])->assertSessionHasNoErrors();

        $items = NasFreightsFreightExportBooking::firstOrFail()->items()->orderBy('id')->get();
        $this->assertSame([1, 1, 12], $items->pluck('quantity')->all());
    }

    public function test_update_resets_existing_container_quantity_to_one(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking($this->partyBillFields());
        $booking->items()->create(['item_type' => 'container', 'quantity' => 9]);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), [
            ...$this->partyBillFields(),
            'customer_id'  => $this->createCustomer(),
            'booking_date' => '2026-08-29',
            'service_type' => 'Sea',
            'items'        => [
                ['item_type' => 'container', 'quantity' => 9, 'container_size' => '20GP'],
                ['item_type' => 'package', 'quantity' => 4, 'package_type' => 'Bag'],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame([1, 4], $booking->items()->orderBy('id')->pluck('quantity')->all());
    }

    public function test_create_and_edit_page_inline_scripts_are_valid_javascript(): void
    {
        if (! Process::run(['node', '-v'])->successful()) {
            $this->markTestSkipped('node is not available to syntax-check the page scripts.');
        }

        $this->withSession($this->sessionWithBranch());
        $booking = $this->createBooking();

        foreach ([
            route('nas-freights.freight-export-bookings.create'),
            route('nas-freights.freight-export-bookings.edit', $booking->id),
        ] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            preg_match_all('/<script(?![^>]*\ssrc=)[^>]*>(.*?)<\/script>/s', $html, $matches);
            $this->assertNotEmpty($matches[1]);

            foreach ($matches[1] as $index => $script) {
                if (trim($script) === '') {
                    continue;
                }

                $file = tempnam(sys_get_temp_dir(), 'fbjs').'.js';
                file_put_contents($file, $script);
                $result = Process::run(['node', '--check', $file]);
                @unlink($file);

                $this->assertTrue($result->successful(), "Inline script #{$index} on {$url} is not valid JavaScript: ".$result->errorOutput());
            }
        }
    }

    public function test_item_form_locks_quantity_for_container_rows(): void
    {
        $this->withSession($this->sessionWithBranch());
        $booking = $this->createBooking();

        foreach ([
            route('nas-freights.freight-export-bookings.create'),
            route('nas-freights.freight-export-bookings.edit', $booking->id),
        ] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertMatchesRegularExpression('/name="items\[0\]\[quantity\]"[^>]*item-qty-input/s', $html);
            $this->assertStringContainsString("var \$qty = \$row.find('.item-qty-input');", $html);
            $this->assertStringContainsString("\$qty.val(1).prop('disabled', true);", $html);
            $this->assertStringContainsString("\$qty.prop('disabled', false);", $html);
            $this->assertStringNotContainsString('.item-qty-input[readonly]', $html);
        }
    }

    public function test_show_page_flashes_success_only_as_toast_not_inline_alert(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['export_booking_no' => 'TOAST-1']);

        $html = $this->withSession(['success' => 'Freight Export Booking/Job TOAST-1 updated.'])
            ->get(route('nas-freights.freight-export-bookings.show', $booking->id))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('alert alert-success', $html);
        $this->assertSame(1, substr_count($html, 'Freight Export Booking\/Job TOAST-1 updated.'));
        $this->assertStringContainsString('Swal.fire({ toast: true', $html);
    }

    public function test_update_redirects_to_list_when_user_cannot_view_booking(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();

        $editOnlyUser = new class extends User
        {
            public function hasPermission(string $permission): bool
            {
                return $permission !== 'freight.export-booking.view' && parent::hasPermission($permission);
            }
        };
        $editOnlyUser->setRawAttributes(User::first()->getAttributes(), true);
        $editOnlyUser->exists = true;
        $this->actingAs($editOnlyUser);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), [
            ...$this->partyBillFields(),
            'customer_id'  => $this->createCustomer(),
            'booking_date' => '2026-08-29',
            'service_type' => 'Sea',
        ])->assertRedirect(route('nas-freights.freight-export-bookings.index'));
    }

    public function test_quick_store_overseas_agent_creates_active_agent_and_returns_select_option(): void
    {
        $this->withSession($this->sessionWithBranch());

        $response = $this->postJson(route('nas-freights.freight-export-bookings.quick-store-overseas-agent'), [
            'name'           => 'Derek Ofori',
            'country'        => 'Ghana',
            'city'           => 'Tema',
            'address'        => 'Harbour Road, Tema',
            'contact_person' => 'Derek Ofori',
            'designation'    => 'Sales Manager',
            'email'          => 'derek@example.com',
            'phone'          => '+233200000000',
            'mobile'         => '+233500000000',
            'payment_terms'  => '30 days net',
            'remarks'        => 'Preferred agent',
            'is_active'      => 1,
        ])->assertOk();

        $agent = NasFreightsOverseasAgent::firstOrFail();
        $this->assertSame('OA-000001', $agent->agent_code);
        $this->assertSame('Tema', $agent->city);
        $this->assertSame('Harbour Road, Tema', $agent->address);
        $this->assertSame('Derek Ofori', $agent->contact_person);
        $this->assertSame('Sales Manager', $agent->designation);
        $this->assertSame('derek@example.com', $agent->email);
        $this->assertSame('+233200000000', $agent->phone);
        $this->assertSame('+233500000000', $agent->mobile);
        $this->assertSame('30 days net', $agent->payment_terms);
        $this->assertSame('Preferred agent', $agent->remarks);
        $this->assertTrue($agent->is_active);

        $response->assertJson([
            'id'   => $agent->id,
            'text' => 'OA-000001 — Derek Ofori (Ghana)',
        ]);

        $this->postJson(route('nas-freights.freight-export-bookings.quick-store-overseas-agent'), [
            'name'    => 'Second Agent',
            'country' => 'Kenya',
        ])->assertOk()->assertJsonPath('text', 'OA-000002 — Second Agent (Kenya)');
    }

    public function test_quick_store_overseas_agent_requires_name_and_country(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->postJson(route('nas-freights.freight-export-bookings.quick-store-overseas-agent'), [
            'city' => 'Tema',
        ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'country']);

        $this->assertSame(0, NasFreightsOverseasAgent::count());
    }

    public function test_quick_store_overseas_agent_validates_email_and_respects_inactive_flag(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->postJson(route('nas-freights.freight-export-bookings.quick-store-overseas-agent'), [
            'name'    => 'Bad Email Agent',
            'country' => 'Ghana',
            'email'   => 'not-an-email',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);

        $this->assertSame(0, NasFreightsOverseasAgent::count());

        $this->postJson(route('nas-freights.freight-export-bookings.quick-store-overseas-agent'), [
            'name'      => 'Dormant Agent',
            'country'   => 'Kenya',
            'is_active' => 0,
        ])->assertOk();

        $this->assertFalse(NasFreightsOverseasAgent::firstOrFail()->is_active);
    }

    public function test_quick_store_overseas_agent_is_forbidden_without_create_permission(): void
    {
        $this->withSession($this->sessionWithBranch());

        $noAgentUser = new class extends User
        {
            public function hasPermission(string $permission): bool
            {
                return $permission !== 'freight.overseas-agent.create' && parent::hasPermission($permission);
            }
        };
        $noAgentUser->setRawAttributes(User::first()->getAttributes(), true);
        $noAgentUser->exists = true;
        $this->actingAs($noAgentUser);

        $this->postJson(route('nas-freights.freight-export-bookings.quick-store-overseas-agent'), [
            'name'    => 'Blocked',
            'country' => 'Ghana',
        ])->assertForbidden();

        $this->assertSame(0, NasFreightsOverseasAgent::count());

        $html = $this->get(route('nas-freights.freight-export-bookings.create'))->assertOk()->getContent();
        $this->assertStringNotContainsString('id="btnQuickAgent"', $html);
        $this->assertStringNotContainsString('id="quickAgentModal"', $html);
    }

    public function test_create_and_edit_pages_show_new_overseas_agent_button_beside_agent_label(): void
    {
        $this->withSession($this->sessionWithBranch());
        $booking = $this->createBooking();

        foreach ([
            route('nas-freights.freight-export-bookings.create'),
            route('nas-freights.freight-export-bookings.edit', $booking->id),
        ] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertMatchesRegularExpression('/for="overseasAgentSelect">.*id="btnQuickAgent".*id="overseasAgentSelect"/s', $html);
            $this->assertStringContainsString('id="quickAgentModal"', $html);

            foreach ([
                'qa_name'           => 'Company name',
                'qa_country'        => 'e.g. Singapore',
                'qa_city'           => 'e.g. Singapore City',
                'qa_address'        => 'Full address',
                'qa_contact_person' => 'Primary contact name',
                'qa_designation'    => 'e.g. Sales Manager',
                'qa_email'          => 'agent@email.com',
                'qa_phone'          => 'Office phone',
                'qa_mobile'         => 'Mobile number',
                'qa_payment_terms'  => 'e.g. 30 days net',
                'qa_remarks'        => 'Any notes',
            ] as $id => $placeholder) {
                $this->assertMatchesRegularExpression('/id="'.$id.'"[^>]*placeholder="'.preg_quote($placeholder, '/').'"/', $html);
            }
        }
    }

    public function test_store_saves_gross_and_chargeable_weight(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), [
            ...$this->partyBillFields(),
            'booking_date' => '2026-08-29',
            'service_type' => 'Air',
            'customer_id'  => $this->createCustomer(),
            'items'        => [[
                'item_type'         => 'package',
                'package_type'      => 'Carton',
                'quantity'          => 4,
                'gross_weight'      => '201.000',
                'chargeable_weight' => '250.500',
                'weight_unit'       => 'KG',
            ]],
        ])->assertRedirect(route('nas-freights.freight-export-bookings.index'));

        $item = NasFreightsFreightExportBooking::first()->items()->first();
        $this->assertEquals(201, $item->gross_weight);
        $this->assertEquals(250.5, $item->chargeable_weight);
        $this->assertSame('KG', $item->weight_unit);
    }

    public function test_update_changes_and_clears_chargeable_weight(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $booking->items()->create([
            'item_type'    => 'package', 'package_type' => 'Carton', 'quantity' => 1,
            'gross_weight' => 100, 'chargeable_weight' => 120, 'weight_unit' => 'KG',
        ]);

        $payload = [
            ...$this->partyBillFields(),
            'customer_id'  => $this->createCustomer(),
            'booking_date' => '2026-08-29',
            'service_type' => 'Air',
        ];

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), $payload + [
            'items' => [[
                'item_type'    => 'package', 'package_type' => 'Carton', 'quantity' => 1,
                'gross_weight' => 100, 'chargeable_weight' => 135.25, 'weight_unit' => 'KG',
            ]],
        ])->assertRedirect();
        $this->assertEquals(135.25, $booking->items()->first()->chargeable_weight);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), $payload + [
            'items' => [[
                'item_type'    => 'package', 'package_type' => 'Carton', 'quantity' => 1,
                'gross_weight' => 100, 'chargeable_weight' => '', 'weight_unit' => 'KG',
            ]],
        ])->assertRedirect();
        $item = $booking->items()->first();
        $this->assertNull($item->chargeable_weight);
        $this->assertEquals(100, $item->gross_weight);
    }

    public function test_edit_page_labels_gross_weight_and_prefills_chargeable_weight(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $booking->items()->create([
            'item_type'    => 'package', 'package_type' => 'Carton', 'quantity' => 1,
            'gross_weight' => 201, 'chargeable_weight' => 250.5, 'weight_unit' => 'KG',
        ]);

        $response = $this->get(route('nas-freights.freight-export-bookings.edit', $booking->id))
            ->assertOk()
            ->assertSeeInOrder(['Seal No', 'Gross Weight', 'Chargeable Weight', 'Unit', 'CBM'], false)
            ->assertSee('name="items[0][chargeable_weight]"', false);

        $this->assertMatchesRegularExpression('/"gross_weight":"201"/', $response->getContent());
        $this->assertMatchesRegularExpression('/"chargeable_weight":"250\.5"/', $response->getContent());
        $this->assertDoesNotMatchRegularExpression('/"(gross|chargeable)_weight":"?\d+\.\d*0"?/', $response->getContent());
    }

    public function test_show_page_says_no_bill_created_when_booking_has_no_bills(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();

        $this->get(route('nas-freights.freight-export-bookings.show', $booking->id))
            ->assertOk()
            ->assertSee('No bill created yet')
            ->assertSee('Create Bill')
            ->assertSee(route('nas-freights.freight-export-booking-bills.create', ['booking_id' => $booking->id]), false)
            ->assertDontSee('bills created');
    }

    public function test_show_page_lists_existing_bill_like_edit_page(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0001',
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-09-10',
            'currency'         => 'USD',
            'exchange_rate'    => 120,
            'total_amount'     => 100,
            'total_bdt_amount' => 12000,
            'status'           => 'Confirmed',
        ]);

        $this->get(route('nas-freights.freight-export-bookings.show', $booking->id))
            ->assertOk()
            ->assertSee('1 bill created')
            ->assertSee('FEB-BILL-2026-0001')
            ->assertSee('10 Sep 2026')
            ->assertSee('12,000.00')
            ->assertSee('100.00 USD')
            ->assertSee('Not created')
            ->assertSee(route('nas-freights.freight-export-booking-bills.show', $bill->id), false)
            ->assertSee(route('nas-freights.freight-export-booking-bills.print', $bill->id), false)
            ->assertSee(route('nas-freights.freight-export-booking-bills.edit', $bill->id), false);
    }

    public function test_create_page_renders_party_fields_without_hs_code_or_commodity(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->get(route('nas-freights.freight-export-bookings.create'))
            ->assertOk()
            ->assertSee('Party Bill Ref Date')
            ->assertSee('Party Invoice Date')
            ->assertDontSee('HS Code')
            ->assertDontSee('hsCode', false)
            ->assertDontSee('Add More')
            ->assertDontSee('[hs_code]', false)
            ->assertDontSee('[commodity]', false);
    }

    public function test_show_page_lists_hs_codes_without_cargo_hs_and_commodity_columns(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['hs_codes' => ['6109.10', '4203.21']]);

        $this->get(route('nas-freights.freight-export-bookings.show', $booking->id))
            ->assertOk()
            ->assertSee('6109.10')
            ->assertSee('4203.21')
            ->assertDontSee('<th>HS Code</th>', false)
            ->assertDontSee('<th>Commodity</th>', false);
    }

    public function test_store_saves_party_documents_in_typed_order_and_skips_blank_ones(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload([
            'party_documents' => [
                $this->partyDocument(['party_invoice' => [' PI-0001 ', '2026-08-22']]),
                $this->partyDocument([]),
                $this->partyDocument(['party_invoice' => ['PI-0002', '']]),
                $this->partyDocument(['party_invoice' => ['PI-0001', '2026-08-22']]),
                $this->partyDocument(['party_invoice' => ['PI-0003', '2026-08-25']]),
            ],
        ]))->assertSessionHasNoErrors()->assertRedirect(route('nas-freights.freight-export-bookings.index'));

        $invoices = NasFreightsFreightExportBooking::first()->partyInvoices;

        $this->assertSame(['PI-0001', 'PI-0002', 'PI-0003'], $invoices->pluck('invoice_no')->all());
        $this->assertSame([0, 1, 2], $invoices->pluck('sort_order')->all());
        $this->assertSame([1, 2, 3], $invoices->pluck('party_document_no')->all());
        $this->assertSame('2026-08-22', $invoices[0]->invoice_date->toDateString());
        $this->assertNull($invoices[1]->invoice_date);
        $this->assertSame('2026-08-25', $invoices[2]->invoice_date->toDateString());
    }

    public function test_store_without_any_value_creates_no_party_rows(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload([
            'party_documents' => [$this->partyDocument([])],
        ]))->assertSessionHasNoErrors()->assertRedirect(route('nas-freights.freight-export-bookings.index'));

        $this->assertDatabaseCount('nas_freights_freight_export_booking_party_invoices', 0);
        $this->assertDatabaseCount('nas_freights_freight_export_booking_documents', 0);
    }

    public function test_store_rejects_party_invoice_date_without_invoice_no(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload([
            'party_documents' => [
                $this->partyDocument(['party_invoice' => ['PI-1', '2026-08-22']]),
                $this->partyDocument(['party_invoice' => ['', '2026-08-23']]),
            ],
        ]))->assertSessionHasErrors(['party_documents.1.party_invoice.no']);

        $this->assertSame(['party_documents.1.party_invoice.no'], session('errors')->keys());

        $this->assertSame(0, NasFreightsFreightExportBooking::count());
    }

    public function test_update_replaces_party_documents_and_clears_them_when_only_blank_ones_are_submitted(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $this->addPartyInvoice($booking, 'OLD-1', '2026-01-01', 1);
        $this->addPartyInvoice($booking, 'OLD-2', null, 2);
        $this->addDocuments($booking, [['export_bl', 'OLD-BL', null]]);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), $this->bookingPayload([
            'party_documents' => [
                $this->partyDocument(['party_invoice' => ['NEW-1', '2026-02-02']]),
                $this->partyDocument(['party_invoice' => ['NEW-2', '']]),
            ],
        ]))->assertRedirect();

        $this->assertSame(['NEW-1', 'NEW-2'], $booking->partyInvoices()->pluck('invoice_no')->all());
        $this->assertSame(0, $booking->documents()->count(), 'The old B/L is gone: the form no longer carried it.');

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), $this->bookingPayload([
            'party_documents' => [$this->partyDocument([])],
        ]))->assertRedirect();

        $this->assertSame(0, $booking->partyInvoices()->count());
        $this->assertSame(0, $booking->documents()->count());
    }

    public function test_update_without_the_party_documents_field_leaves_every_row_alone(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $this->addPartyInvoice($booking, 'PI-1', '2026-08-22', 1);
        $this->addDocuments($booking, [
            ['export_bl', 'BL-1', '2026-09-01'],
            ['exp', 'EXP-1', null],
            ['exp', 'EXP-2', '2026-09-05'],
        ]);
        $before = $this->partyDocumentLines($booking);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), $this->bookingPayload([
            'party_bill_ref_no' => 'CHANGED-REF',
            'party_invoices'    => [['no' => 'STALE-FORM', 'date' => '']],
            'export_bls'        => [['no' => 'STALE-BL', 'date' => '']],
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('CHANGED-REF', $booking->fresh()->party_bill_ref_no);
        $this->assertCount(2, $before);
        $this->assertSame($before, $this->partyDocumentLines($booking));
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<int, array<string, mixed>>
     */
    private function listedBookingRows(): array
    {
        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('nas-freights.freight-export-bookings.index', ['draw' => 1, 'start' => 0, 'length' => 15]))
            ->assertOk()
            ->json('data');
    }

    public function test_index_shows_party_bill_ref_and_bill_total_with_vat_without_invoice_date_or_carrier(): void
    {
        $this->withSession($this->sessionWithBranch());

        $billed = $this->createBooking(['party_bill_ref_no' => 'PB-1', 'party_bill_date' => '2026-08-20']);
        $billed->partyInvoices()->create(['invoice_no' => 'ALPHA-1', 'invoice_date' => '2026-08-22']);
        foreach (['Customer' => [1000, 150], 'Overseas Agent' => [500.50, 0]] as $type => [$total, $vat]) {
            $billed->bills()->create([
                'bill_no'      => 'FEB-BILL-'.$type, 'bill_type' => $type, 'bill_date' => '2026-09-10', 'currency' => 'BDT',
                'total_amount' => $total, 'total_bdt_amount' => $total, 'vat_amount' => $vat, 'vat_amount_bdt' => $vat,
            ]);
        }
        $this->createBooking();

        $rows = collect($this->listedBookingRows())->keyBy('export_booking_no');
        $row = $rows[$billed->export_booking_no];

        $this->assertSame('PB-1', $row['party_bill_ref_no']);
        $this->assertSame('20 Aug 2026', $row['party_bill_date']);
        $this->assertSame('1,650.50', $row['bill_amount']);
        $this->assertSame('ALPHA-1', $row['party_invoice_no']);
        $this->assertArrayNotHasKey('party_invoice_date', $row);
        $this->assertArrayNotHasKey('carrier', $row);
        $this->assertSame(["\u{2014}"], $rows->except($billed->export_booking_no)->pluck('bill_amount')->values()->all());

        $this->flushHeaders();
        $this->get(route('nas-freights.freight-export-bookings.index'))
            ->assertOk()
            ->assertSeeInOrder(['<th>Party Bill Ref No</th>', '<th>Party Bill Ref Date</th>', '<th>Party Invoice No</th>', 'Bill Amt (incl. VAT)<span class="head-total">', 'Transport Amt<span class="head-total">'], false)
            ->assertDontSee('<th>Carrier</th>', false);
    }

    public function test_show_page_lists_every_party_document_with_its_own_pairs(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $this->addPartyInvoice($booking, 'PI-0001', '2026-08-22', 1);
        $this->addPartyInvoice($booking, 'PI-0002', '2026-08-23', 2);

        $this->get(route('nas-freights.freight-export-bookings.show', $booking->id))
            ->assertOk()
            ->assertSeeInOrder([
                'Party Document 1', 'Party Invoice', 'PI-0001', '22 Aug 2026',
                'Party Document 2', 'Party Invoice', 'PI-0002', '23 Aug 2026',
            ]);
    }

    public function test_show_page_of_a_booking_without_party_documents_shows_a_dash_and_no_card(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();

        $this->get(route('nas-freights.freight-export-bookings.show', $booking->id))
            ->assertOk()
            ->assertSee('Party Documents')
            ->assertDontSee('pd-view-card"', false)
            ->assertDontSee('Party Document 1');
    }

    public function test_bill_print_lists_all_party_invoice_numbers_and_dates(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $booking->partyInvoices()->create(['invoice_no' => 'PI-0001', 'invoice_date' => '2026-08-22']);
        $booking->partyInvoices()->create(['invoice_no' => 'PI-0002', 'invoice_date' => '2026-08-23', 'sort_order' => 1]);
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0003',
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);

        $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->assertSee('PI-0001, PI-0002')
            ->assertSee('22.08.2026, 23.08.2026');
    }

    public function test_bill_pages_show_the_item_note_only_when_it_is_filled(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $bill = $this->createBillFor($booking, 'FEB-BILL-2026-0900');
        $bill->items()->create(['name' => 'Air Freight', 'note' => '120 KG at 4.50', 'amount' => 300, 'amount_bdt' => 300]);
        $bill->items()->create(['name' => 'Handling', 'note' => 'Night <shift>', 'amount' => 200, 'amount_bdt' => 200, 'sort_order' => 1]);

        foreach (['show', 'print'] as $page) {
            $this->get(route('nas-freights.freight-export-booking-bills.'.$page, $bill->id))
                ->assertOk()
                ->assertSeeInOrder(['Air Freight', '120 KG at 4.50', 'Handling', 'Night <shift>']);
        }

        $this->get(route('nas-freights.freight-export-booking-bills.edit', $bill->id))
            ->assertOk()
            ->assertSee('120 KG at 4.50')
            ->assertSee('item-note', false)
            ->assertSeeInOrder(['Description / Name</th>', '>Note <span', 'Amount <span id="currencyLabel"'], false);
    }

    private function createBillFor(NasFreightsFreightExportBooking $booking, string $billNo): NasFreightsFreightExportBookingBill
    {
        return $booking->bills()->create([
            'bill_no'          => $billNo,
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);
    }

    public function test_bill_print_of_one_party_document_prints_each_part_in_its_usual_row(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $this->addPartyInvoice($booking, 'PI-1', '2026-08-22', 1);
        $this->addDocuments($booking, [
            ['export_bl', 'BL-1', '2026-09-02'],
            ['hawb_hbl', 'HB-1', '2026-09-03'],
            ['exp', 'EXP-1', '2026-09-04'],
            ['shipping_bill', 'SB-1', '2026-09-05'],
        ]);
        $bill = $this->createBillFor($booking, 'FEB-BILL-2026-0101');

        $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->assertSeeInOrder([
                'S.B. NO', 'SB-1', 'S.B. DATE', '05.09.2026',
                'B/L NO', 'BL-1', '02.09.2026',
                'HB-1', '03.09.2026',
                'EXP NO', 'EXP-1', 'EXP DATE', '04.09.2026',
                'INVOICE NO', 'PI-1', 'INVOICE DATE', '22.08.2026',
            ]);
    }

    public function test_bill_print_of_two_party_documents_joins_in_order_and_prints_a_shared_value_once(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $this->addPartyInvoice($booking, 'PI-1', '2026-08-22', 1);
        $this->addPartyInvoice($booking, 'PI-1', '2026-08-22', 2);
        $this->addDocuments($booking, [
            ['export_bl', 'BL-X', '2026-09-02', 1],
            ['export_bl', 'BL-X', '2026-09-02', 2],
            ['shipping_bill', 'SB-1', '2026-09-05', 1],
            ['shipping_bill', 'SB-2', '2026-09-06', 2],
        ]);
        $bill = $this->createBillFor($booking, 'FEB-BILL-2026-0102');

        $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->assertSee('SB-1, SB-2')
            ->assertSee('05.09.2026, 06.09.2026')
            ->assertDontSee('BL-X, BL-X')
            ->assertDontSee('02.09.2026, 02.09.2026')
            ->assertDontSee('PI-1, PI-1')
            ->assertDontSee('22.08.2026, 22.08.2026');
    }

    public function test_create_page_renders_one_empty_party_document_and_a_template_for_more(): void
    {
        $this->withSession($this->sessionWithBranch());

        $html = $this->get(route('nas-freights.freight-export-bookings.create'))
            ->assertOk()
            ->assertSeeInOrder([
                'Party Bill Ref No', 'Party Bill Ref Date', 'Party Documents', 'Add Party Document',
                'Party Document', 'Party Invoice', 'Export B/L', 'HAWB/HBL', 'EXP', 'S.B.',
                'Booking Note No', 'LC No', 'Remarks',
            ], false)
            ->assertSee('id="partyDocumentList"', false)
            ->assertSee('id="partyDocumentTemplate"', false)
            ->assertSee('id="addPartyDocument"', false)
            ->assertSee('name="party_documents[0][party_invoice][no]"', false)
            ->assertSee('name="party_documents[0][party_invoice][date]"', false)
            ->assertSee('name="party_documents[0][export_bl][no]"', false)
            ->assertSee('name="party_documents[0][hawb_hbl][no]"', false)
            ->assertSee('name="party_documents[0][exp][date]"', false)
            ->assertSee('name="party_documents[0][shipping_bill][date]"', false)
            ->assertSee('name="party_documents[__INDEX__][export_bl][no]"', false)
            ->assertSee('placeholder="e.g. PI-2024-0001"', false)
            ->assertSee('placeholder="e.g. EXP024W-0001"', false)
            ->assertSee('placeholder="e.g. HBL-2024-0001"', false)
            ->assertSee('placeholder="e.g. EXP-2024-0001"', false)
            ->assertSee('placeholder="e.g. SB-2024-0001"', false)
            ->assertDontSee('name="party_invoices[', false)
            ->assertDontSee('name="export_bls[', false)
            ->assertDontSee('name="hawb_hbls[', false)
            ->assertDontSee('name="exps[', false)
            ->assertDontSee('name="shipping_bills[', false)
            ->assertDontSee('name="export_bl_no"', false)
            ->assertDontSee('name="party_invoice_no"', false)
            ->assertDontSee('id="partyInvoiceList"', false)
            ->getContent();

        $this->assertSame(2, substr_count($html, 'class="pd-card"'), 'One card on the page and one in the template.');
        $this->assertSame(0, substr_count($html, 'name="party_documents[1]'), 'A new booking starts with one Party Document.');
    }

    public function test_destroy_deletes_export_booking(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = NasFreightsFreightExportBooking::create([
            'export_booking_no' => NasFreightsFreightExportBooking::generateExportBookingNo(1),
            'branch_id'         => 1,
            'booking_date'      => now()->toDateString(),
            'service_type'      => 'Air',
        ]);

        $this->deleteJson(route('nas-freights.freight-export-bookings.destroy', $booking->id))
            ->assertOk()
            ->assertJsonPath('message', 'Freight Export Booking/Job '.$booking->export_booking_no.' deleted.');

        $this->assertDatabaseCount('nas_freights_freight_export_bookings', 0);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function documentParts(): array
    {
        return [
            'Export B/L' => ['export_bl', 'Export B/L'],
            'HAWB/HBL'   => ['hawb_hbl', 'HAWB/HBL'],
            'EXP'        => ['exp', 'EXP'],
            'S.B.'       => ['shipping_bill', 'S.B.'],
        ];
    }

    public function test_store_saves_one_party_document_with_all_five_parts(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload([
            'party_documents' => [$this->partyDocument([
                'party_invoice' => [' PI-1 ', '2026-09-01'],
                'export_bl'     => ['BL-1', '2026-09-02'],
                'hawb_hbl'      => ['HB-1', '2026-09-03'],
                'exp'           => ['EXP-1', '2026-09-04'],
                'shipping_bill' => ['SB-1', '2026-09-05'],
            ])],
        ]))->assertSessionHasNoErrors()->assertRedirect(route('nas-freights.freight-export-bookings.index'));

        $booking = NasFreightsFreightExportBooking::firstOrFail();

        $this->assertSame([
            'party_invoice:PI-1|2026-09-01, export_bl:BL-1|2026-09-02, hawb_hbl:HB-1|2026-09-03, exp:EXP-1|2026-09-04, shipping_bill:SB-1|2026-09-05',
        ], $this->partyDocumentLines($booking));
        $this->assertSame([1], $booking->partyInvoices()->pluck('party_document_no')->all());
        $this->assertSame([1, 1, 1, 1], $booking->documents()->pluck('party_document_no')->all());
        $this->assertSame([0, 0, 0, 0], $booking->documents()->pluck('sort_order')->all());
    }

    public function test_store_keeps_each_party_document_with_its_own_numbers(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload([
            'party_documents' => [
                $this->partyDocument(['party_invoice' => ['PI-A'], 'export_bl' => ['BL-X'], 'shipping_bill' => ['SB-1']]),
                $this->partyDocument(['party_invoice' => ['PI-B'], 'export_bl' => ['BL-Y'], 'shipping_bill' => ['SB-2']]),
            ],
        ]))->assertSessionHasNoErrors();

        $this->assertSame([
            'party_invoice:PI-A|, export_bl:BL-X|, shipping_bill:SB-1|',
            'party_invoice:PI-B|, export_bl:BL-Y|, shipping_bill:SB-2|',
        ], $this->partyDocumentLines(NasFreightsFreightExportBooking::firstOrFail()));
    }

    public function test_a_party_document_without_an_sb_keeps_its_place(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload([
            'party_documents' => [
                $this->partyDocument(['party_invoice' => ['PI-A'], 'shipping_bill' => ['SB-1']]),
                $this->partyDocument(['party_invoice' => ['PI-B']]),
                $this->partyDocument(['party_invoice' => ['PI-C'], 'shipping_bill' => ['SB-3']]),
            ],
        ]))->assertSessionHasNoErrors();

        $booking = NasFreightsFreightExportBooking::firstOrFail();

        $this->assertSame([
            'party_invoice:PI-A|, shipping_bill:SB-1|',
            'party_invoice:PI-B|',
            'party_invoice:PI-C|, shipping_bill:SB-3|',
        ], $this->partyDocumentLines($booking));
        $this->assertSame([1, 3], $booking->documents()->pluck('party_document_no')->all());
    }

    public function test_store_closes_the_gap_left_by_a_blank_party_document(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload([
            'party_documents' => [
                $this->partyDocument(['party_invoice' => ['PI-A'], 'exp' => ['EXP-A']]),
                $this->partyDocument([]),
                $this->partyDocument(['party_invoice' => ['PI-C'], 'exp' => ['EXP-C']]),
            ],
        ]))->assertSessionHasNoErrors();

        $booking = NasFreightsFreightExportBooking::firstOrFail();

        $this->assertSame([1, 2], $booking->partyInvoices()->pluck('party_document_no')->all());
        $this->assertSame([1, 2], $booking->documents()->pluck('party_document_no')->all());
    }

    public function test_store_drops_an_identical_party_document_but_keeps_a_bl_shared_by_two(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload([
            'party_documents' => [
                $this->partyDocument(['party_invoice' => ['PI-A', '2026-09-01'], 'export_bl' => ['BL-X', '2026-09-02']]),
                $this->partyDocument(['party_invoice' => ['PI-A', '2026-09-01'], 'export_bl' => ['BL-X', '2026-09-02']]),
                $this->partyDocument(['party_invoice' => ['PI-B', '2026-09-05'], 'export_bl' => ['BL-X', '2026-09-02']]),
            ],
        ]))->assertSessionHasNoErrors();

        $booking = NasFreightsFreightExportBooking::firstOrFail();

        $this->assertSame([
            'party_invoice:PI-A|2026-09-01, export_bl:BL-X|2026-09-02',
            'party_invoice:PI-B|2026-09-05, export_bl:BL-X|2026-09-02',
        ], $this->partyDocumentLines($booking));
        $this->assertSame(2, $booking->documents()->count());
    }

    #[DataProvider('documentParts')]
    public function test_store_saves_a_part_with_its_number_and_date_and_creates_no_other_part(string $part): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload([
            'party_documents' => [$this->partyDocument([$part => [' A-1 ', '2026-01-01']])],
        ]))->assertSessionHasNoErrors()->assertRedirect(route('nas-freights.freight-export-bookings.index'));

        $row = NasFreightsFreightExportBooking::firstOrFail()->documentsOfType($part)->sole();

        $this->assertSame('A-1', $row->doc_no);
        $this->assertSame('2026-01-01', $row->doc_date->toDateString());
        $this->assertSame(1, $row->party_document_no);
        $this->assertSame(1, NasFreightsFreightExportBookingDocument::count(), 'No row of another type is created.');
        $this->assertSame(0, NasFreightsFreightExportBookingPartyInvoice::count());
    }

    #[DataProvider('documentParts')]
    public function test_store_keeps_a_date_without_a_number(string $part): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload([
            'party_documents' => [$this->partyDocument([$part => ['', '2026-02-02']])],
        ]))->assertSessionHasNoErrors();

        $row = NasFreightsFreightExportBooking::firstOrFail()->documentsOfType($part)->sole();

        $this->assertNull($row->doc_no);
        $this->assertSame('2026-02-02', $row->doc_date->toDateString());
    }

    #[DataProvider('documentParts')]
    public function test_store_keeps_the_same_number_in_two_party_documents(string $part): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload([
            'party_documents' => [
                $this->partyDocument(['party_invoice' => ['PI-1'], $part => ['X-1', '2026-03-01']]),
                $this->partyDocument(['party_invoice' => ['PI-2'], $part => ['X-1', '2026-03-01']]),
            ],
        ]))->assertSessionHasNoErrors();

        $rows = NasFreightsFreightExportBooking::firstOrFail()->documentsOfType($part);

        $this->assertSame(['X-1', 'X-1'], $rows->pluck('doc_no')->all());
        $this->assertSame([1, 2], $rows->pluck('party_document_no')->all());
    }

    #[DataProvider('documentParts')]
    public function test_store_reports_a_bad_date_with_the_party_document_and_part_label(string $part, string $label): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload([
            'party_documents' => [
                $this->partyDocument(['party_invoice' => ['PI-1']]),
                $this->partyDocument([$part => ['A-1', 'nope']]),
            ],
        ]))->assertSessionHasErrors(["party_documents.1.{$part}.date" => "The Party Document 2 {$label} Date field must be a valid date."]);

        $this->assertSame(0, NasFreightsFreightExportBooking::count());
    }

    public function test_store_rejects_more_than_fifty_party_documents(): void
    {
        $this->withSession($this->sessionWithBranch());

        $cards = array_map(fn (int $number) => $this->partyDocument(['party_invoice' => ["PI-{$number}"]]), range(1, 51));

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload(['party_documents' => $cards]))
            ->assertSessionHasErrors(['party_documents']);

        $this->assertSame(0, NasFreightsFreightExportBooking::count());
    }

    public function test_update_replaces_the_parts_of_every_party_document_and_clears_blank_ones(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $this->addDocuments($booking, [
            ['export_bl', 'OLD-BL', '2026-01-01'],
            ['hawb_hbl', 'OLD-HB', null],
            ['exp', 'OLD-EXP', null],
            ['shipping_bill', 'OLD-SB', null],
        ]);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), $this->bookingPayload([
            'party_documents' => [
                $this->partyDocument(['export_bl' => ['NEW-BL-1', '2026-02-01'], 'hawb_hbl' => ['OLD-HB', '']]),
                $this->partyDocument(['export_bl' => ['NEW-BL-2', '']]),
            ],
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame([
            'export_bl:NEW-BL-1|2026-02-01, hawb_hbl:OLD-HB|',
            'export_bl:NEW-BL-2|',
        ], $this->partyDocumentLines($booking));

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), $this->bookingPayload([
            'party_documents' => [$this->partyDocument([])],
        ]))->assertRedirect();

        $this->assertSame(0, $booking->documents()->count());
    }

    public function test_update_of_one_booking_never_touches_the_rows_of_another(): void
    {
        $this->withSession($this->sessionWithBranch());

        $other = $this->createBooking();
        $this->addDocuments($other, [['export_bl', 'OTHER-BL', '2026-05-05']]);
        $booking = $this->createBooking();

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), $this->bookingPayload([
            'party_documents' => [$this->partyDocument(['export_bl' => ['MINE', '']])],
        ]))->assertRedirect();

        $this->assertSame(['OTHER-BL'], $other->fresh()->documentsOfType('export_bl')->pluck('doc_no')->all());
    }

    public function test_saving_an_old_booking_again_with_what_its_edit_page_shows_keeps_every_number_and_date(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $this->addPartyInvoice($booking, 'PI-1', '2026-08-22', 1);
        $this->addDocuments($booking, [
            ['export_bl', 'A,B', '2026-01-01'],
            ['export_bl', null, '2026-08-19'],
            ['hawb_hbl', 'INV NO : EXP/WPL-01/04-26', null],
            ['exp', 'EXP-1', '2026-09-02'],
            ['exp', 'EXP-2', null],
            ['shipping_bill', 'SB-1', '2026-09-03'],
        ]);
        $rows = fn () => $booking->documents()->get()
            ->map(fn ($row) => [$row->doc_type, $row->doc_no, $row->doc_date?->toDateString()])
            ->merge($booking->partyInvoices()->get()->map(fn ($row) => ['party_invoice', $row->invoice_no, $row->invoice_date?->toDateString()]))
            ->sortBy(fn (array $row) => json_encode($row))
            ->values()
            ->all();
        $before = $rows();
        $linesBefore = $this->partyDocumentLines($booking);

        $shown = $booking->fresh(['partyInvoices', 'documents'])->partyDocuments()
            ->map(fn (array $parts) => collect($parts)
                ->map(fn (array $pair) => ['no' => $pair['no'], 'date' => $pair['date']?->format('Y-m-d')])
                ->all())
            ->all();

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), $this->bookingPayload([
            'party_documents' => $shown,
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertCount(2, $linesBefore);
        $this->assertSame($before, $rows());
        $this->assertSame($linesBefore, $this->partyDocumentLines($booking));
    }

    public function test_party_documents_pair_rows_by_number_and_never_hide_a_row(): void
    {
        $booking = $this->createBooking();
        $this->addPartyInvoice($booking, 'PI-1', null, 1);
        $this->addDocuments($booking, [
            ['export_bl', 'BL-1', '2026-09-01', 1],
            ['export_bl', 'BL-2', null, 1],
            ['export_bl', null, '2026-08-19', 0],
            ['shipping_bill', 'SB-2', null, 2],
        ]);

        $this->assertSame([
            'party_invoice:PI-1|, export_bl:BL-1|2026-09-01',
            'export_bl:BL-2|, shipping_bill:SB-2|',
            'export_bl:|2026-08-19',
        ], $this->partyDocumentLines($booking));
    }

    public function test_joined_numbers_and_dates_show_each_value_once(): void
    {
        $booking = $this->createBooking();
        $this->addDocuments($booking, [
            ['export_bl', 'BL-X', '2026-09-02', 1],
            ['export_bl', 'BL-X', '2026-09-02', 2],
            ['export_bl', 'BL-Y', '2026-09-09', 3],
        ]);
        $booking = $booking->fresh('documents');

        $this->assertSame('BL-X, BL-Y', $booking->documentNumbers('export_bl'));
        $this->assertSame('02.09.2026, 09.09.2026', $booking->documentDates('export_bl'));
        $this->assertSame('BL-X, BL', $booking->documentNumbers('export_bl', 8));
    }

    public function test_create_page_keeps_one_party_document_when_saved_with_the_old_field_names(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload([
            'party_invoices' => [['no' => 'STALE-PI', 'date' => '']],
            'export_bls'     => [['no' => 'STALE-BL', 'date' => '']],
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('nas_freights_freight_export_booking_party_invoices', 0);
        $this->assertDatabaseCount('nas_freights_freight_export_booking_documents', 0);
    }

    public function test_edit_page_renders_every_saved_party_document_including_a_date_only_part(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $this->addPartyInvoice($booking, 'PI-1', '2026-08-22', 1);
        $this->addPartyInvoice($booking, 'PI-2', null, 2);
        $this->addDocuments($booking, [
            ['export_bl', 'BL-1', '2026-09-01', 1],
            ['export_bl', null, '2026-08-19', 2],
            ['hawb_hbl', 'HB-1', '2026-09-04', 1],
            ['exp', 'EXP-1', null, 1],
            ['shipping_bill', 'SB-2', '2026-09-03', 2],
        ]);

        $html = $this->get(route('nas-freights.freight-export-bookings.edit', $booking->id))
            ->assertOk()
            ->assertSee('Party Document <span class="pd-number">1</span>', false)
            ->assertSee('Party Document <span class="pd-number">2</span>', false)
            ->assertSee('name="party_documents[0][party_invoice][no]"', false)
            ->assertSee('name="party_documents[1][export_bl][date]"', false)
            ->assertSee('value="PI-1"', false)
            ->assertSee('value="PI-2"', false)
            ->assertSee('value="BL-1"', false)
            ->assertSee('value="2026-08-19"', false)
            ->assertSee('value="HB-1"', false)
            ->assertSee('value="EXP-1"', false)
            ->assertSee('value="SB-2"', false)
            ->assertSee('value="2026-09-03"', false)
            ->getContent();

        $this->assertSame(3, substr_count($html, 'class="pd-card"'), 'Two Party Documents and the template.');
        $this->assertMatchesRegularExpression('/id="pd1ExportBlNo"[^>]*value=""/s', $html);
    }

    public function test_edit_page_rebuilds_the_party_documents_and_shows_the_error_in_its_own_card_after_a_failed_save(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $editUrl = route('nas-freights.freight-export-bookings.edit', $booking->id);

        $this->from($editUrl)
            ->put(route('nas-freights.freight-export-bookings.update', $booking->id), $this->bookingPayload([
                'party_documents' => [
                    $this->partyDocument(['party_invoice' => ['PI-OK'], 'shipping_bill' => ['SB-OK']]),
                    $this->partyDocument(['export_bl' => ['BL-X', 'nope']]),
                ],
            ]))
            ->assertRedirect($editUrl)
            ->assertSessionHasErrors(['party_documents.1.export_bl.date']);

        $html = $this->get($editUrl)
            ->assertOk()
            ->assertSee('value="PI-OK"', false)
            ->assertSee('value="SB-OK"', false)
            ->assertSee('value="BL-X"', false)
            ->assertSee('<div class="invalid-feedback d-block">The Party Document 2 Export B/L Date field must be a valid date.</div>', false)
            ->getContent();

        $this->assertSame(1, substr_count($html, 'invalid-feedback d-block">The Party Document'), 'The message shows once, in the second card.');
        $this->assertMatchesRegularExpression('/id="pd1ExportBlDate"[^>]*class="[^"]*is-invalid/s', $html);
        $this->assertDoesNotMatchRegularExpression('/id="pd0ExportBlDate"[^>]*class="[^"]*is-invalid/s', $html);
    }

    public function test_show_page_lists_every_pair_of_each_party_document(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $this->addDocuments($booking, [
            ['export_bl', 'BL-1', '2026-09-01', 1],
            ['export_bl', 'BL-2', '2026-09-02', 2],
            ['export_bl', null, '2026-08-19', 3],
            ['hawb_hbl', 'HB-1', '2026-09-04', 1],
            ['exp', 'EXP-1', null, 1],
            ['shipping_bill', 'SB-1', '2026-09-03', 1],
        ]);

        $this->get(route('nas-freights.freight-export-bookings.show', $booking->id))
            ->assertOk()
            ->assertSeeInOrder([
                'Party Document 1', 'Export B/L', 'BL-1', '01 Sep 2026', 'HAWB/HBL', 'HB-1', '04 Sep 2026',
                'EXP', 'EXP-1', 'S.B.', 'SB-1', '03 Sep 2026',
                'Party Document 2', 'Export B/L', 'BL-2', '02 Sep 2026',
                'Party Document 3', 'Export B/L', '19 Aug 2026',
            ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function listedExportBlRows(string $search = '', string $global = ''): array
    {
        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('nas-freights.freight-export-bookings.index', [
                'draw'    => 1,
                'start'   => 0,
                'length'  => 15,
                'columns' => [[
                    'data'       => 'export_bl_no',
                    'name'       => 'export_bl_no',
                    'searchable' => 'true',
                    'orderable'  => 'false',
                    'search'     => ['value' => $search, 'regex' => 'false'],
                ]],
                'order'  => [['column' => 0, 'dir' => 'asc']],
                'search' => ['value' => $global, 'regex' => 'false'],
            ]))
            ->assertOk()
            ->json('data');
    }

    public function test_index_lists_and_searches_all_export_bl_numbers(): void
    {
        $this->withSession($this->sessionWithBranch());

        $first = $this->createBooking();
        $this->addDocuments($first, [['export_bl', 'ALPHA-1', '2026-08-22'], ['export_bl', 'BETA-2', null], ['hawb_hbl', 'NOT-A-BL', null]]);
        $second = $this->createBooking();
        $this->addDocuments($second, [['export_bl', 'GAMMA-3', null]]);
        $this->createBooking();

        $this->assertEqualsCanonicalizing(
            ["\u{2014}", 'ALPHA-1, BETA-2', 'GAMMA-3'],
            collect($this->listedExportBlRows())->pluck('export_bl_no')->all()
        );
        $this->assertSame(['ALPHA-1, BETA-2'], collect($this->listedExportBlRows('BETA'))->pluck('export_bl_no')->all());
        $this->assertSame(['GAMMA-3'], collect($this->listedExportBlRows('', 'GAMMA'))->pluck('export_bl_no')->all());
        $this->assertSame([], $this->listedExportBlRows('NOT-A-BL'), 'A HAWB/HBL number is not found by the Export B/L search.');
    }

    public function test_index_lists_and_searches_party_invoice_numbers(): void
    {
        $this->withSession($this->sessionWithBranch());

        $first = $this->createBooking();
        $this->addPartyInvoice($first, 'PI-ALPHA', '2026-08-22', 1);
        $this->addPartyInvoice($first, 'PI-BETA', null, 2);
        $second = $this->createBooking();
        $this->addPartyInvoice($second, 'PI-GAMMA', null, 1);
        $this->createBooking();

        $shown = fn (string $keyword = '', string $global = '') => collect($this->searchList('freight-export-bookings', 'party_invoice_no', $keyword, $global))
            ->pluck('party_invoice_no')
            ->all();

        $this->assertEqualsCanonicalizing(["\u{2014}", 'PI-ALPHA, PI-BETA', 'PI-GAMMA'], $shown());
        $this->assertSame(['PI-ALPHA, PI-BETA'], $shown('beta'));
        $this->assertSame(['PI-GAMMA'], $shown('', 'GAMMA'));
    }

    public function test_bill_print_lists_all_export_bl_and_shipping_bill_numbers_and_dates(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $this->addDocuments($booking, [
            ['export_bl', 'BL-0001', '2026-08-22'],
            ['export_bl', 'BL-0002', '2026-08-23'],
            ['shipping_bill', 'SB-0001', '2026-09-01'],
            ['shipping_bill', 'SB-0002', null],
        ]);
        $bill = $booking->bills()->create([
            'bill_no'          => 'FEB-BILL-2026-0020',
            'bill_type'        => 'Customer',
            'bill_date'        => '2026-11-08',
            'currency'         => 'BDT',
            'total_amount'     => 500,
            'total_bdt_amount' => 500,
            'status'           => 'Draft',
        ]);

        $this->get(route('nas-freights.freight-export-booking-bills.print', $bill->id))
            ->assertOk()
            ->assertSee('BL-0001, BL-0002')
            ->assertSee('22.08.2026, 23.08.2026')
            ->assertSee('SB-0001, SB-0002')
            ->assertSee('01.09.2026');
    }

    public function test_document_numbers_are_joined_skip_empty_numbers_and_are_cut_to_the_limit(): void
    {
        $booking = $this->createBooking();
        $this->addDocuments($booking, [
            ['export_bl', str_repeat('A', 60), null],
            ['export_bl', null, '2026-01-01'],
            ['export_bl', str_repeat('B', 60), '2026-01-02'],
        ]);
        $booking = $booking->fresh();

        $this->assertSame(str_repeat('A', 60).', '.str_repeat('B', 60), $booking->documentNumbers('export_bl'));
        $this->assertSame(100, mb_strlen($booking->documentNumbers('export_bl', 100)));
        $this->assertSame('', $booking->documentNumbers('exp'));
        $this->assertSame('01.01.2026, 02.01.2026', $booking->documentDates('export_bl'));
        $this->assertSame('', $booking->documentDates('exp'));
    }

    public function test_expense_save_copies_every_bl_and_sb_number_cut_to_one_hundred_characters(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $this->addDocuments($booking, [
            ['export_bl', 'BL-1', null],
            ['export_bl', 'BL-2', '2026-09-01'],
            ['shipping_bill', str_repeat('S', 70), null],
            ['shipping_bill', str_repeat('T', 70), null],
        ]);
        $headId = DB::table('nas_freights_expense_heads')->insertGetId([
            'name' => 'Wharf', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $payload = ['date' => '2026-09-02', 'rows' => [['expense_head_id' => $headId, 'expense_amount' => 100, 'approved_amount' => 100]]];

        $this->putJson(route('nas-freights.freight-export-bookings.expense.update', $booking), $payload)->assertOk();

        $expense = DB::table('nas_freights_freight_booking_expenses')->where('booking_id', $booking->id)->first();
        $this->assertSame('BL-1, BL-2', $expense->bl_no);
        $this->assertSame(100, mb_strlen($expense->invoice_no));
        $this->assertStringStartsWith(str_repeat('S', 70).', ', $expense->invoice_no);
    }

    public function test_edit_page_header_links_to_the_show_page_when_user_can_view(): void
    {
        $this->withSession($this->sessionWithBranch());
        $booking = $this->createBooking();
        $viewLink = 'href="'.route('nas-freights.freight-export-bookings.show', $booking->id).'" class="btn btn-sm btn-outline-info"';

        $this->get(route('nas-freights.freight-export-bookings.edit', $booking->id))
            ->assertOk()
            ->assertSee($viewLink, false)
            ->assertSeeInOrder([$viewLink, 'Back To List'], false);
    }

    public function test_edit_page_header_hides_the_show_link_when_user_cannot_view(): void
    {
        $this->withSession($this->sessionWithBranch());
        $booking = $this->createBooking();

        $editOnlyUser = new class extends User
        {
            public function hasPermission(string $permission): bool
            {
                return $permission !== 'freight.export-booking.view' && parent::hasPermission($permission);
            }
        };
        $editOnlyUser->setRawAttributes(User::first()->getAttributes(), true);
        $editOnlyUser->exists = true;
        $this->actingAs($editOnlyUser);

        $this->get(route('nas-freights.freight-export-bookings.edit', $booking->id))
            ->assertOk()
            ->assertDontSee('href="'.route('nas-freights.freight-export-bookings.show', $booking->id).'" class="btn btn-sm btn-outline-info"', false)
            ->assertSee('Back To List');
    }

    public function test_create_page_header_has_no_show_link(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->get(route('nas-freights.freight-export-bookings.create'))
            ->assertOk()
            ->assertDontSee('btn btn-sm btn-outline-info', false)
            ->assertSee('Back To List');
    }

    public function test_expense_save_for_a_booking_without_numbers_keeps_the_columns_empty(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking();
        $headId = DB::table('nas_freights_expense_heads')->insertGetId([
            'name' => 'Wharf', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $payload = ['date' => '2026-09-02', 'rows' => [['expense_head_id' => $headId, 'expense_amount' => 50]]];

        $this->putJson(route('nas-freights.freight-export-bookings.expense.update', $booking), $payload)->assertOk();

        $expense = DB::table('nas_freights_freight_booking_expenses')->where('booking_id', $booking->id)->first();
        $this->assertNotNull($expense);
        $this->assertEmpty($expense->bl_no);
        $this->assertEmpty($expense->invoice_no);
    }

    /**
     * Rows of one list for a header search box (or the top Search box), sending the columns the
     * view sends.
     *
     * @return array<int, array<string, mixed>>
     */
    private function searchList(string $list, string $column = '', string $keyword = '', string $global = ''): array
    {
        $names = [
            'freight-export-bookings'      => ['export_booking_no', 'booking_date', 'customer_name', 'party_bill_ref_no', 'party_bill_date', 'party_invoice_no', 'export_bl_no', 'service_type', 'route'],
            'freight-export-booking-bills' => ['bill_no', 'bill_date', 'booking_no', 'customer_name'],
        ][$list];

        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('nas-freights.'.$list.'.index', [
                'draw'    => 1,
                'start'   => 0,
                'length'  => 15,
                'columns' => array_map(fn (string $name) => [
                    'data'       => $name,
                    'name'       => $name,
                    'searchable' => 'true',
                    'orderable'  => 'false',
                    'search'     => ['value' => $name === $column ? $keyword : '', 'regex' => 'false'],
                ], $names),
                'search' => ['value' => $global, 'regex' => 'false'],
            ]))
            ->assertOk()
            ->assertJsonMissingPath('error')
            ->json('data');
    }

    /**
     * Two bookings with one bill each; only the first one is what the searches below look for.
     */
    private function createSearchableBookings(): void
    {
        foreach ([
            ['NAS EXP26017', 'NOVARTIS  LIMITED', '2026-08-20', 'Dhaka', 'Hamburg', 'ALPHA', '_PJ'],
            ['NASEXP26002', 'Square Ltd', '2026-01-05', 'Chattogram', 'Dubai', 'BETA', null],
        ] as [$jobNo, $customer, $date, $pol, $pod, $key, $suffix]) {
            $customerId = DB::table('nas_freights_customers')->insertGetId(['customer_id' => 'CUS-'.$key, 'name' => $customer]);

            $booking = $this->createBooking([
                'export_booking_no' => $jobNo, 'customer_id' => $customerId, 'booking_date' => $date,
                'party_bill_ref_no' => 'REF-'.$key, 'party_bill_date' => $date, 'pol' => $pol, 'pod' => $pod,
                'service_type'      => $key === 'ALPHA' ? 'Air' : 'Sea',
            ]);
            $this->addDocuments($booking, [['export_bl', 'BL-'.$key, null]]);
            $booking->bills()->create([
                'branch_id' => 1, 'bill_no' => 'FEB-'.$key, 'bill_prefix_job' => $suffix, 'bill_type' => 'Customer',
                'bill_date' => $date, 'currency' => 'BDT', 'total_amount' => 1, 'total_bdt_amount' => 1,
            ]);
        }
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function bookingSearchProvider(): array
    {
        return [
            'job no'                     => ['export_booking_no', '26017'],
            'job no without its space'   => ['export_booking_no', 'nasexp26017'],
            'date as shown'              => ['booking_date', '20 Aug 2026'],
            'date month'                 => ['booking_date', 'aug'],
            'date as stored'             => ['booking_date', '2026-08'],
            'customer with double space' => ['customer_name', 'novartis limited'],
            'party bill ref no'          => ['party_bill_ref_no', 'alpha'],
            'party bill ref date'        => ['party_bill_date', '20 Aug'],
            'export bl no'               => ['export_bl_no', 'bl-alpha'],
            'service'                    => ['service_type', 'air'],
            'pol'                        => ['route', 'dhaka'],
            'pod'                        => ['route', 'hamb'],
            'route with arrow'           => ['route', 'Dhaka → Hamburg'],
            'route with typed arrow'     => ['route', 'dhaka->ham'],
        ];
    }

    #[DataProvider('bookingSearchProvider')]
    public function test_booking_list_column_search(string $column, string $keyword): void
    {
        $this->withSession($this->sessionWithBranch());
        $this->createSearchableBookings();

        $this->assertSame(['NAS EXP26017'], array_column($this->searchList('freight-export-bookings', $column, $keyword), 'export_booking_no'));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function billSearchProvider(): array
    {
        return [
            'bill no'                    => ['bill_no', 'alpha'],
            'bill date as shown'         => ['bill_date', '20 Aug 2026'],
            'bill date as stored'        => ['bill_date', '2026-08'],
            'job no'                     => ['booking_no', '26017'],
            'job no with suffix'         => ['booking_no', 'nasexp26017_pj'],
            'customer with double space' => ['customer_name', 'novartis limited'],
        ];
    }

    #[DataProvider('billSearchProvider')]
    public function test_bill_list_column_search(string $column, string $keyword): void
    {
        $this->withSession($this->sessionWithBranch());
        $this->createSearchableBookings();

        $this->assertSame(['FEB-ALPHA'], array_column($this->searchList('freight-export-booking-bills', $column, $keyword), 'bill_no'));
    }

    public function test_top_search_box_finds_shown_dates_and_names_on_both_lists(): void
    {
        $this->withSession($this->sessionWithBranch());
        $this->createSearchableBookings();

        foreach (['20 Aug 2026', 'novartis', 'NASEXP26017'] as $keyword) {
            $this->assertSame(['NAS EXP26017'], array_column($this->searchList('freight-export-bookings', global: $keyword), 'export_booking_no'), $keyword);
            $this->assertSame(['FEB-ALPHA'], array_column($this->searchList('freight-export-booking-bills', global: $keyword), 'bill_no'), $keyword);
        }
    }

    public function test_route_column_is_searchable_in_the_booking_list_view(): void
    {
        $this->withSession($this->sessionWithBranch());

        $html = $this->get(route('nas-freights.freight-export-bookings.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression("/name: 'route',\s*orderable: false\s*\}/", $html);
    }

    public function test_store_rejects_a_party_bill_ref_no_and_party_invoice_no_already_used(): void
    {
        $this->withSession($this->sessionWithBranch());

        $other = $this->createBooking(['party_bill_ref_no' => 'REF-1']);
        $this->addPartyInvoice($other, 'PI-1', null, 1);

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload([
            'party_bill_ref_no' => ' REF-1 ',
            'party_documents'   => [$this->partyDocument(['party_invoice' => ['PI-1']])],
        ]))->assertSessionHasErrors([
            'party_bill_ref_no'                  => 'Party Bill Ref No "REF-1" is already used.',
            'party_documents.0.party_invoice.no' => 'Party Document 1 Party Invoice No "PI-1" is already used.',
        ]);

        $this->assertSame(1, NasFreightsFreightExportBooking::count());
    }

    public function test_update_keeps_duplicates_saved_earlier_while_they_are_unchanged(): void
    {
        $this->withSession($this->sessionWithBranch());

        $other = $this->createBooking(['party_bill_ref_no' => 'REF-1']);
        $this->addPartyInvoice($other, 'PI-1', null, 1);

        $booking = $this->createBooking(['party_bill_ref_no' => 'REF-1']);
        $this->addPartyInvoice($booking, 'PI-1', '2026-09-01', 1);
        $this->addPartyInvoice($booking, 'PI-1', '2026-09-02', 2);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), $this->bookingPayload([
            'party_bill_ref_no' => 'REF-1',
            'party_documents'   => [
                $this->partyDocument(['party_invoice' => ['PI-1', '2026-09-01']]),
                $this->partyDocument(['party_invoice' => ['PI-1', '2026-09-02']]),
            ],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(['PI-1', 'PI-1'], $booking->partyInvoices()->pluck('invoice_no')->all());

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), $this->bookingPayload([
            'party_bill_ref_no' => 'REF-1',
            'party_documents'   => [
                $this->partyDocument(['party_invoice' => ['PI-1', '2026-09-01']]),
                $this->partyDocument(['party_invoice' => ['PI-1', '2026-09-02']]),
                $this->partyDocument(['party_invoice' => ['PI-1', '2026-09-03']]),
            ],
        ]))->assertSessionHasErrors(['party_documents.2.party_invoice.no']);
    }

    public function test_update_rejects_a_party_bill_ref_no_and_party_invoice_no_changed_to_used_ones(): void
    {
        $this->withSession($this->sessionWithBranch());

        $other = $this->createBooking(['party_bill_ref_no' => 'REF-1']);
        $this->addPartyInvoice($other, 'PI-1', null, 1);

        $booking = $this->createBooking(['party_bill_ref_no' => 'REF-2']);
        $this->addPartyInvoice($booking, 'PI-2', null, 1);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), $this->bookingPayload([
            'party_bill_ref_no' => 'REF-1',
            'party_documents'   => [$this->partyDocument(['party_invoice' => ['PI-1']])],
        ]))->assertSessionHasErrors(['party_bill_ref_no', 'party_documents.0.party_invoice.no']);

        $this->assertSame('REF-2', $booking->fresh()->party_bill_ref_no);
        $this->assertSame(['PI-2'], $booking->partyInvoices()->pluck('invoice_no')->all());
    }

    public function test_store_rejects_one_party_invoice_no_in_two_different_party_documents(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload([
            'party_documents' => [
                $this->partyDocument(['party_invoice' => ['PI-1', '2026-09-01']]),
                $this->partyDocument(['party_invoice' => ['pi-1', '2026-09-02']]),
            ],
        ]))->assertSessionHasErrors([
            'party_documents.0.party_invoice.no' => 'Party Document 1 Party Invoice No "PI-1" is repeated in this booking/job.',
            'party_documents.1.party_invoice.no' => 'Party Document 2 Party Invoice No "pi-1" is repeated in this booking/job.',
        ]);

        $this->assertSame(0, NasFreightsFreightExportBooking::count());
    }

    public function test_form_shows_a_used_party_invoice_no_error_under_its_field(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->addPartyInvoice($this->createBooking(), 'PI-1', null, 1);

        $this->from(route('nas-freights.freight-export-bookings.create'))
            ->followingRedirects()
            ->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload([
                'party_documents' => [$this->partyDocument(['party_invoice' => ['PI-1']])],
            ]))
            ->assertOk()
            ->assertSee('aria-describedby="pd0PartyInvoiceNoError"', false)
            ->assertSee('id="pd0PartyInvoiceNoError"', false);
    }

    public function test_new_booking_offers_only_the_four_service_types_and_preselects_none(): void
    {
        $this->withSession($this->sessionWithBranch());

        $html = $this->get(route('nas-freights.freight-export-bookings.create'))->assertOk()->getContent();
        preg_match('#<select id="fbServiceType".*?</select>#s', $html, $select);
        preg_match_all('/value="([^"]*)"/', $select[0], $values);

        $this->assertSame(['', 'Air', 'Sea', 'By Road', 'Others'], $values[1]);
        $this->assertStringNotContainsString('selected', $select[0]);
    }

    public function test_store_accepts_the_four_service_types_and_refuses_an_old_one(): void
    {
        $this->withSession($this->sessionWithBranch());

        foreach (NasFreightsFreightExportBooking::serviceTypes() as $index => $serviceType) {
            $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload([
                'service_type'      => $serviceType,
                'party_bill_ref_no' => 'PB-'.$index,
            ]))->assertSessionHasNoErrors();
        }

        $this->from(route('nas-freights.freight-export-bookings.create'))
            ->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload(['service_type' => 'FCL']))
            ->assertSessionHasErrors(['service_type' => 'The selected Service Type/Mode is invalid.']);

        $this->assertSame(['Air', 'Sea', 'By Road', 'Others'], NasFreightsFreightExportBooking::orderBy('id')->pluck('service_type')->all());
    }

    public function test_saved_old_service_type_stays_selected_and_survives_an_update(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['service_type' => 'Handling']);

        $html = $this->get(route('nas-freights.freight-export-bookings.edit', $booking->id))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="Handling"\s+selected>/', $html);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), $this->bookingPayload([
            'service_type' => 'Handling',
        ]))->assertSessionHasNoErrors();

        $this->assertSame('Handling', $booking->fresh()->service_type);
    }

    public function test_update_refuses_an_old_service_type_the_booking_does_not_hold(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['service_type' => 'Sea']);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), $this->bookingPayload([
            'service_type' => 'FCL',
        ]))->assertSessionHasErrors('service_type');

        $this->assertSame('Sea', $booking->fresh()->service_type);
    }

    public function test_an_incoterm_is_added_from_the_form_and_saved_on_a_booking(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->postJson(route('nas-freights.freight-export-bookings.quick-store-incoterm'), ['name' => ' dat '])
            ->assertOk()
            ->assertJsonPath('name', 'DAT');

        $this->assertDatabaseHas('nas_freights_lookups', ['type' => 'export_incoterm', 'name' => 'DAT', 'sort_order' => 12]);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'nas_freights_lookup', 'description' => 'Created export Incoterm: DAT']);

        $this->get(route('nas-freights.freight-export-bookings.create'))
            ->assertOk()
            ->assertSee('data-lookup="incoterm"', false)
            ->assertSee('New Incoterm')
            ->assertSee('value="DAT"', false);

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload(['incoterms' => 'DAT']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('nas_freights_freight_export_bookings', ['incoterms' => 'DAT']);
    }

    public function test_an_incoterm_that_is_listed_empty_or_too_long_is_not_added(): void
    {
        $this->withSession($this->sessionWithBranch());

        foreach (['cif', ' CIF ', '', str_repeat('X', 21)] as $name) {
            $this->postJson(route('nas-freights.freight-export-bookings.quick-store-incoterm'), ['name' => $name])
                ->assertStatus(422)
                ->assertJsonValidationErrors('name');
        }

        $this->assertSame(11, DB::table('nas_freights_lookups')->count());
    }

    public function test_a_user_who_may_only_list_export_bookings_cannot_add_an_incoterm(): void
    {
        $this->actingAsUserWith(['freight.export-booking.list']);
        $this->withSession($this->sessionWithBranch());

        $this->postJson(route('nas-freights.freight-export-bookings.quick-store-incoterm'), ['name' => 'DAT'])
            ->assertForbidden();

        $this->assertSame(11, DB::table('nas_freights_lookups')->count());
    }

    public function test_a_user_who_may_edit_export_bookings_adds_an_incoterm(): void
    {
        $this->actingAsUserWith(['freight.export-booking.edit']);
        $this->withSession($this->sessionWithBranch());

        $this->postJson(route('nas-freights.freight-export-bookings.quick-store-incoterm'), ['name' => 'DAT'])
            ->assertOk();
    }

    public function test_a_saved_incoterm_that_is_not_listed_stays_on_its_own_booking_only(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['incoterms' => 'DDU']);
        $other = $this->createBooking(['incoterms' => 'CIF']);

        $html = $this->get(route('nas-freights.freight-export-bookings.edit', $booking->id))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="DDU"\s+selected>/', $html);
        $this->get(route('nas-freights.freight-export-bookings.create'))->assertOk()->assertDontSee('value="DDU"', false);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), $this->bookingPayload(['incoterms' => 'DDU']))
            ->assertSessionHasNoErrors();
        $this->assertSame('DDU', $booking->fresh()->incoterms);

        $this->put(route('nas-freights.freight-export-bookings.update', $other->id), $this->bookingPayload(['incoterms' => 'DDU']))
            ->assertSessionHasErrors('incoterms');
        $this->assertSame('CIF', $other->fresh()->incoterms);

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload(['incoterms' => 'DDU']))
            ->assertSessionHasErrors('incoterms');
    }

    private function addPort(LookupTypeEnum $type, string $name): void
    {
        NasFreightsLookup::create(['type' => $type, 'name' => $name]);
    }

    public function test_a_port_is_added_from_the_form_and_its_name_is_saved_on_the_booking(): void
    {
        $this->withSession($this->sessionWithBranch());

        $this->postJson(route('nas-freights.freight-export-bookings.quick-store-port', 'pol'), ['name' => ' dhaka  airport '])
            ->assertOk()
            ->assertJsonPath('name', 'DHAKA AIRPORT');
        $this->postJson(route('nas-freights.freight-export-bookings.quick-store-port', 'pod'), ['name' => 'Icd Embakasi, Kenya'])
            ->assertOk();

        $this->assertDatabaseHas('nas_freights_lookups', ['type' => 'export_pol', 'name' => 'DHAKA AIRPORT']);
        $this->assertDatabaseHas('nas_freights_lookups', ['type' => 'export_pod', 'name' => 'ICD EMBAKASI, KENYA']);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'nas_freights_lookup', 'description' => 'Created port: DHAKA AIRPORT']);

        $this->get(route('nas-freights.freight-export-bookings.create'))
            ->assertOk()
            ->assertSee('data-lookup="pol"', false)
            ->assertSee('data-lookup="pod"', false)
            ->assertSee('New Port of Loading')
            ->assertSee('value="DHAKA AIRPORT"', false);

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload(['pol' => 'DHAKA AIRPORT', 'pod' => 'ICD EMBAKASI, KENYA']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('nas_freights_freight_export_bookings', ['pol' => 'DHAKA AIRPORT', 'pod' => 'ICD EMBAKASI, KENYA']);
    }

    public function test_a_port_that_is_listed_empty_or_too_long_is_not_added(): void
    {
        $this->withSession($this->sessionWithBranch());
        $this->addPort(LookupTypeEnum::EXPORT_POL, 'CHITTAGONG');

        foreach (['chittagong', ' CHITTAGONG ', '', str_repeat('X', 101)] as $name) {
            $this->postJson(route('nas-freights.freight-export-bookings.quick-store-port', 'pol'), ['name' => $name])
                ->assertStatus(422)
                ->assertJsonValidationErrors('name');
        }

        $this->assertSame(1, NasFreightsLookup::where('type', LookupTypeEnum::EXPORT_POL)->count());

        // The same name may be in the other list.
        $this->postJson(route('nas-freights.freight-export-bookings.quick-store-port', 'pod'), ['name' => 'CHITTAGONG'])
            ->assertOk();
    }

    public function test_a_user_who_may_only_list_export_bookings_cannot_add_a_port(): void
    {
        $this->actingAsUserWith(['freight.export-booking.list']);
        $this->withSession($this->sessionWithBranch());

        $this->postJson(route('nas-freights.freight-export-bookings.quick-store-port', 'pol'), ['name' => 'DHAKA'])
            ->assertForbidden();

        $this->assertSame(0, NasFreightsLookup::where('type', LookupTypeEnum::EXPORT_POL)->count());
    }

    public function test_a_booking_takes_only_a_port_of_that_list(): void
    {
        $this->withSession($this->sessionWithBranch());
        $this->addPort(LookupTypeEnum::EXPORT_POL, 'CHITTAGONG');

        $this->post(route('nas-freights.freight-export-bookings.store'), $this->bookingPayload(['pol' => 'NOWHERE', 'pod' => 'CHITTAGONG']))
            ->assertSessionHasErrors(['pol', 'pod']);

        $this->assertSame(0, NasFreightsFreightExportBooking::count());
    }

    public function test_a_saved_port_that_is_not_listed_stays_on_its_own_booking_only(): void
    {
        $this->withSession($this->sessionWithBranch());

        $booking = $this->createBooking(['pol' => 'Chittagong', 'pod' => 'MAYANMAR']);
        $other = $this->createBooking();

        $html = $this->get(route('nas-freights.freight-export-bookings.edit', $booking->id))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="Chittagong"\s+selected>/', $html);
        $this->assertMatchesRegularExpression('/<option value="MAYANMAR"\s+selected>/', $html);
        $this->get(route('nas-freights.freight-export-bookings.create'))->assertOk()->assertDontSee('value="MAYANMAR"', false);

        $this->put(route('nas-freights.freight-export-bookings.update', $booking->id), $this->bookingPayload(['pol' => 'Chittagong', 'pod' => 'MAYANMAR']))
            ->assertSessionHasNoErrors();
        $this->assertSame('MAYANMAR', $booking->fresh()->pod);

        $this->put(route('nas-freights.freight-export-bookings.update', $other->id), $this->bookingPayload(['pod' => 'MAYANMAR']))
            ->assertSessionHasErrors('pod');
        $this->assertNull($other->fresh()->pod);
    }

    public function test_the_port_lists_are_filled_from_saved_bookings_without_the_misspelled_names(): void
    {
        $first = $this->createBooking(['pol' => 'Chittagong', 'pod' => 'KENYA']);
        $this->createBooking(['pol' => 'CHITTAGONG', 'pod' => 'MAYANMAR']);
        $this->createBooking(['pod' => 'YANGON, MYANMAR']);
        $migration = require database_path('migrations/2026_12_29_185959_fill_nas_freights_export_port_lookups.php');

        $migration->up();
        $migration->up();

        $this->assertSame(['CHITTAGONG'], NasFreightsLookup::names(LookupTypeEnum::EXPORT_POL)->all());
        $this->assertSame(['KENYA', 'YANGON, MYANMAR'], NasFreightsLookup::names(LookupTypeEnum::EXPORT_POD)->all());
        $this->assertSame('Chittagong', $first->fresh()->pol);
    }

    public function test_partial_jobs_are_numbered_after_the_parent_job(): void
    {
        $parent = $this->createBooking(['export_booking_no' => 'NF_EXDHK-2026-800500']);

        $first = $parent->createPartial();
        $second = $parent->createPartial();

        $this->assertSame('NF_EXDHK-2026-800500_PJ', $first->export_booking_no);
        $this->assertSame('NF_EXDHK-2026-800500_PJ1', $second->export_booking_no);
        $this->assertSame([1, 2], [$first->partial_seq, $second->partial_seq]);

        $first->delete();
        $this->assertSame('NF_EXDHK-2026-800500_PJ2', $parent->createPartial()->export_booking_no);

        $this->createBooking(['export_booking_no' => 'NF_EXDHK-2026-800500-PJ5']);
        $this->assertSame('NF_EXDHK-2026-800500_PJ6', $parent->nextPartialNo());
    }

    public function test_a_partial_job_copies_the_job_and_leaves_money_and_transport_behind(): void
    {
        $this->withSession($this->sessionWithBranch());
        $parent = $this->createBooking([
            'export_booking_no' => 'JOB-A', 'party_bill_ref_no' => 'PB-1', 'pol' => 'DHAKA', 'status' => 'Confirmed',
            'remarks'           => 'main job', 'transport_amount' => 500,
        ]);
        $parent->items()->create(['item_type' => 'container', 'container_size' => '20FT', 'container_no' => 'C-1', 'quantity' => 1]);
        $this->addPartyInvoice($parent, 'PI-1', '2026-08-01', 1);
        $this->addDocuments($parent, [['export_bl', 'BL-1', '2026-08-02']]);
        $parent->bills()->create([
            'bill_no'   => 'FEB-1', 'branch_id' => 1, 'bill_type' => 'Customer',
            'bill_date' => now()->toDateString(), 'status'    => 'Draft',
        ]);

        $response = $this->post(route('nas-freights.freight-export-bookings.partial.store', $parent->id));

        $partial = NasFreightsFreightExportBooking::where('parent_booking_id', $parent->id)->sole();
        $response->assertRedirect(route('nas-freights.freight-export-bookings.edit', $partial->id))
            ->assertSessionHas('success', 'Partial job JOB-A_PJ created. JOB-A now has 1 partial job. Review and adjust the cargo.');
        $this->assertSame(
            ['JOB-A_PJ', 'PB-1', 'DHAKA', 'Confirmed', 'main job'],
            [$partial->export_booking_no, $partial->party_bill_ref_no, $partial->pol, $partial->status, $partial->remarks],
        );
        $this->assertEquals(0, $partial->transport_amount);
        $this->assertSame(['C-1'], $partial->items()->pluck('container_no')->all());
        $this->assertSame($this->partyDocumentLines($parent), $this->partyDocumentLines($partial));
        $this->assertSame(0, $partial->bills()->count());
        $this->assertSame(1, $parent->items()->count());
    }

    public function test_a_partial_job_is_refused_for_a_partial_job_and_for_another_branch(): void
    {
        $this->withSession($this->sessionWithBranch());
        $partial = $this->createBooking()->createPartial();
        $unlinked = $this->createBooking(['export_booking_no' => 'OLD-1_PJ']);
        $other = $this->createBooking(['branch_id' => 2]);

        foreach ([$partial, $unlinked] as $job) {
            $this->post(route('nas-freights.freight-export-bookings.partial.store', $job->id))
                ->assertRedirect(route('nas-freights.freight-export-bookings.show', $job->id))
                ->assertSessionHas('error');
        }

        $this->post(route('nas-freights.freight-export-bookings.partial.store', $other->id))->assertNotFound();
        $this->assertSame(1, NasFreightsFreightExportBooking::whereNotNull('parent_booking_id')->count());
    }

    public function test_a_partial_job_needs_the_create_permission(): void
    {
        $this->actingAsUserWith(['freight.export-booking.view', 'freight.export-booking.edit']);
        $this->withSession($this->sessionWithBranch());
        $parent = $this->createBooking();

        $this->post(route('nas-freights.freight-export-bookings.partial.store', $parent->id))->assertForbidden();

        $this->assertSame(0, $parent->partials()->count());
    }

    public function test_a_partial_job_family_may_share_the_party_references(): void
    {
        $this->withSession($this->sessionWithBranch());
        $parent = $this->createBooking(['party_bill_ref_no' => 'PB-1']);
        $this->addPartyInvoice($parent, 'PI-1', '2026-08-01', 1);
        $partial = $parent->createPartial();
        $parent->update(['party_bill_ref_no' => 'PB-2']);
        $parent->partyInvoices()->update(['invoice_no' => 'PI-2']);
        $taken = [
            'party_bill_ref_no' => 'PB-2',
            'party_documents'   => [$this->partyDocument(['party_invoice' => ['PI-2']])],
        ];

        $this->put(route('nas-freights.freight-export-bookings.update', $partial->id), $this->bookingPayload($taken))
            ->assertSessionHasNoErrors();

        $this->put(route('nas-freights.freight-export-bookings.update', $this->createBooking()->id), $this->bookingPayload($taken))
            ->assertSessionHasErrors(['party_bill_ref_no', 'party_documents.0.party_invoice.no']);
    }

    public function test_a_partial_job_number_follows_the_parent_job_number(): void
    {
        $this->withSession($this->sessionWithBranch());
        $parent = $this->createBooking(['export_booking_no' => 'JOB-A']);
        $first = $parent->createPartial();
        $second = $parent->createPartial();
        $unlinked = $this->createBooking(['export_booking_no' => 'JOB-A-PJ7']);
        $this->createBooking(['export_booking_no' => 'JOB-B_PJ1']);
        $rename = fn (NasFreightsFreightExportBooking $job, string $number) => $this->put(
            route('nas-freights.freight-export-bookings.update', $job->id),
            $this->bookingPayload(['export_booking_no' => $number]),
        );

        $rename($first, 'JOB-X')->assertSessionHasErrors(['export_booking_no' => 'A partial job number cannot be changed. Change the parent job number.']);
        $rename($parent, 'JOB-B')->assertSessionHasErrors(['export_booking_no' => 'Partial job number JOB-B_PJ1 is already used.']);
        $rename($parent, 'JOB-C')->assertSessionHasNoErrors();

        $this->assertSame(
            ['JOB-C', 'JOB-C_PJ', 'JOB-C_PJ1', 'JOB-C-PJ7'],
            collect([$parent, $first, $second, $unlinked])->map(fn ($job) => $job->fresh()->export_booking_no)->all(),
        );
    }

    public function test_a_parent_job_with_partial_jobs_cannot_be_deleted(): void
    {
        $this->withSession($this->sessionWithBranch());
        $parent = $this->createBooking();
        $partial = $parent->createPartial();

        $this->deleteJson(route('nas-freights.freight-export-bookings.destroy', $parent->id))
            ->assertStatus(422)
            ->assertJsonPath('message', 'This booking/job has 1 partial job, so it cannot be deleted. Delete the partial jobs first.');
        $this->deleteJson(route('nas-freights.freight-export-bookings.destroy', $partial->id))->assertOk();
        $this->deleteJson(route('nas-freights.freight-export-bookings.destroy', $parent->id))->assertOk();
    }

    public function test_the_job_pages_show_the_partial_job_options(): void
    {
        $this->withSession($this->sessionWithBranch());
        $parent = $this->createBooking(['export_booking_no' => 'JOB-A']);
        $show = route('nas-freights.freight-export-bookings.show', $parent->id);

        $this->get($show)->assertOk()->assertSee('Create Partial Job')->assertSee('No partial jobs yet.');

        $partial = $parent->createPartial();

        $this->get($show)
            ->assertSee('data-next="JOB-A_PJ1"', false)
            ->assertSee(route('nas-freights.freight-export-bookings.show', $partial->id), false);
        $this->get(route('nas-freights.freight-export-bookings.edit', $parent->id))
            ->assertOk()
            ->assertSee('Unsaved changes on this page are not copied.');
        $this->get(route('nas-freights.freight-export-bookings.show', $partial->id))
            ->assertOk()
            ->assertSee('This is a partial job of')
            ->assertSee('Parent JOB-A')
            ->assertDontSee('Create Partial Job');
        $this->get(route('nas-freights.freight-export-bookings.edit', $partial->id))
            ->assertOk()
            ->assertSee('Follows the parent job.')
            ->assertDontSee('Create Partial Job');
    }

    public function test_the_migration_links_old_partial_job_numbers_to_their_parent_job(): void
    {
        $parent = $this->createBooking(['export_booking_no' => 'JOB-A']);
        $first = $this->createBooking(['export_booking_no' => 'JOB-A_PJ']);
        $third = $this->createBooking(['export_booking_no' => 'JOB-A-PJ2']);
        $orphan = $this->createBooking(['export_booking_no' => 'JOB-GONE_PJ']);
        $otherBranch = $this->createBooking(['export_booking_no' => 'JOB-A_PJ1', 'branch_id' => 2]);
        $migration = require database_path('migrations/2026_12_30_195845_link_existing_partial_nas_freights_export_bookings.php');

        $migration->up();
        $migration->up();

        $this->assertSame([$parent->id, 1], [$first->fresh()->parent_booking_id, $first->fresh()->partial_seq]);
        $this->assertSame([$parent->id, 3], [$third->fresh()->parent_booking_id, $third->fresh()->partial_seq]);
        $this->assertNull($orphan->fresh()->parent_booking_id);
        $this->assertNull($otherBranch->fresh()->parent_booking_id);
        $this->assertNull($parent->fresh()->parent_booking_id);
    }
}
