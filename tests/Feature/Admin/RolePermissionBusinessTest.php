<?php

namespace Tests\Feature\Admin;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\PermissionGroupService;
use Database\Seeders\PermissionSeeder;
use DOMDocument;
use DOMNode;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RolePermissionBusinessTest extends TestCase
{
    private const CHEVRON = 1;

    private const NAS_FREIGHTS = 2;

    private const NAS_TRADING = 3;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchema();
        $this->seed(PermissionSeeder::class);
    }

    /**
     * The full migration chain is MySQL-only.
     */
    private function createSchema(): void
    {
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

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug');
            $table->string('type');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('module');
            $table->integer('sorting_order');
            $table->timestamps();
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
        });

        Schema::create('role_company', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('company_id');
        });

        foreach ([
            self::CHEVRON      => ['Chevron Lines', 'chevron-lines', 'cnf'],
            self::NAS_FREIGHTS => ['NAS Freights', 'nas-freights', 'freight'],
            self::NAS_TRADING  => ['NAS Trading', 'nas-trading', 'trading'],
        ] as $id => [$name, $slug, $type]) {
            DB::table('companies')->insert(['id' => $id, 'name' => $name, 'slug' => $slug, 'type' => $type]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function build(string $type, int $companyId, array $selectedIds = []): array
    {
        return app(PermissionGroupService::class)->build($type, Permission::where('company_id', $companyId)->get(), $selectedIds);
    }

    private function id(string $name): int
    {
        return Permission::where('name', $name)->sole()->id;
    }

    public function test_nas_freights_has_the_three_businesses_and_the_planned_groups(): void
    {
        $freight = $this->build('freight', self::NAS_FREIGHTS);

        $this->assertSame(['transport' => 'Transport', 'import' => 'Import', 'export' => 'Export'], $freight['businesses']);
        $this->assertSame(
            [
                'Transport'          => 41,
                'Import'             => 23,
                'Export'             => 27,
                'Import + Export'    => 24,
                'Transport + Export' => 9,
                'All businesses'     => 9,
            ],
            $freight['groups']->mapWithKeys(fn (array $group) => [$group['label'] => $group['modules']->flatten()->count()])->all()
        );
        $this->assertSame(
            [false, false, false, false, false, true],
            $freight['groups']->pluck('always_shown')->all()
        );
    }

    public function test_every_nas_freights_module_is_listed_and_every_listed_module_exists(): void
    {
        $listed = array_keys(config('permission_businesses.freight.modules'));
        $seeded = Permission::where('company_id', self::NAS_FREIGHTS)->distinct()->pluck('module')->all();

        $this->assertEqualsCanonicalizing($seeded, $listed);
    }

    public function test_overseas_agents_and_shipping_carriers_belong_to_import_and_export_only(): void
    {
        $group = $this->build('freight', self::NAS_FREIGHTS)['groups']->firstWhere('label', 'Import + Export');

        $this->assertSame(['import', 'export'], $group['businesses']);
        $this->assertTrue($group['modules']->has(['Overseas Agents', 'Shipping Carriers']));
    }

    public function test_rfq_belongs_to_import_only(): void
    {
        $group = $this->build('freight', self::NAS_FREIGHTS)['groups']->firstWhere('label', 'Import');

        $this->assertSame(['RFQ', 'Freight Import Bookings', 'Import Expenses', 'Import Money Receipts'], $group['modules']->keys()->all());
    }

    public function test_modules_keep_their_actions_in_order(): void
    {
        $transport = $this->build('freight', self::NAS_FREIGHTS)['groups']->first();

        $this->assertSame('Transport Bookings', $transport['modules']->keys()->first());
        $this->assertSame(
            ['freight.booking.list', 'freight.booking.create', 'freight.booking.edit'],
            $transport['modules']['Transport Bookings']->take(3)->pluck('name')->all()
        );
    }

    public function test_an_unlisted_module_lands_in_all_businesses(): void
    {
        Permission::create(['company_id' => self::NAS_FREIGHTS, 'module' => 'New Reports', 'name' => 'freight.report.new', 'guard_name' => 'web', 'sorting_order' => 1]);

        $last = $this->build('freight', self::NAS_FREIGHTS)['groups']->last();

        $this->assertSame('All businesses', $last['label']);
        $this->assertSame(['Customers', 'Freight Branches', 'New Reports'], $last['modules']->keys()->all());
    }

    #[DataProvider('companiesWithoutBusinesses')]
    public function test_a_company_without_businesses_gets_one_plain_group(string $type, int $companyId, int $permissions): void
    {
        $result = $this->build($type, $companyId, Permission::where('company_id', $companyId)->pluck('id')->all());

        $this->assertSame([], $result['businesses']);
        $this->assertNull($result['active']);
        $this->assertCount(1, $result['groups']);
        $this->assertNull($result['groups'][0]['label']);
        $this->assertTrue($result['groups'][0]['always_shown']);
        $this->assertSame($permissions, $result['groups'][0]['modules']->flatten()->count());
    }

    /**
     * @return array<string, array{string, int, int}>
     */
    public static function companiesWithoutBusinesses(): array
    {
        return [
            'chevron'     => ['cnf', self::CHEVRON, 63],
            'nas trading' => ['trading', self::NAS_TRADING, 92],
        ];
    }

    /**
     * @param  list<string>  $permissions
     */
    #[DataProvider('activeCases')]
    public function test_the_tab_that_opens_first_follows_the_ticked_permissions(array $permissions, string $active): void
    {
        $ids = array_map(fn (string $name) => $this->id($name), $permissions);

        $this->assertSame($active, $this->build('freight', self::NAS_FREIGHTS, $ids)['active']);
        // A form that comes back with an error sends the ids as text.
        $this->assertSame($active, $this->build('freight', self::NAS_FREIGHTS, array_map(strval(...), $ids))['active']);
    }

    /**
     * @return array<string, array{list<string>, string}>
     */
    public static function activeCases(): array
    {
        return [
            'nothing'                       => [[], 'transport'],
            'only common'                   => [['freight.customer.list'], 'transport'],
            'own group'                     => [['freight.export-booking.list'], 'export'],
            'first business with ticks'     => [['freight.export-booking.list', 'freight.booking.list'], 'transport'],
            'own group before a shared one' => [['freight.overseas-agent.list', 'freight.export-booking.list'], 'export'],
            'shared only'                   => [['freight.overseas-agent.list'], 'import'],
            'other shared only'             => [['freight.vehicle.list'], 'transport'],
        ];
    }

    private function signInAsAdmin(): void
    {
        $admin = User::create(['name' => 'Boss', 'username' => 'boss', 'password' => 'secret-pass', 'is_active' => true]);
        $admin->forceFill(['is_super' => true])->save();
        $this->actingAs($admin);
    }

    private function page(TestResponse $response): DOMXPath
    {
        $response->assertOk();

        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR);

        return new DOMXPath($document);
    }

    /**
     * @return list<string>
     */
    private function values(DOMXPath $page, string $query): array
    {
        return array_map(fn (DOMNode $node) => trim($node->nodeValue), iterator_to_array($page->query($query), false));
    }

    private function hasClass(string $class): string
    {
        return 'contains(concat(" ", normalize-space(@class), " "), " '.$class.' ")';
    }

    /**
     * @return list<string>
     */
    private function tickedPermissions(DOMXPath $page): array
    {
        return $this->values($page, '//input[@name="permission_ids[]" and @checked]/@value');
    }

    /**
     * @return list<string>
     */
    private function activeTabs(DOMXPath $page): array
    {
        return $this->values($page, '//button['.$this->hasClass('business-tab').' and @aria-pressed="true"]/@data-business');
    }

    /**
     * The headings of the NAS Freights groups that are on screen.
     *
     * @return list<string>
     */
    private function shownGroups(DOMXPath $page): array
    {
        return $this->values($page, '//*[@id="pane-co-'.self::NAS_FREIGHTS.'"]//*['.$this->hasClass('perm-group').' and not(@hidden)]//label['.$this->hasClass('perm-group-name').']');
    }

    public function test_the_create_page_shows_the_business_tabs_and_each_module_once(): void
    {
        $this->signInAsAdmin();

        $page = $this->page($this->get(route('admin.roles.create'))->assertSee('Post Voucher'));
        $freight = '//*[@id="pane-co-'.self::NAS_FREIGHTS.'"]';

        // Only NAS Freights has business tabs, and a new role opens on the first one.
        $this->assertSame(['transport', 'import', 'export', 'all'], $this->values($page, '//button['.$this->hasClass('business-tab').']/@data-business'));
        $this->assertCount(4, $this->values($page, $freight.'//button['.$this->hasClass('business-tab').']/@data-business'));
        $this->assertSame(['transport'], $this->activeTabs($page));
        $this->assertSame(['Transport', 'Transport + Export', 'All businesses'], $this->shownGroups($page));

        $this->assertEqualsCanonicalizing(
            Permission::where('company_id', self::NAS_FREIGHTS)->distinct()->pluck('module')->all(),
            $this->values($page, $freight.'//label['.$this->hasClass('module-name').']')
        );
        $this->assertEqualsCanonicalizing(
            Permission::pluck('id')->map(strval(...))->all(),
            $this->values($page, '//input[@name="permission_ids[]"]/@value')
        );
        $this->assertSame([], $this->tickedPermissions($page));
    }

    public function test_the_edit_page_ticks_the_saved_permissions_and_opens_their_tab(): void
    {
        $this->signInAsAdmin();
        $saved = [$this->id('freight.import-booking.list'), $this->id('freight.overseas-agent.list')];
        $role = Role::create(['name' => 'Import Desk', 'guard_name' => 'web']);
        $role->permissions()->sync($saved);

        $page = $this->page($this->get(route('admin.roles.edit', $role)));

        $this->assertEqualsCanonicalizing(array_map(strval(...), $saved), $this->tickedPermissions($page));
        $this->assertSame(['import'], $this->activeTabs($page));
        $this->assertSame(['Import', 'Import + Export', 'All businesses'], $this->shownGroups($page));
    }

    public function test_the_ticks_are_still_there_after_a_validation_error(): void
    {
        $this->signInAsAdmin();
        Role::create(['name' => 'Taken', 'guard_name' => 'web']);
        $ticked = $this->id('freight.booking.list');

        $page = $this->page($this->followingRedirects()
            ->from(route('admin.roles.create'))
            ->post(route('admin.roles.store'), ['name' => 'Taken', 'permission_ids' => [$ticked]]));

        $this->assertSame([(string) $ticked], $this->tickedPermissions($page));
        $this->assertSame(['transport'], $this->activeTabs($page));
    }

    public function test_a_form_returned_with_nothing_ticked_does_not_bring_back_the_saved_ticks(): void
    {
        $this->signInAsAdmin();
        Role::create(['name' => 'Taken', 'guard_name' => 'web']);
        $role = Role::create(['name' => 'Transport Desk', 'guard_name' => 'web']);
        $role->permissions()->sync([$this->id('freight.booking.list')]);

        $page = $this->page($this->followingRedirects()
            ->from(route('admin.roles.edit', $role))
            ->put(route('admin.roles.update', $role), ['name' => 'Taken']));

        $this->assertSame([], $this->tickedPermissions($page));
        $this->assertSame(['transport'], $this->activeTabs($page));
    }

    public function test_saving_a_transport_role_stores_only_the_ticked_permissions(): void
    {
        $this->createActivityLogTable();
        $this->signInAsAdmin();
        $ticked = [$this->id('freight.booking.list'), $this->id('freight.booking.create')];

        $this->post(route('admin.roles.store'), ['name' => 'Transport Desk', 'permission_ids' => $ticked])
            ->assertSessionHasNoErrors();

        $role = Role::where('name', 'Transport Desk')->sole();
        $this->assertEqualsCanonicalizing($ticked, $role->permissions->pluck('id')->all());
        $this->assertSame([self::NAS_FREIGHTS], $role->companies->pluck('id')->all());
    }

    public function test_the_role_pages_get_the_groups_of_every_company(): void
    {
        $this->signInAsAdmin();

        $this->get(route('admin.roles.create'))
            ->assertOk()
            ->assertViewHas('companyGroups', fn (array $groups) => array_keys($groups) === [self::CHEVRON, self::NAS_FREIGHTS, self::NAS_TRADING]
                && $groups[self::NAS_FREIGHTS]['active'] === 'transport'
                && $groups[self::NAS_FREIGHTS]['groups']->count() === 6);

        $role = Role::create(['name' => 'Import Desk', 'guard_name' => 'web']);
        $role->permissions()->sync([$this->id('freight.import-booking.list')]);

        $this->get(route('admin.roles.edit', $role))
            ->assertOk()
            ->assertViewHas('companyGroups', fn (array $groups) => $groups[self::NAS_FREIGHTS]['active'] === 'import'
                && $groups[self::CHEVRON]['active'] === null);
    }
}
