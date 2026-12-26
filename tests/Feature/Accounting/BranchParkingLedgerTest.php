<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccTransactionMapping;
use App\Models\Chevron\ChevronBranch;
use App\Services\Accounting\PostingService;
use App\Services\Accounting\Sources\Chevron;
use App\Services\Accounting\Sources\SourceRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

class BranchParkingLedgerTest extends AccountingTestCase
{
    private const PARKING = 'Job In Work in Process Parking';

    protected function setUp(): void
    {
        parent::setUp();

        $this->fundsTable();
        Schema::create('chevron_expense_heads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no');
        });
        Schema::create('chevron_job_expenses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('expense_no');
            $table->unsignedBigInteger('job_id')->nullable();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->date('date');
            $table->string('status');
            $table->timestamps();
        });
        Schema::create('chevron_job_expense_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('job_expense_id');
            $table->unsignedBigInteger('expense_head_id')->nullable();
            $table->string('receiptable', 5)->nullable();
            $table->decimal('approved_amount', 15, 2)->default(0);
        });
        DB::table('employees')->insert(['id' => 5, 'name' => 'Lutfur Rahman']);

        (require database_path('migrations/2026_11_25_120629_add_contra_asset_groups_to_acc_accounts.php'))->up();
        $this->app->instance(SourceRegistry::class, new SourceRegistry([Chevron\JobExpenseSource::class]));
    }

    private function group(string $code = '060101'): int
    {
        return AccAccount::where('code', $code)->firstOrFail()->id;
    }

    private function controlHead(string $partyType, string $role): AccPartyControlHead
    {
        return AccPartyControlHead::create([
            'company_id'       => $this->chevron()->id, 'party_type' => $partyType, 'role' => $role,
            'group_account_id' => $this->group(), 'next_serial' => 1,
        ]);
    }

    private function branchHead(): AccPartyControlHead
    {
        return $this->controlHead(AccPartyControlHead::TYPE_BRANCH, AccPartyControlHead::ROLE_PARKING);
    }

    private function contraHead(): AccPartyControlHead
    {
        return $this->controlHead(AccPartyControlHead::TYPE_FUND_CONTRA, AccPartyControlHead::ROLE_CONTRA);
    }

    /**
     * @return list<string>
     */
    private function codesUnderContraAssets(): array
    {
        return AccAccount::where('parent_id', $this->group())->orderBy('code')->pluck('code')->all();
    }

    private function branch(string $name = 'Head Office'): ChevronBranch
    {
        return ChevronBranch::create(['name' => $name]);
    }

    private function branchWithoutLedger(string $name = 'Head Office'): ChevronBranch
    {
        return ChevronBranch::withoutEvents(fn () => $this->branch($name));
    }

    private function parkingRules(): void
    {
        foreach (['receiptable', 'non_receiptable'] as $component) {
            AccTransactionMapping::create([
                'source_type'      => 'chevron.job_expense', 'component' => $component, 'match_key' => '',
                'debit_account_id' => $this->group(), 'credit_account_id' => $this->acc['cash']->id,
            ]);
        }
    }

    private function expense(?int $branchId, float $amount, string $no = 'EXP-1'): int
    {
        $id = DB::table('chevron_job_expenses')->insertGetId([
            'branch_id' => $branchId, 'expense_no' => $no, 'employee_id' => 5, 'date' => '2026-11-20',
            'status'    => 'Approved', 'created_at' => '2026-11-20 10:00:00', 'updated_at' => '2026-11-20 10:00:00',
        ]);
        DB::table('chevron_job_expense_items')->insert(['job_expense_id' => $id, 'receiptable' => 'Yes', 'approved_amount' => $amount]);

        return $id;
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(int $expenseId): array
    {
        return collect(app(PostingService::class)->entries($this->chevron(), Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30')))
            ->keyBy('ref')->all()["chevron.job_expense:{$expenseId}"];
    }

    private function postExpense(int $expenseId): void
    {
        app(PostingService::class)->post($this->chevron(), Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'),
            'chevron.job_expense', "chevron.job_expense:{$expenseId}", null, null, null);
    }

    private function ledgerOf(ChevronBranch $branch): ?AccAccount
    {
        return AccPartyLedger::with('account')->where('party_type', 'branch')->where('party_id', $branch->id)->first()?->account;
    }

    /**
     * @return array<string, mixed>
     */
    private function headPayload(): array
    {
        return ['company' => 'chevron-lines', 'party_type' => 'branch', 'heads' => ['parking' => ['group_account_id' => $this->group()]]];
    }

    public function test_the_head_is_saved_on_contra_assets_next_to_the_funds_contra_ledgers(): void
    {
        $this->chevronFund('Bank', 'Main Bank');
        $office = $this->branchWithoutLedger('Head Office');

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->headPayload())
            ->assertOk();

        $this->assertSame('0601010002', $this->ledgerOf($office)->code);
        $this->assertSame(self::PARKING.'_Head Office', $this->ledgerOf($office)->name);
        $this->assertSame(['0601010001', '0601010002'], $this->codesUnderContraAssets());
    }

    public function test_a_new_fund_still_gets_its_contra_ledger_when_the_branch_head_was_saved_first(): void
    {
        $this->branchHead();
        $this->branch('Head Office');

        $fund = $this->chevronFund('Bank', 'Main Bank');

        $this->assertSame(1, AccPartyLedger::where('party_type', 'fund_contra')->where('party_id', $fund->id)->count());
        $this->assertSame(['0601010001', '0601010002'], $this->codesUnderContraAssets());
    }

    public function test_the_contra_head_can_be_saved_on_the_group_the_branch_head_holds(): void
    {
        $this->branchHead();

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), [
                'company' => 'chevron-lines', 'party_type' => 'fund_contra', 'heads' => ['contra' => ['group_account_id' => $this->group()]],
            ])
            ->assertOk();

        $this->assertSame(3, AccPartyControlHead::where('group_account_id', $this->group())->count(), 'The branch head and one contra head per company.');
    }

    public function test_a_contra_head_on_the_same_group_does_not_hide_the_branch_head(): void
    {
        $this->branchHead();
        $this->contraHead();
        $office = $this->branch('Head Office');
        $this->parkingRules();

        $entry = $this->entry($this->expense($office->id, 100));

        $this->assertSame('ready', $entry['status']);
        $this->assertSame($this->ledgerOf($office)->code, collect($entry['lines'])->firstWhere('debit', '>', 0)['account_code']);
    }

    public function test_saving_the_head_creates_one_ledger_per_branch(): void
    {
        $office = $this->branchWithoutLedger('Head Office');
        $port = $this->branchWithoutLedger('Chittagong');

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->headPayload())
            ->assertOk()
            ->assertJsonPath('message', 'Branch parking ledger head saved. 2 ledgers created for existing branches.');

        $this->assertSame('0601010001', $this->ledgerOf($office)->code);
        $this->assertSame(self::PARKING.'_Head Office', $this->ledgerOf($office)->name);
        $this->assertSame('0601010002', $this->ledgerOf($port)->code);
        $this->assertSame(self::PARKING.'_Chittagong', $this->ledgerOf($port)->name);
        $this->assertNull($this->ledgerOf($office)->party_type);
        $this->assertFalse($this->ledgerOf($office)->is_cash_bank);

        $this->postJson(route('admin.accounting.mappings.party-heads.save'), $this->headPayload())
            ->assertOk()
            ->assertJsonPath('message', 'Branch parking ledger head saved.');

        $this->assertSame(2, AccPartyLedger::where('party_type', 'branch')->count());
        $this->assertSame(0, AccPartyControlHead::where('party_type', 'customer')->count());
    }

    public function test_a_read_only_user_cannot_save_the_branch_head(): void
    {
        $this->actingAs($this->userWith(['admin.accounting.mapping.list']))
            ->postJson(route('admin.accounting.mappings.party-heads.save'), $this->headPayload())
            ->assertForbidden();

        $this->assertSame(0, AccPartyControlHead::count());
    }

    public function test_each_branch_expense_debits_its_own_parking_ledger(): void
    {
        $this->branchHead();
        $office = $this->branch('Head Office');
        $port = $this->branch('Chittagong');
        $this->parkingRules();
        $first = $this->expense($office->id, 5000, 'EXP-1');
        $second = $this->expense($port->id, 700, 'EXP-2');

        foreach ([[$first, $office, 5000.0], [$second, $port, 700.0]] as [$id, $branch, $amount]) {
            $entry = $this->entry($id);

            $this->assertSame('ready', $entry['status']);
            $debit = collect($entry['lines'])->firstWhere('debit', '>', 0);
            $this->assertSame($this->ledgerOf($branch)->code, $debit['account_code']);
            $this->assertSame($amount, $debit['debit']);
            $this->assertNull($debit['party_type']);
            $this->assertSame($this->acc['cash']->code, collect($entry['lines'])->firstWhere('credit', '>', 0)['account_code']);
        }
    }

    public function test_a_branch_without_a_ledger_is_unmapped_with_a_reason(): void
    {
        $this->branchHead();
        $port = $this->branchWithoutLedger('Chittagong');
        $this->parkingRules();

        $entry = $this->entry($this->expense($port->id, 100));

        $this->assertSame('unmapped', $entry['status']);
        $this->assertStringContainsString('Branch Chittagong has no parking ledger yet', $entry['unmapped'][0]['label']);
    }

    public function test_a_document_without_a_branch_is_unmapped(): void
    {
        $this->branchHead();
        $this->parkingRules();

        $entry = $this->entry($this->expense(null, 100));

        $this->assertSame('unmapped', $entry['status']);
        $this->assertStringContainsString('The document has no branch', $entry['unmapped'][0]['label']);
    }

    public function test_posting_creates_the_missing_branch_ledger_first(): void
    {
        $this->branchHead();
        $port = $this->branchWithoutLedger('Chittagong');
        $this->parkingRules();
        $id = $this->expense($port->id, 900);

        $this->postExpense($id);

        $this->assertSame(1, AccPartyLedger::where('party_type', 'branch')->count());
        $this->assertDatabaseHas('acc_voucher_lines', ['account_id' => $this->ledgerOf($port)->id, 'debit' => 900, 'party_type' => null]);
        $this->assertDatabaseHas('acc_vouchers', ['source_ref' => "chevron.job_expense:{$id}", 'branch_id' => $port->id]);
    }

    public function test_a_branch_head_is_accepted_in_a_rule(): void
    {
        $this->branchHead();

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.store'), [
                'source_type'      => 'chevron.job_expense', 'component' => 'receiptable', 'match_key' => '',
                'debit_account_id' => $this->group(), 'credit_account_id' => $this->acc['cash']->id,
            ])
            ->assertOk();

        $this->assertSame(1, AccTransactionMapping::count());
    }

    public function test_the_parking_group_is_rejected_in_a_rule_before_the_head_is_saved(): void
    {
        $this->contraHead();

        $this->actingAs($this->superUser())
            ->postJson(route('admin.accounting.mappings.store'), [
                'source_type'      => 'chevron.job_expense', 'component' => 'receiptable', 'match_key' => '',
                'debit_account_id' => $this->group(), 'credit_account_id' => $this->acc['cash']->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['debit_account_id']);
    }

    public function test_the_picker_offers_per_branch_once_the_head_is_saved(): void
    {
        $this->actingAs($this->superUser());
        $url = route('admin.accounting.accounts.ledgers', ['company' => 'chevron-lines', 'with_party_heads' => 1]);
        $text = 'Per branch (auto) – '.self::PARKING.' (060101)';

        $this->assertNull(collect($this->getJson($url)->assertOk()->json('results'))->firstWhere('text', $text));

        $this->branchHead();
        $option = collect($this->getJson($url)->assertOk()->json('results'))->firstWhere('text', $text);

        $this->assertSame($this->group().':branch', $option['id']);
        $this->assertTrue($option['per_party']);
    }

    public function test_the_mapping_page_shows_the_branch_card_and_labels_a_per_branch_rule(): void
    {
        $this->branchWithoutLedger('Chittagong');
        $this->actingAs($this->superUser());

        $this->get(route('admin.accounting.mappings.index'))
            ->assertOk()
            ->assertSee('Branch parking ledger head')
            ->assertSee('Suggested, not saved yet')
            ->assertSee('No ledger');

        $this->branchHead();
        $this->parkingRules();

        $this->get(route('admin.accounting.mappings.index'))
            ->assertOk()
            ->assertSee('Per branch')
            ->assertSee(self::PARKING);
    }

    public function test_the_card_previews_the_next_free_code_of_a_group_that_holds_other_ledgers(): void
    {
        $this->branchHead();
        $this->branch('Head Office');
        $this->chevronFund('Bank', 'Main Bank');

        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.mappings.index'))
            ->assertOk()
            ->assertSee('data-prefix="060101" data-serial="3"', false);
    }

    public function test_a_saved_head_with_a_missing_ledger_offers_to_create_it(): void
    {
        $this->branchHead();
        $this->branch('Head Office');
        $this->branchWithoutLedger('Chittagong');

        $this->actingAs($this->superUser())
            ->get(route('admin.accounting.mappings.index'))
            ->assertOk()
            ->assertSee('Create missing ledgers');
    }

    public function test_a_new_branch_gets_its_ledger_and_a_rename_follows(): void
    {
        $this->branchHead();
        $branch = $this->branch('Benapole');

        $this->assertSame(self::PARKING.'_Benapole', $this->ledgerOf($branch)->name);

        $branch->update(['name' => 'Mongla']);

        $this->assertSame(self::PARKING.'_Mongla', $this->ledgerOf($branch)->name);
        $this->assertSame(1, AccPartyLedger::where('party_type', 'branch')->count());
    }

    public function test_a_new_branch_gets_no_ledger_before_the_head_is_saved(): void
    {
        $this->branch('Benapole');

        $this->assertSame(0, AccPartyLedger::count());
        $this->assertSame(0, AccPartyControlHead::count());
    }

    public function test_a_deleted_branch_drops_an_unused_ledger_and_keeps_a_used_one_inactive(): void
    {
        $this->branchHead();
        $unused = $this->branch('Benapole');
        $used = $this->branch('Chittagong');
        $unusedLedger = $this->ledgerOf($unused)->id;
        $usedLedger = $this->ledgerOf($used)->id;
        $this->parkingRules();
        $this->postExpense($this->expense($used->id, 100));

        $unused->delete();
        $used->delete();

        $this->assertNull(AccAccount::find($unusedLedger));
        $this->assertFalse(AccAccount::findOrFail($usedLedger)->is_active);
    }

    /**
     * @param  array<string, mixed>  $parking
     */
    private function saveParking(array $parking): TestResponse
    {
        return $this->actingAs($this->superUser())->postJson(route('admin.accounting.mappings.party-heads.save'),
            ['company' => 'chevron-lines', 'party_type' => 'branch', 'heads' => ['parking' => $parking]]);
    }

    private function perBranchRule(): AccTransactionMapping
    {
        return AccTransactionMapping::create([
            'source_type'      => 'chevron.job_expense', 'component' => 'receiptable', 'match_key' => '',
            'debit_account_id' => $this->group(), 'debit_head_type' => 'branch', 'credit_account_id' => $this->acc['cash']->id,
        ]);
    }

    public function test_the_parking_group_can_be_created_and_the_ledgers_move_there(): void
    {
        $this->branchHead();
        $office = $this->branch('Head Office');
        $port = $this->branch('Chittagong');
        $officeLedger = $this->ledgerOf($office)->id;
        $rule = $this->perBranchRule();

        $this->saveParking(['create_group' => 1])
            ->assertOk()
            ->assertJsonPath('message', 'Branch parking ledger head saved. 2 ledgers moved to the new group.');

        $group = AccAccount::where('name', self::PARKING)->where('is_group', true)->firstOrFail();
        $this->assertSame(['010205', 3, 'asset'], [$group->code, $group->level, $group->type]);
        $this->assertSame($officeLedger, $this->ledgerOf($office)->id);
        $this->assertSame(['0102050001', $group->id], [$this->ledgerOf($office)->code, $this->ledgerOf($office)->parent_id]);
        $this->assertSame('0102050002', $this->ledgerOf($port)->code);
        $this->assertSame($group->id, (int) AccPartyControlHead::where('party_type', 'branch')->value('group_account_id'));
        $this->assertSame($group->id, (int) $rule->fresh()->debit_account_id);
        $this->assertSame([], $this->codesUnderContraAssets());
        $this->assertSame('ready', $this->entry($this->expense($office->id, 100))['status']);
    }

    public function test_creating_the_parking_group_twice_makes_one_group_and_moves_nothing_more(): void
    {
        $this->branch('Head Office');
        $this->saveParking(['create_group' => 1])->assertOk();

        $this->saveParking(['create_group' => 1])->assertOk()->assertJsonPath('message', 'Branch parking ledger head saved.');

        $this->assertSame(1, AccAccount::where('name', self::PARKING)->where('is_group', true)->count());
        $this->assertSame(1, AccPartyLedger::where('party_type', 'branch')->count());
    }

    public function test_an_existing_parking_group_is_suggested_instead_of_a_new_one(): void
    {
        $group = AccAccount::create([
            'parent_id' => AccAccount::where('code', '0102')->value('id'), 'code' => '010230', 'name' => ' job in work in process PARKING ',
            'level'     => 3, 'type' => 'asset', 'nature' => 'dr', 'is_group' => true,
        ]);

        $this->actingAs($this->superUser())->get(route('admin.accounting.mappings.index'))
            ->assertOk()
            ->assertSee('data-suggested-group="'.$group->id.'"', false)
            ->assertDontSee('New group:');

        $this->saveParking(['create_group' => 1])->assertOk();

        $this->assertSame($group->id, (int) AccPartyControlHead::where('party_type', 'branch')->value('group_account_id'));
    }

    public function test_ledgers_left_without_a_saved_head_can_be_set_up_again(): void
    {
        $head = $this->branchHead();
        $this->branch('Head Office');
        $this->branch('Chittagong');
        $head->delete();

        $html = $this->actingAs($this->superUser())->get(route('admin.accounting.mappings.index'))->assertOk()->getContent();

        $this->assertDoesNotMatchRegularExpression('/<select id="party-group-branch-chevron-lines-parking"[^>]*\sdisabled/', $html);
        $this->assertStringContainsString('New group: 010205 – '.self::PARKING, $html);
        $this->assertStringContainsString('2 ledgers under 060101', $html);

        $this->saveParking(['create_group' => 1])->assertOk();

        $this->assertSame(2, AccPartyLedger::where('party_type', 'branch')->count());
        // Only the ledgers have something after the name; the group is named exactly like it.
        $this->assertSame(2, AccAccount::where('name', 'like', self::PARKING.'_%')->count());
        $this->assertSame([], $this->codesUnderContraAssets());
    }

    public function test_the_parking_group_cannot_change_once_a_parking_ledger_has_entries(): void
    {
        $this->branchHead();
        $office = $this->branch('Head Office');
        $this->parkingRules();
        $this->postExpense($this->expense($office->id, 100));
        $code = $this->ledgerOf($office)->code;

        $response = $this->saveParking(['create_group' => 1])->assertStatus(422)->assertJsonValidationErrors(['heads.parking.group_account_id']);

        $this->assertStringContainsString('stay under 060101', $response->json('errors')['heads.parking.group_account_id'][0]);
        $this->assertSame($code, $this->ledgerOf($office)->code);
        // The group created for the refused save is rolled back with it.
        $this->assertSame(0, AccAccount::where('name', self::PARKING)->where('is_group', true)->count());
        $this->get(route('admin.accounting.mappings.index'))->assertOk()->assertSee('voucher entries, so the group cannot be changed');

        $this->saveParking(['group_account_id' => $this->group()])->assertOk();
    }

    public function test_the_parking_head_needs_a_group_or_the_create_choice(): void
    {
        $this->saveParking(['group_account_id' => ''])->assertStatus(422)->assertJsonValidationErrors(['heads.parking.group_account_id']);

        $this->assertSame(0, AccPartyControlHead::count());
    }

    public function test_the_sync_command_names_branch_ledgers_from_the_group(): void
    {
        $this->branchHead();
        $branch = $this->branchWithoutLedger('Head Office');

        $this->artisan('accounting:sync-party-ledgers', ['--party-type' => 'branch'])->assertSuccessful();

        $this->assertSame(self::PARKING.'_Head Office', $this->ledgerOf($branch)->name);
    }
}
