<?php

namespace Tests\Feature\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccTransactionMapping;
use App\Services\Accounting\PostingService;
use App\Services\Accounting\Sources\Chevron;
use App\Services\Accounting\Sources\SourceRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ChevronSourcesPostingTest extends AccountingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no')->nullable();
            $table->string('party_name')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
        });
        Schema::create('chevron_bills', function (Blueprint $table) {
            $table->decimal('vat_rate', 5, 2)->nullable();
            $table->decimal('vat_amount', 15, 2)->default(0);
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('job_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('bill_no');
            $table->string('bill_type')->nullable();
            $table->date('bill_date');
            $table->decimal('commission_amount', 15, 2)->default(0);
            $table->decimal('less_customs_duty_tax', 15, 2)->default(0);
            $table->decimal('income_tax_cnf_com', 15, 2)->default(0);
            $table->decimal('advance_amount', 15, 2)->default(0);
            $table->timestamps();
        });
        Schema::create('chevron_bill_items', function (Blueprint $table) {
            $table->boolean('apply_vat')->default(false);
            $table->id();
            $table->unsignedBigInteger('bill_id');
            $table->unsignedBigInteger('expense_head_id')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
        });
        Schema::create('chevron_money_receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('receipt_no');
            $table->date('receipt_date');
            $table->unsignedBigInteger('party_id')->nullable();
            $table->string('party_name')->nullable();
            $table->string('receipt_type', 10)->nullable();
            $table->timestamps();
        });
        $this->fundsTable();
        Schema::create('chevron_money_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receipt_id');
            $table->string('payment_type', 50);
            $table->unsignedBigInteger('fund_id')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
        });

        $this->app->instance(SourceRegistry::class, new SourceRegistry([Chevron\BillSource::class, Chevron\MoneyReceiptSource::class]));
    }

    private function group(string $code): int
    {
        return AccAccount::where('code', $code)->firstOrFail()->id;
    }

    private function rule(string $source, string $component, int $debit, int $credit, string $matchKey = ''): void
    {
        AccTransactionMapping::create([
            'source_type'      => $source, 'component' => $component, 'match_key' => $matchKey,
            'debit_account_id' => $debit, 'credit_account_id' => $credit,
        ]);
    }

    private function mapEverything(): void
    {
        $ar = $this->group('010204');
        $advance = $this->group('020106');
        $bank = $this->acc['bank']->id;
        $sales = $this->acc['sales']->id;

        $this->rule('chevron.bill', 'line', $ar, $sales);
        $this->rule('chevron.bill', 'commission', $ar, $sales);
        $this->rule('chevron.bill', 'advance_adjust', $advance, $ar);
        $this->rule('chevron.money_receipt', 'received_bill', $bank, $ar);
        $this->rule('chevron.money_receipt', 'received_advance', $bank, $advance);
        $this->rule('chevron.money_receipt', 'advance_adjust', $advance, $ar);
    }

    private function receipt(string $type, array $items, int $partyId, string $no = 'MR000001'): int
    {
        $id = DB::table('chevron_money_receipts')->insertGetId([
            'branch_id'    => 1, 'receipt_no' => $no, 'receipt_date' => '2026-11-19', 'party_id' => $partyId, 'party_name' => 'ABC Traders',
            'receipt_type' => $type, 'created_at' => '2026-11-19 10:00:00', 'updated_at' => '2026-11-19 10:00:00',
        ]);
        foreach ($items as [$paymentType, $accountId, $amount]) {
            DB::table('chevron_money_receipt_items')->insert(['receipt_id' => $id, 'payment_type' => $paymentType, 'fund_id' => $accountId, 'amount' => $amount]);
        }

        return $id;
    }

    private function bill(array $overrides = []): int
    {
        $id = DB::table('chevron_bills')->insertGetId($overrides + [
            'branch_id'  => 1, 'job_id' => null, 'customer_id' => 1, 'bill_no' => 'BILL-1', 'bill_type' => 'Import',
            'bill_date'  => '2026-11-21', 'commission_amount' => 4000, 'advance_amount' => 0,
            'created_at' => '2026-11-21 10:00:00', 'updated_at' => '2026-11-21 10:00:00',
        ]);
        DB::table('chevron_bill_items')->insert(['bill_id' => $id, 'expense_head_id' => 3, 'amount' => 3000]);

        return $id;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function entries(): array
    {
        return collect(app(PostingService::class)->entries($this->chevron(), Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30')))
            ->keyBy('ref')->all();
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<string, array<string, float>> account code => ['debit' => , 'credit' => ]
     */
    private function amounts(array $entry): array
    {
        return collect($entry['lines'])->groupBy('account_code')
            ->map(fn ($rows) => ['debit' => $rows->sum('debit'), 'credit' => $rows->sum('credit')])->all();
    }

    public function test_advance_receipt_credits_the_customers_advance_ledger(): void
    {
        $this->partyHeads();
        $customer = $this->chevronCustomer('ABC Traders');
        $this->mapEverything();
        $this->receipt('Advance', [['Bank Transfer', 1, 10000]], $customer->id);

        $entry = $this->entries()['chevron.money_receipt:1'];

        $this->assertSame('ready', $entry['status']);
        $this->assertSame(['0102020001' => ['debit' => 10000.0, 'credit' => 0.0], '0201060001' => ['debit' => 0.0, 'credit' => 10000.0]], $this->amounts($entry));
    }

    public function test_bill_receipt_credits_the_customers_receivable_ledger(): void
    {
        $this->partyHeads();
        $customer = $this->chevronCustomer('ABC Traders');
        $this->mapEverything();
        $this->receipt('Bill', [['Bank Transfer', 1, 6000]], $customer->id);

        $entry = $this->entries()['chevron.money_receipt:1'];

        $this->assertSame(['0102020001' => ['debit' => 6000.0, 'credit' => 0.0], '0102040001' => ['debit' => 0.0, 'credit' => 6000.0]], $this->amounts($entry));
    }

    public function test_bill_receipt_with_advance_adjustment_moves_advance_without_cash(): void
    {
        $this->partyHeads();
        $customer = $this->chevronCustomer('ABC Traders');
        $this->mapEverything();
        $this->receipt('Bill', [['Bank Transfer', 1, 4000], ['Advance Adjustment', null, 3000]], $customer->id);

        $entry = $this->entries()['chevron.money_receipt:1'];

        $this->assertSame([
            '0102020001' => ['debit' => 4000.0, 'credit' => 0.0],
            '0102040001' => ['debit' => 0.0, 'credit' => 7000.0],
            '0201060001' => ['debit' => 3000.0, 'credit' => 0.0],
        ], $this->amounts($entry));
    }

    public function test_legacy_receipt_without_a_type_is_treated_as_bill_collection(): void
    {
        $this->partyHeads();
        $customer = $this->chevronCustomer('ABC Traders');
        $this->mapEverything();
        $this->receipt('', [['Cash', 1, 500]], $customer->id);
        DB::table('chevron_money_receipts')->update(['receipt_type' => null]);

        $entry = $this->entries()['chevron.money_receipt:1'];

        $this->assertSame(500.0, $this->amounts($entry)['0102040001']['credit']);
    }

    public function test_bill_vat_is_its_own_part_and_credits_vat_payable(): void
    {
        $this->partyHeads();
        $customer = $this->chevronCustomer('ABC Traders');
        $this->mapEverything();
        $this->rule('chevron.bill', 'vat', $this->group('010204'), $this->acc['vat']->id);
        $this->bill(['customer_id' => $customer->id, 'vat_rate' => 15, 'vat_amount' => 450]);

        $entry = $this->entries()['chevron.bill:1'];

        $this->assertSame('ready', $entry['status']);
        $this->assertSame([
            '0102040001' => ['debit' => 7450.0, 'credit' => 0.0],
            '0401010001' => ['debit' => 0.0, 'credit' => 7000.0],
            '0201070001' => ['debit' => 0.0, 'credit' => 450.0],
        ], $this->amounts($entry));
    }

    public function test_bill_applies_advance_against_the_receivable(): void
    {
        $this->partyHeads();
        $customer = $this->chevronCustomer('ABC Traders');
        $this->mapEverything();
        $this->bill(['customer_id' => $customer->id, 'advance_amount' => 7000]);

        $entry = $this->entries()['chevron.bill:1'];

        $this->assertSame('ready', $entry['status']);
        $this->assertSame([
            '0102040001' => ['debit' => 7000.0, 'credit' => 7000.0],
            '0401010001' => ['debit' => 0.0, 'credit' => 7000.0],
            '0201060001' => ['debit' => 7000.0, 'credit' => 0.0],
        ], $this->amounts($entry));
    }

    public function test_bill_uses_its_own_customer_before_the_jobs_customer(): void
    {
        $this->partyHeads();
        $own = $this->chevronCustomer('Own Customer');
        $jobCustomer = $this->chevronCustomer('Job Customer');
        $this->mapEverything();
        DB::table('chevron_jobs')->insert(['id' => 1, 'customer_id' => $jobCustomer->id]);
        $this->bill(['customer_id' => $own->id, 'job_id' => 1]);

        $entry = $this->entries()['chevron.bill:1'];

        $this->assertSame('Own Customer', $entry['party_name']);
        $this->assertSame(7000.0, $this->amounts($entry)['0102040001']['debit']);
    }

    public function test_bill_falls_back_to_the_jobs_customer(): void
    {
        $this->partyHeads();
        $this->chevronCustomer('Someone Else');
        $jobCustomer = $this->chevronCustomer('Job Customer');
        $this->mapEverything();
        DB::table('chevron_jobs')->insert(['id' => 1, 'customer_id' => $jobCustomer->id]);
        $this->bill(['customer_id' => null, 'job_id' => 1]);

        $entry = $this->entries()['chevron.bill:1'];

        $this->assertSame('Job Customer', $entry['party_name']);
        $this->assertSame(7000.0, $this->amounts($entry)['0102040002']['debit']);
    }

    public function test_listing_does_not_create_ledgers_but_posting_does(): void
    {
        $customer = $this->chevronCustomerWithoutLedger('ABC Traders');
        $this->partyHeads();
        $this->mapEverything();
        $this->receipt('Advance', [['Bank Transfer', 1, 10000]], $customer->id);

        $entry = $this->entries()['chevron.money_receipt:1'];

        $this->assertSame('unmapped', $entry['status']);
        $this->assertStringContainsString('ABC Traders has no ledger yet', $entry['unmapped'][0]['label']);
        $this->assertSame(0, AccPartyLedger::count());

        $voucher = app(PostingService::class)->post(
            $this->chevron(), Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'),
            'chevron.money_receipt', 'chevron.money_receipt:1', null, null, $this->superUser()->id,
        );

        $this->assertSame('receipt', $voucher->voucher_type);
        $this->assertSame(2, AccPartyLedger::count());
        $this->assertSame(['0102020001', '0201060001'], $voucher->lines()->with('account')->get()->pluck('account.code')->sort()->values()->all());
        $this->assertSame('posted', $this->entries()['chevron.money_receipt:1']['status']);
    }

    public function test_posting_stamps_the_customer_on_the_ledger_line(): void
    {
        $this->partyHeads();
        $customer = $this->chevronCustomer('ABC Traders');
        $this->mapEverything();
        $this->receipt('Bill', [['Bank Transfer', 1, 6000]], $customer->id);

        $voucher = app(PostingService::class)->post(
            $this->chevron(), Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'),
            'chevron.money_receipt', 'chevron.money_receipt:1', null, null, $this->superUser()->id,
        );

        $line = $voucher->lines()->where('credit', '>', 0)->first();
        $this->assertSame(['customer', $customer->id, 'ABC Traders'], [$line->party_type, $line->party_id, $line->party_name]);
    }
}
