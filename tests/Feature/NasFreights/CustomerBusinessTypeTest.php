<?php

namespace Tests\Feature\NasFreights;

use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\User;
use App\Services\Accounting\PartyDirectory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\CreatesLookupsTable;
use Tests\TestCase;

/**
 * NAS Freights customers belong to one business type. A name is unique inside its type, and each
 * business offers and accepts only its own customers. Old customers have no type and stay usable.
 */
class CustomerBusinessTypeTest extends TestCase
{
    use CreatesLookupsTable;

    private const MIGRATION = 'migrations/2026_12_20_214200_add_business_type_to_nas_freights_customers_table.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createActivityLogTable();
        $this->createSchema();
        $this->createLookupsTable();

        $user = User::create(['name' => 'Super User', 'username' => 'super', 'password' => 'secret-pass', 'is_active' => true]);
        $user->forceFill(['is_super' => true])->save();

        $this->actingAs($user)->withSession([
            'active_company_id'        => 1,
            'active_company_slug'      => 'nas-freights',
            'active_company_name'      => 'NAS Freights',
            'active_company_type'      => 'freight',
            'nas_freights_branch_id'   => 1,
            'nas_freights_branch_name' => 'Corporate',
            'nas_freights_branch_code' => 'COR',
        ]);
    }

    /**
     * The full migration chain is MySQL-only.
     */
    private function createSchema(): void
    {
        $this->createCompaniesTable();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('email')->nullable();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_super')->default(false);
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('nas_freights_customers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('id_prefix')->nullable();
            $table->string('customer_group')->nullable();
            $table->string('customer_id')->nullable();
            $table->string('name');
            $table->string('mushak_customer_name')->nullable();
            $table->string('owner_name')->nullable();
            $table->text('address')->nullable();
            $table->text('mushak_address')->nullable();
            foreach (['phone', 'fax', 'mobile', 'email', 'sales_person', 'customer_account', 'vat_id',
                'identity_type', 'tin_bin_nid', 'contact_person_details', 'country', 'division', 'district',
                'city', 'region', 'customer_id_reference', 'postal_code', 'pay_type', 'portal_password',
                'status', 'taxscope', 'prefix'] as $column) {
                $table->string($column)->nullable();
            }
            foreach (['discount', 'commission', 'credit_limit', 'limit_days', 'security_deposit', 'maturity_days'] as $column) {
                $table->decimal($column, 15, 2)->default(0);
            }
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        $this->migration()->up();

        foreach (['nas_freights_bookings', 'nas_freights_customer_bills', 'nas_freights_freight_bookings', 'nas_freights_freight_export_bookings'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->string('status')->nullable();
                $table->string('export_booking_no')->nullable();
                $table->timestamps();
            });
        }

        Schema::create('nas_freights_rfqs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('type');
            $table->timestamps();
        });

        Schema::create('nas_freights_booking_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('booking_id')->nullable();
            $table->string('status')->nullable();
        });

        Schema::create('nas_freights_suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('company_name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    private function migration(): object
    {
        return require database_path(self::MIGRATION);
    }

    private function makeCustomer(string $name, ?string $type = null, int $branchId = 1, array $attributes = []): NasFreightsCustomer
    {
        $next = (int) DB::table('nas_freights_customers')->max('id') + 1;

        return NasFreightsCustomer::create($attributes + [
            'branch_id'     => $branchId,
            'business_type' => $type,
            'id_prefix'     => 'CUS-',
            'customer_id'   => 'CUS-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT),
            'name'          => $name,
            'status'        => 'Active',
        ]);
    }

    private function storeCustomer(string $name, ?string $type)
    {
        return $this->postJson(route('nas-freights.stakeholders.customers.store'), array_filter(
            ['id_prefix' => 'CUS-', 'name' => $name, 'business_type' => $type],
            fn ($value)  => $value !== null,
        ));
    }

    private function updateCustomer(NasFreightsCustomer $customer, array $data)
    {
        return $this->putJson(route('nas-freights.stakeholders.customers.update', $customer->id), $data + ['name' => $customer->name]);
    }

    private function recordFor(string $source, NasFreightsCustomer $customer): void
    {
        [$table, $extra] = [
            'transport booking' => ['nas_freights_bookings', []],
            'customer bill'     => ['nas_freights_customer_bills', []],
            'import booking'    => ['nas_freights_freight_bookings', []],
            'import RFQ'        => ['nas_freights_rfqs', ['type' => 'import']],
            'export booking'    => ['nas_freights_freight_export_bookings', []],
            'export RFQ'        => ['nas_freights_rfqs', ['type' => 'export']],
        ][$source];

        DB::table($table)->insert(['customer_id' => $customer->id] + $extra);
    }

    public function test_the_migration_keeps_old_rows_untyped_and_can_be_reversed(): void
    {
        $this->migration()->down();
        $this->assertFalse(Schema::hasColumn('nas_freights_customers', 'business_type'));

        DB::table('nas_freights_customers')->insert([['branch_id' => 1, 'name' => 'Twin'], ['branch_id' => 1, 'name' => 'Twin']]);
        $this->migration()->up();

        $this->assertSame([null, null], DB::table('nas_freights_customers')->pluck('business_type')->all());
    }

    public function test_a_new_customer_needs_a_known_business_type(): void
    {
        $this->storeCustomer('Acme', null)->assertJsonValidationErrors(['business_type' => 'Select a business type.']);
        $this->storeCustomer('Acme', 'warehouse')->assertJsonValidationErrors('business_type');

        $this->assertDatabaseCount('nas_freights_customers', 0);
    }

    public function test_a_new_customer_is_saved_with_its_type(): void
    {
        $this->storeCustomer('  Acme   Trading  ', 'import')->assertOk();

        $this->assertDatabaseHas('nas_freights_customers', ['name' => 'Acme Trading', 'business_type' => 'import', 'branch_id' => 1]);
    }

    public function test_a_name_is_blocked_in_the_same_business_type_whatever_the_spacing_and_case(): void
    {
        $existing = $this->makeCustomer('Acme  Trading', 'import');

        $this->storeCustomer('ACME trading', 'import')
            ->assertJsonValidationErrors(['name' => "{$existing->customer_id} already has this name in Import."]);

        $this->assertDatabaseCount('nas_freights_customers', 1);
    }

    public function test_a_name_held_by_an_old_untyped_customer_is_blocked_and_says_to_set_its_type(): void
    {
        $old = $this->makeCustomer('Acme');

        $this->storeCustomer('acme', 'export')->assertJsonValidationErrors([
            'name' => "{$old->customer_id} already has this name and no business type. Edit that customer and set its type.",
        ]);

        $this->assertDatabaseCount('nas_freights_customers', 1);
    }

    public function test_a_name_may_be_used_once_in_each_type_and_again_in_another_branch(): void
    {
        $this->makeCustomer('Acme', 'transport');
        $this->makeCustomer('Acme', 'export', 2);

        $this->storeCustomer('Acme', 'export')->assertOk();
        $this->storeCustomer('Acme', 'import')->assertOk();

        $this->assertDatabaseCount('nas_freights_customers', 4);
    }

    public function test_an_old_customer_can_be_edited_without_a_type(): void
    {
        $old = $this->makeCustomer('Acme');

        $this->updateCustomer($old, ['mobile' => '01700000000', 'business_type' => ''])->assertOk();

        $this->assertNull($old->fresh()->business_type);
        $this->assertSame('01700000000', $old->fresh()->mobile);
    }

    public function test_old_duplicate_names_stay_editable(): void
    {
        $first = $this->makeCustomer('Acme');
        $this->makeCustomer('Acme');

        $this->updateCustomer($first, ['mobile' => '01700000000'])->assertOk();
    }

    public function test_two_old_rows_with_one_name_can_be_given_different_types(): void
    {
        $first = $this->makeCustomer('Acme');
        $second = $this->makeCustomer('Acme');
        $third = $this->makeCustomer('acme');

        $this->updateCustomer($first, ['business_type' => 'transport'])->assertOk();
        $this->updateCustomer($second, ['business_type' => 'transport'])
            ->assertJsonValidationErrors(['name' => "{$first->customer_id} already has this name in Transport."]);
        $this->updateCustomer($third, ['business_type' => 'export'])->assertOk();

        $this->assertNull($second->fresh()->business_type);
    }

    public function test_renaming_to_a_taken_name_is_blocked(): void
    {
        $this->makeCustomer('Acme', 'import');
        $this->makeCustomer('Old Name');
        $import = $this->makeCustomer('Beta', 'import');
        $export = $this->makeCustomer('Gamma', 'export');
        $untyped = $this->makeCustomer('Delta');

        $this->updateCustomer($import, ['name' => 'Acme', 'business_type' => 'import'])->assertJsonValidationErrors('name');
        $this->updateCustomer($import, ['name' => 'Old Name', 'business_type' => 'import'])->assertJsonValidationErrors('name');
        // An untyped customer shows in every picker, so no other customer may hold its new name.
        $this->updateCustomer($untyped, ['name' => 'Acme'])->assertJsonValidationErrors('name');
        $this->updateCustomer($export, ['name' => 'Acme', 'business_type' => 'export'])->assertOk();
    }

    public function test_the_duplicate_check_uses_the_branch_of_the_customer_being_edited(): void
    {
        $this->makeCustomer('Acme', 'import', 2);
        $other = $this->makeCustomer('Beta', 'import', 2);

        $this->updateCustomer($other, ['name' => 'Acme', 'business_type' => 'import'])->assertJsonValidationErrors('name');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function recordSources(): array
    {
        return [
            'transport booking' => ['transport booking', 'transport'],
            'customer bill'     => ['customer bill', 'transport'],
            'import booking'    => ['import booking', 'import'],
            'import RFQ'        => ['import RFQ', 'import'],
            'export booking'    => ['export booking', 'export'],
            'export RFQ'        => ['export RFQ', 'export'],
        ];
    }

    #[DataProvider('recordSources')]
    public function test_a_type_can_be_set_only_to_the_business_that_holds_the_records(string $source, string $type): void
    {
        $customer = $this->makeCustomer('Acme');
        $this->recordFor($source, $customer);
        $wrong = $type === 'export' ? 'import' : 'export';

        $this->updateCustomer($customer, ['business_type' => $wrong])->assertJsonValidationErrors([
            'business_type' => 'This customer has '.ucfirst($type).' records, so the business type cannot be '.ucfirst($wrong).'.',
        ]);
        $this->assertNull($customer->fresh()->business_type);

        $this->updateCustomer($customer, ['business_type' => $type])->assertOk();
        $this->assertSame(CustomerBusinessTypeEnum::from($type), $customer->fresh()->business_type);
    }

    public function test_an_untyped_customer_used_by_two_businesses_stays_untyped(): void
    {
        $customer = $this->makeCustomer('Acme');
        $this->recordFor('transport booking', $customer);
        $this->recordFor('export booking', $customer);

        foreach (['transport', 'import', 'export'] as $type) {
            $this->updateCustomer($customer, ['business_type' => $type])->assertJsonValidationErrors('business_type');
        }

        $this->updateCustomer($customer, ['mobile' => '01700000000'])->assertOk();
        $this->assertNull($customer->fresh()->business_type);
    }

    public function test_a_type_once_set_cannot_be_cleared_and_is_kept_when_not_sent(): void
    {
        $customer = $this->makeCustomer('Acme', 'import');

        $this->updateCustomer($customer, ['business_type' => ''])
            ->assertJsonValidationErrors(['business_type' => 'The business type cannot be removed once it is set.']);
        $this->updateCustomer($customer, ['mobile' => '01700000000'])->assertOk();

        $this->assertSame(CustomerBusinessTypeEnum::IMPORT, $customer->fresh()->business_type);
    }

    public function test_a_typed_customer_without_records_can_change_type(): void
    {
        $customer = $this->makeCustomer('Acme', 'import');

        $this->updateCustomer($customer, ['business_type' => 'export'])->assertOk();

        $this->assertSame(CustomerBusinessTypeEnum::EXPORT, $customer->fresh()->business_type);
    }

    private function seedOneOfEach(): void
    {
        $this->makeCustomer('Haul Co', 'transport');
        $this->makeCustomer('Inbound Co', 'import');
        $this->makeCustomer('Outbound Co', 'export');
        $this->makeCustomer('Legacy Co');
    }

    /**
     * @return array<int, string>
     */
    private function listedNames(array $query): array
    {
        return $this->getJson(route('nas-freights.stakeholders.customers.index', $query), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('data.*.name');
    }

    public function test_each_tab_lists_only_its_own_customers(): void
    {
        $this->seedOneOfEach();

        $this->assertEqualsCanonicalizing(['Haul Co', 'Inbound Co', 'Outbound Co', 'Legacy Co'], $this->listedNames([]));
        $this->assertSame(['Haul Co'], $this->listedNames(['business_type' => 'transport']));
        $this->assertSame(['Inbound Co'], $this->listedNames(['business_type' => 'import']));
        $this->assertSame(['Outbound Co'], $this->listedNames(['business_type' => 'export']));
        $this->assertSame(['Legacy Co'], $this->listedNames(['business_type' => 'none']));
        $this->assertCount(4, $this->listedNames(['business_type' => 'warehouse']));
    }

    public function test_the_list_shows_the_type_as_text(): void
    {
        $this->makeCustomer('Haul Co', 'transport');
        $this->makeCustomer('Legacy Co');

        $badges = collect($this->getJson(route('nas-freights.stakeholders.customers.index'), ['X-Requested-With' => 'XMLHttpRequest'])->json('data'))
            ->mapWithKeys(fn ($row) => [$row['name'] => strip_tags($row['business_type_badge'])]);

        $this->assertSame('Transport', $badges['Haul Co']);
        $this->assertSame('Not set', $badges['Legacy Co']);
    }

    /**
     * @return array<string, array{array<string, string>, ?string}>
     */
    public static function customerPages(): array
    {
        return [
            'all'       => [[], null],
            'transport' => [['business_type' => 'transport'], 'transport'],
            'import'    => [['business_type' => 'import'], 'import'],
            'export'    => [['business_type' => 'export'], 'export'],
            'not set'   => [['business_type' => 'none'], 'none'],
        ];
    }

    #[DataProvider('customerPages')]
    public function test_the_page_marks_one_tab_and_one_sidebar_link(array $query, ?string $tab): void
    {
        $html = $this->get(route('nas-freights.stakeholders.customers.index', $query))
            ->assertOk()
            ->assertSee('id="cusBusinessType"', false)
            ->getContent();

        $page = new \DOMDocument;
        @$page->loadHTML($html);
        $xpath = new \DOMXPath($page);
        $url = route('nas-freights.stakeholders.customers.index', $query);

        $currentTabs = $xpath->query('//*[@id="customerTabs"]//a[@aria-current="page"]');
        $this->assertSame(1, $currentTabs->length);
        $this->assertSame($url, $currentTabs->item(0)->getAttribute('href'));

        // The only menu link to customers is under Stakeholders, whatever tab is open.
        $menuLinks = $xpath->query('//aside//a[contains(@href, "stakeholders/customers")]');
        $this->assertSame(1, $menuLinks->length);
        $this->assertSame(route('nas-freights.stakeholders.customers.index'), $menuLinks->item(0)->getAttribute('href'));
        $this->assertStringContainsString('active', $menuLinks->item(0)->getAttribute('class'));

        $preselected = in_array($tab, ['transport', 'import', 'export'], true) ? $tab : '';
        $this->assertStringContainsString("var tabBusinessType = '{$preselected}';", $html);
    }

    /**
     * @return array<string, array{string, array<string, string>, string}>
     */
    public static function pickers(): array
    {
        return [
            'transport booking' => ['nas-freights.bookings.search-customers', [], 'Haul Co'],
            'customer bill'     => ['nas-freights.customer-bills.search-customers', [], 'Haul Co'],
            'money receipt'     => ['nas-freights.transport-money-receipts.search-parties', [], 'Haul Co'],
            'customer due'      => ['nas-freights.due-lists.customer-search', [], 'Haul Co'],
            'import booking'    => ['nas-freights.freight-import-bookings.search-customers', [], 'Inbound Co'],
            'export booking'    => ['nas-freights.freight-export-bookings.search-customers', [], 'Outbound Co'],
            'import RFQ'        => ['nas-freights.rfqs.search-customers', ['type' => 'import'], 'Inbound Co'],
            'export RFQ'        => ['nas-freights.rfqs.search-customers', ['type' => 'export'], 'Outbound Co'],
        ];
    }

    #[DataProvider('pickers')]
    public function test_a_picker_offers_its_own_customers_and_the_untyped_ones(string $route, array $query, string $own): void
    {
        $this->seedOneOfEach();
        $rows = fn (array $json) => $json['results'] ?? $json;
        $names = fn (string $term) => collect($rows($this->getJson(route($route, $query + ['q' => $term]))->assertOk()->json()))
            ->map(fn ($row) => preg_match('/(Haul|Inbound|Outbound|Legacy) Co/', $row['text'], $found) ? $found[0] : $row['text'])
            ->sort()->values()->all();

        $expected = collect([$own, 'Legacy Co'])->sort()->values()->all();

        $this->assertSame($expected, $names(''));
        $this->assertSame($expected, $names('Co'), 'A name match must not bring in another business.');
        $this->assertSame($expected, $names('CUS-'), 'A code match must not bring in another business.');
    }

    /**
     * @return array<string, array{string, string, array<string, string>, string, string, ?string}>
     */
    public static function forms(): array
    {
        return [
            'transport booking, new'  => ['post', 'nas-freights.bookings.store', [], 'transport', 'export', null],
            'transport booking, edit' => ['put', 'nas-freights.bookings.update', [], 'transport', 'import', 'nas_freights_bookings'],
            'import booking, new'     => ['post', 'nas-freights.freight-import-bookings.store', [], 'import', 'export', null],
            'import booking, edit'    => ['put', 'nas-freights.freight-import-bookings.update', [], 'import', 'transport', 'nas_freights_freight_bookings'],
            'export booking, new'     => ['post', 'nas-freights.freight-export-bookings.store', [], 'export', 'import', null],
            'export booking, edit'    => ['put', 'nas-freights.freight-export-bookings.update', [], 'export', 'transport', 'nas_freights_freight_export_bookings'],
            'import RFQ, new'         => ['post', 'nas-freights.rfqs.store', ['type' => 'import'], 'import', 'export', null],
            'export RFQ, edit'        => ['put', 'nas-freights.rfqs.update', ['type' => 'export'], 'export', 'transport', 'nas_freights_rfqs'],
        ];
    }

    #[DataProvider('forms')]
    public function test_a_form_accepts_only_a_customer_of_its_business(string $method, string $route, array $data, string $own, string $other, ?string $table): void
    {
        $record = $table ? DB::table($table)->insertGetId($table === 'nas_freights_rfqs' ? ['type' => 'export'] : []) : null;
        $send = fn (int $customerId) => $this->json($method, route($route, $record ?? []), $data + ['customer_id' => $customerId]);

        // Other fields are left out on purpose: nothing is saved, and only the customer is looked at.
        $send($this->makeCustomer('Right Co', $own)->id)->assertStatus(422)->assertJsonMissingValidationErrors('customer_id');
        $send($this->makeCustomer('Legacy Co')->id)->assertStatus(422)->assertJsonMissingValidationErrors('customer_id');
        $send($this->makeCustomer('Wrong Co', $other)->id)->assertJsonValidationErrors([
            'customer_id' => 'The selected customer does not belong to '.ucfirst($own).'.',
        ]);
        $send(9999)->assertJsonValidationErrors('customer_id');
    }

    public function test_an_rfq_may_be_saved_without_a_customer(): void
    {
        $this->postJson(route('nas-freights.rfqs.store'), ['type' => 'import'])
            ->assertStatus(422)
            ->assertJsonMissingValidationErrors('customer_id');
    }

    public function test_the_export_quick_add_saves_an_export_customer_and_checks_the_name(): void
    {
        $this->makeCustomer('Acme', 'transport');

        $this->postJson(route('nas-freights.freight-export-bookings.quick-store-customer'), ['name' => ' Acme ', 'business_type' => 'transport'])
            ->assertOk();
        $this->assertDatabaseHas('nas_freights_customers', ['name' => 'Acme', 'business_type' => 'export', 'branch_id' => 1]);

        $this->postJson(route('nas-freights.freight-export-bookings.quick-store-customer'), ['name' => 'ACME'])
            ->assertJsonValidationErrors('name');
        $this->assertDatabaseCount('nas_freights_customers', 2);
    }

    public function test_the_import_quick_add_sends_import_and_names_it(): void
    {
        $html = view('nas-freights.freight-import-bookings._quick-add', ['customerGroups' => []])->render();

        $this->assertStringContainsString('<input type="hidden" name="business_type" value="import">', $html);
        $this->assertStringContainsString('New Import Customer', $html);
    }

    public function test_the_transport_quick_add_sends_transport_and_shows_the_server_message(): void
    {
        $this->get(route('nas-freights.bookings.create'))
            ->assertOk()
            ->assertSee('New Transport Customer')
            ->assertSee("business_type: 'transport'", false)
            ->assertSee('xhr.responseJSON?.errors', false);
    }

    public function test_the_transport_excel_import_matches_transport_and_untyped_customers_only(): void
    {
        Storage::fake();

        $this->makeCustomer('Acme', 'export');
        $haul = $this->makeCustomer('Acme', 'transport');
        $this->makeCustomer('Acme', 'import');
        $typed = $this->makeCustomer('Delta', 'transport');
        $this->makeCustomer('Delta');
        $legacy = $this->makeCustomer('Beta');
        $this->makeCustomer('Gamma', 'import');

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['Job No', 'Customer'],
            ['J-1', 'Acme'],
            ['J-2', 'delta'],
            ['J-3', 'Beta.'],
            ['J-4', 'Gamma'],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'bt').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        $rows = $this->post(route('nas-freights.import.bookings.preview'), ['file' => new UploadedFile($path, 'bookings.xlsx', null, null, true)])
            ->assertOk()
            ->viewData('rows');

        $this->assertSame([$haul->id, $typed->id, $legacy->id, null], array_column($rows, 'customer_id'));
    }

    public function test_the_accounting_picker_names_the_type_after_a_typed_customer(): void
    {
        $this->makeCustomer('Acme', 'export');
        $this->makeCustomer('Acme', 'transport');
        $this->makeCustomer('Beta');

        $found = app(PartyDirectory::class)->search('nas-freights', 'customer');

        $this->assertEqualsCanonicalizing(['Acme (Export)', 'Acme (Transport)', 'Beta'], array_column($found, 'text'));
        // The voucher keeps the plain name.
        $this->assertEqualsCanonicalizing(['Acme', 'Acme', 'Beta'], array_column($found, 'name'));
    }
}
