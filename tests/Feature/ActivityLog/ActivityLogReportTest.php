<?php

namespace Tests\Feature\ActivityLog;

use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Activitylog\Models\Activity;

class ActivityLogReportTest extends ActivityLogTestCase
{
    private const CHROME = 'Mozilla/5.0 (Windows NT 10.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('type')->nullable();
            $table->string('logo')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('module')->nullable();
            $table->integer('sorting_order')->default(0);
            $table->timestamps();
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
        });

        $this->travelTo('2026-11-29 12:00:00');
    }

    private function userWithPermission(string $username, string $permission): User
    {
        $role = Role::create(['name' => $username.'-role', 'guard_name' => 'web']);
        $role->permissions()->attach(Permission::create(['name' => $permission])->id);

        $user = $this->user($username);
        $user->update(['role_id' => $role->id]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function entry(?User $causer, array $overrides = []): Activity
    {
        $properties = $overrides['properties'] ?? ['ip_address' => '10.0.0.5', 'user_agent' => self::CHROME];

        return Activity::forceCreate([
            'log_name'    => 'chevron_customer',
            'event'       => 'CREATE',
            'description' => 'Created customer: ABC',
            'causer_type' => $causer ? User::class : null,
            'causer_id'   => $causer?->id,
            'created_at'  => now(),
            ...$overrides,
            'properties' => $properties,
        ]);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function rows(array $query = [], string $route = 'admin.activity-logs.index'): TestResponse
    {
        return $this->getJson(route($route, $query), ['X-Requested-With' => 'XMLHttpRequest']);
    }

    /**
     * @return list<string>
     */
    private function descriptions(array $query = [], string $route = 'admin.activity-logs.index'): array
    {
        return array_column($this->rows($query, $route)->assertOk()->json('data'), 'description');
    }

    public function test_the_report_needs_the_permission(): void
    {
        $this->get(route('admin.activity-logs.index'))->assertRedirect(route('login'));

        $this->actingAs($this->user('plain'))->get(route('admin.activity-logs.index'))->assertForbidden();

        $this->actingAs($this->userWithPermission('other-admin', 'admin.users.list'))
            ->get(route('admin.activity-logs.index'))->assertForbidden();

        $this->actingAs($this->userWithPermission('auditor', 'admin.activity-logs.list'))
            ->get(route('admin.activity-logs.index'))->assertOk()->assertSee('User Activity Report');
    }

    public function test_the_report_shows_today_by_default_newest_first(): void
    {
        $boss = $this->user('boss', super: true);
        $this->entry($boss, ['description' => 'yesterday', 'created_at' => now()->subDay()]);
        $this->entry($boss, ['description' => 'morning', 'created_at' => now()->setTime(9, 0)]);
        $this->entry($boss, ['description' => 'noon']);

        $this->actingAs($boss);

        $this->assertSame(['noon', 'morning'], $this->descriptions());
        $this->assertSame(['noon', 'morning', 'yesterday'], $this->descriptions(['from_date' => '2026-11-28', 'to_date' => '2026-11-29']));
    }

    public function test_a_row_is_readable(): void
    {
        $boss = $this->user('boss', super: true);
        $company = Company::create(['name' => 'Chevron Lines', 'slug' => 'chevron-lines']);
        $this->entry($boss, [
            'company_id' => $company->id,
            'event'      => 'UPDATE',
            'properties' => [
                'ip_address' => '10.0.0.5', 'user_agent' => self::CHROME,
                'attributes' => ['credit_limit' => '5000', 'address' => null],
                'old'        => ['credit_limit' => '1000', 'address' => 'Agrabad'],
            ],
        ]);

        $row = $this->actingAs($boss)->rows()->assertOk()->json('data.0');

        $this->assertSame('29-11-2026 12:00:00', $row['date_time']);
        $this->assertSame('Boss', $row['user']);
        $this->assertSame('Chevron Lines', $row['company']);
        $this->assertSame('Chevron Customer', $row['module']);
        $this->assertSame('Update', $row['action']);
        $this->assertSame('UPDATE', $row['event']);
        $this->assertSame('10.0.0.5', $row['ip_address']);
        $this->assertSame('Chrome', $row['browser']);
        $this->assertSame([
            ['field' => 'Credit Limit', 'old' => '1000', 'new' => '5000'],
            ['field' => 'Address', 'old' => 'Agrabad', 'new' => '—'],
        ], $row['details']);
        $this->assertArrayNotHasKey('properties', $row);
    }

    public function test_an_old_export_booking_entry_with_flat_number_lists_still_reads(): void
    {
        $boss = $this->user('boss', super: true);
        $this->entry($boss, [
            'log_name'    => 'nas_freights_export_booking',
            'event'       => 'UPDATE',
            'description' => 'Updated booking: NASEXP2600001',
            'properties'  => [
                'old'        => ['export_bls' => 'No BL-1, Date 01-09-2026'],
                'attributes' => ['export_bls' => ''],
            ],
        ]);

        $this->actingAs($boss);

        $this->assertSame([
            ['field' => 'Export Bls', 'old' => 'No BL-1, Date 01-09-2026', 'new' => '—'],
        ], $this->rows()->assertOk()->json('data.0.details'));
    }

    public function test_text_typed_by_a_stranger_is_escaped(): void
    {
        $this->entry(null, ['event' => 'LOGIN_FAILED', 'properties' => ['attempted_login' => '<script>alert(1)</script>']]);

        $response = $this->actingAs($this->user('boss', super: true))->rows()->assertOk();

        $this->assertSame('&lt;script&gt;alert(1)&lt;/script&gt;', $response->json('data.0.details.0.new'));
        $this->assertStringNotContainsString('<script>', json_encode($response->json('data'), JSON_UNESCAPED_SLASHES));
    }

    public function test_filters_and_summary_numbers(): void
    {
        $boss = $this->user('boss', super: true);
        $clerk = $this->user('clerk');
        $this->entry($boss, ['description' => 'a']);
        $this->entry($clerk, ['description' => 'b', 'event' => 'UPDATE', 'log_name' => 'profile']);
        $this->entry($clerk, ['description' => 'c', 'event' => 'UPDATE', 'company_id' => 2]);
        $this->entry(null, ['description' => 'd', 'event' => 'LOGIN_FAILED', 'log_name' => 'auth']);
        $this->actingAs($boss);

        $this->assertSame(['c', 'b'], $this->descriptions(['user_ids' => [$clerk->id]]));
        $this->assertSame(['c', 'b'], $this->descriptions(['events' => ['UPDATE']]));
        $this->assertSame(['d', 'b'], $this->descriptions(['log_names' => ['profile', 'auth']]));
        $this->assertSame(['c'], $this->descriptions(['company_ids' => [2]]));

        $response = $this->rows()->assertOk();
        $response->assertJsonPath('summary.total', 4);
        $response->assertJsonPath('summary.unique_users', 2);
        $response->assertJsonPath('summary.top_action', 'Update');
    }

    public function test_search_and_sorting_work_on_shown_columns(): void
    {
        $boss = $this->user('boss', super: true);
        $this->entry($boss, ['description' => 'alpha', 'log_name' => 'chevron_customer']);
        $this->entry($this->user('zed'), ['description' => 'beta', 'log_name' => 'auth']);
        $this->actingAs($boss);

        $columns = array_map(
            fn (string $name) => ['data' => $name, 'name' => $name, 'searchable' => 'true', 'orderable' => 'true'],
            ['date_time', 'user', 'company', 'module', 'action', 'description', 'ip_address'],
        );
        $columns[0]['searchable'] = 'false';

        $this->assertSame(['alpha'], $this->descriptions(['columns' => $columns, 'search' => ['value' => 'chevron cust']]));
        $this->assertSame(['beta'], $this->descriptions(['columns' => $columns, 'search' => ['value' => 'zed']]));
        $this->assertSame(['beta', 'alpha'], $this->descriptions(['columns' => $columns, 'order' => [['column' => 1, 'dir' => 'desc']]]));

        foreach (array_keys($columns) as $index) {
            $this->assertCount(2, $this->descriptions(['columns' => $columns, 'order' => [['column' => $index, 'dir' => 'asc']]]), $columns[$index]['name']);
        }
    }

    public function test_bad_dates_are_rejected(): void
    {
        $this->actingAs($this->user('boss', super: true));

        $this->rows(['from_date' => 'yesterday'])->assertJsonValidationErrors('from_date');
        $this->rows(['from_date' => '2026-11-29', 'to_date' => '2026-11-01'])->assertJsonValidationErrors('to_date');
    }

    public function test_downloads_in_three_formats(): void
    {
        $boss = $this->user('boss', super: true);
        $this->entry($boss, ['description' => '=HYPERLINK("http://bad")']);
        $this->entry($boss, ['description' => 'old one', 'created_at' => now()->subDays(3)]);
        $this->actingAs($boss);

        $csv = $this->get(route('admin.activity-logs.export', 'csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString('"Date & Time"', $csv);
        $this->assertStringContainsString('\'=HYPERLINK', $csv, 'A leading = must not run as a formula.');
        $this->assertStringNotContainsString('old one', $csv, 'Downloads use the same filters as the screen.');

        $xlsx = $this->get(route('admin.activity-logs.export', 'xlsx'))->assertOk()->streamedContent();
        $path = tempnam(sys_get_temp_dir(), 'log').'.xlsx';
        file_put_contents($path, $xlsx);
        $cell = IOFactory::load($path)->getActiveSheet()->getCell('G2');
        $this->assertSame('=HYPERLINK("http://bad")', $cell->getValue());
        $this->assertSame('s', $cell->getDataType(), 'Text, not a formula.');

        $this->get(route('admin.activity-logs.export', 'pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->get('/admin/activity-logs/export/exe')->assertNotFound();
    }

    public function test_a_very_large_pdf_is_refused(): void
    {
        $boss = $this->user('boss', super: true);
        $row = ['log_name' => 'auth', 'description' => 'x', 'event' => 'LOGIN', 'properties' => '{}', 'created_at' => now(), 'updated_at' => now()];

        foreach (array_chunk(array_fill(0, 2001, $row), 100) as $chunk) {
            DB::table('activity_log')->insert($chunk);
        }

        $this->actingAs($boss)->from(route('admin.activity-logs.index'))
            ->get(route('admin.activity-logs.export', 'pdf'))
            ->assertRedirect(route('admin.activity-logs.index'))
            ->assertSessionHas('error');
    }

    public function test_my_activity_shows_only_my_own_entries(): void
    {
        $clerk = $this->user('clerk');
        $boss = $this->user('boss', super: true);
        $this->entry($clerk, ['description' => 'mine']);
        $this->entry($boss, ['description' => 'not mine']);
        $this->actingAs($clerk);

        $this->get(route('profile.activity'))->assertOk()->assertSee('My Activity Log');

        $this->assertSame(['mine'], $this->descriptions(route: 'profile.activity'));
        $this->assertSame(['mine'], $this->descriptions(['user_ids' => [$boss->id]], 'profile.activity'));

        $csv = $this->get(route('profile.activity.export', ['format' => 'csv', 'user_ids' => [$boss->id]]))->streamedContent();
        $this->assertStringContainsString('mine', $csv);
        $this->assertStringNotContainsString('not mine', $csv);
    }

    public function test_the_table_keeps_its_hidden_heading_inside_the_scroll_area(): void
    {
        // Without position-relative the screen-reader heading stretches the whole page on a phone.
        $this->actingAs($this->user('boss', super: true))->get(route('admin.activity-logs.index'))
            ->assertSee('<div class="table-responsive position-relative">', false);
    }

    public function test_the_permission_is_seeded(): void
    {
        $this->seed(PermissionSeeder::class);

        $this->assertDatabaseHas('permissions', ['name' => 'admin.activity-logs.list', 'company_id' => null, 'module' => 'Activity Log']);
    }
}
