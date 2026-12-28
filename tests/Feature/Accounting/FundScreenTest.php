<?php

namespace Tests\Feature\Accounting;

use App\Http\Requests\NasTrading\StoreNasTradingLcRequest;
use App\Models\Accounting\AccFund;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The one fund screen behind Chevron Accounts, NAS Freights Banks and NAS Trading Banks.
 */
class FundScreenTest extends AccountingTestCase
{
    private const PANELS = [
        'chevron-lines' => ['route' => 'chevron.settings.accounts', 'branch' => 'active_branch_id'],
        'nas-freights'  => ['route' => 'nas-freights.settings.banks', 'branch' => 'nas_freights_branch_id'],
        'nas-trading'   => ['route' => 'nas-trading.banks', 'branch' => 'nas_trading_branch_id'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Company::create(['name' => 'NAS Trading', 'slug' => 'nas-trading', 'type' => 'trading']);
        $this->actingAs($this->superUser());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function panels(): array
    {
        return ['chevron' => ['chevron-lines'], 'freights' => ['nas-freights'], 'trading' => ['nas-trading']];
    }

    private function company(string $slug): Company
    {
        return Company::where('slug', $slug)->firstOrFail();
    }

    private function enter(string $slug): string
    {
        $this->withSession([
            'active_company_id'            => $this->company($slug)->id, 'active_company_slug' => $slug, 'active_company_name' => $slug,
            'active_company_type'          => 'any', self::PANELS[$slug]['branch'] => 1,
        ]);

        return self::PANELS[$slug]['route'];
    }

    private function fund(string $slug, array $attributes = []): AccFund
    {
        return AccFund::withoutEvents(fn () => AccFund::factory()->forSlug($slug)->create($attributes));
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'fund_type'        => 'Bank', 'account_name' => 'NAS Group', 'account_no' => '1361-122406-000',
            'bank_name'        => 'Mutual Trust Bank', 'branch_name' => 'Motijheel', 'account_category' => 'CD',
            'routing_number'   => '125261234', 'swift_code' => 'MTBLBDDH', 'is_active' => 1,
            'bank_address'     => '72 Malibagh, Dhaka',
        ];
    }

    #[DataProvider('panels')]
    public function test_the_screen_lists_only_the_companys_own_funds(string $slug): void
    {
        $route = $this->enter($slug);
        foreach (array_keys(self::PANELS) as $owner) {
            $this->fund($owner, ['account_name' => 'Fund of '.$owner]);
        }

        $this->get(route($route.'.index'))->assertOk()->assertSee('id="fundsTable"', false);

        $rows = $this->getJson(route($route.'.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data');

        $this->assertSame(['Fund of '.$slug], array_column($rows, 'account_name'));
    }

    #[DataProvider('panels')]
    public function test_a_fund_is_saved_with_the_panels_company_and_can_be_changed_and_deleted(string $slug): void
    {
        $route = $this->enter($slug);

        // A company sent by the browser is ignored.
        $this->postJson(route($route.'.store'), $this->payload(['company_id' => 999]))->assertOk();
        $fund = AccFund::sole();
        $this->assertSame($this->company($slug)->id, $fund->company_id);
        $this->assertSame(['125261234', 'MTBLBDDH', '72 Malibagh, Dhaka'], [$fund->routing_number, $fund->swift_code, $fund->bank_address]);

        $this->putJson(route($route.'.update', $fund->id), $this->payload(['bank_name' => 'Sonali Bank', 'is_active' => 0]))->assertOk();
        $this->assertSame('Sonali Bank', $fund->fresh()->bank_name);
        $this->assertFalse($fund->fresh()->is_active);

        $this->deleteJson(route($route.'.destroy', $fund->id))->assertOk();
        $this->assertSame(0, AccFund::count());
    }

    #[DataProvider('panels')]
    public function test_another_companys_fund_is_not_found(string $slug): void
    {
        $route = $this->enter($slug);
        $other = $this->fund($slug === 'nas-trading' ? 'nas-freights' : 'nas-trading', ['account_name' => 'Theirs']);

        $this->putJson(route($route.'.update', $other->id), $this->payload())->assertNotFound();
        $this->deleteJson(route($route.'.destroy', $other->id))->assertNotFound();

        $this->assertSame('Theirs', $other->fresh()->account_name);
    }

    public function test_one_account_number_may_be_used_once_in_each_company(): void
    {
        $this->fund('chevron-lines', ['account_no' => '1361-122406-000']);
        $route = $this->enter('nas-freights');

        $this->postJson(route($route.'.store'), $this->payload())->assertOk();
        $this->postJson(route($route.'.store'), $this->payload())
            ->assertStatus(422)
            ->assertJsonPath('errors.account_no.0', 'This account number already exists.');
    }

    public function test_each_panel_keeps_its_own_required_fields(): void
    {
        $required = [
            'chevron-lines' => ['account_name', 'account_no'],
            'nas-freights'  => ['account_name', 'account_no', 'account_category', 'bank_name'],
            'nas-trading'   => ['account_name', 'bank_name'],
        ];

        foreach ($required as $slug => $fields) {
            $route = $this->enter($slug);
            $response = $this->postJson(route($route.'.store'), [])->assertStatus(422);
            $this->assertEqualsCanonicalizing($fields, array_keys($response->json('errors')), $slug);
        }
    }

    public function test_a_column_the_fund_type_does_not_show_keeps_its_value(): void
    {
        $route = $this->enter('chevron-lines');
        $fund = $this->fund('chevron-lines', ['routing_number' => '999']);

        $this->putJson(route($route.'.update', $fund->id), ['fund_type' => 'Cash', 'account_name' => 'Petty Cash', 'account_no' => 'C-1'])->assertOk();

        $this->assertSame(['Cash', '999'], [$fund->fresh()->fund_type, $fund->fresh()->routing_number]);
    }

    public function test_a_fund_a_document_points_at_cannot_be_deleted(): void
    {
        $route = $this->enter('nas-freights');
        $fund = $this->fund('nas-freights');
        $this->getConnection()->getSchemaBuilder()->create('nas_freights_freight_export_booking_bills', function ($table) {
            $table->id();
            $table->unsignedBigInteger('fund_id')->nullable();
        });
        $this->getConnection()->table('nas_freights_freight_export_booking_bills')->insert(['fund_id' => $fund->id]);

        $this->deleteJson(route($route.'.destroy', $fund->id))
            ->assertStatus(422)
            ->assertJsonPath('message', 'This account is in use. Make it inactive instead.');

        $this->assertNotNull($fund->fresh());
    }

    public function test_a_trading_lc_accepts_only_a_trading_fund(): void
    {
        $rules = ['opening_fund_id' => (new StoreNasTradingLcRequest)->rules()['opening_fund_id']];

        $this->assertTrue(Validator::make(['opening_fund_id' => $this->fund('nas-trading')->id], $rules)->passes());
        $this->assertTrue(Validator::make(['opening_fund_id' => $this->fund('nas-freights')->id], $rules)->fails());
    }

    public function test_a_user_without_the_permission_is_refused(): void
    {
        $user = User::factory()->create();
        $fund = $this->fund('nas-freights');
        $route = $this->enter('nas-freights');
        $this->actingAs($user);

        $this->get(route($route.'.index'))->assertForbidden();
        $this->postJson(route($route.'.store'), $this->payload())->assertForbidden();
        $this->deleteJson(route($route.'.destroy', $fund->id))->assertForbidden();
    }
}
