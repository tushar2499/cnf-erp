<?php

namespace App\Models\Chevron;

use App\Models\Accounting\AccFund;
use App\Models\Accounting\AccVoucher;
use App\Models\Concerns\HasAuditUsers;
use App\Models\Concerns\HasBillCollections;
use App\Services\Chevron\BillHeaderFields;
use App\Services\Chevron\BillNumber;
use Closure;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ChevronBill extends Model
{
    use HasAuditUsers;
    use HasBillCollections;

    /** Billing money that is not earned yet, so it has no revenue voucher. */
    public const TYPE_ADVANCE = 'Advance';

    public const TYPE_CNF = 'C&F';

    /** Key of this document in accounting. The bill list and the Posting screen use the same one. */
    public const ACCOUNTING_SOURCE = 'chevron.bill';

    /** The paper serials last restarted in this year. From it on, a new year does not restart them. */
    public const SERIAL_CONTINUES_FROM = 2026;

    /**
     * The address a print shows in place of partyAddress (context/plans/152). BillHeaderFields::forPrint sets it on
     * its own copy of the bill. It is never saved.
     */
    public ?string $printAddress = null;

    /**
     * What a bill reads from its job: the name the prints and pages use => the job's column (context/plans/131). The bill
     * has no such columns, so a value changed on the job shows on its bills at once.
     */
    public const FROM_JOB = [
        'delivery_date'     => 'delivery_date',
        'goods_description' => 'goods_name',
        'mate_code'         => 'mate_code',
        'po_no'             => 'po_no',
        'quantity'          => 'pack_quantity',
        'quantity_unit'     => 'pack_unit',
        'gross_weight'      => 'gross_weight',
        'gross_weight_unit' => 'gross_weight_unit',
        'lc_no'             => 'lc_no',
        'lc_ref'            => 'lca_no',
        'be_no'             => 'be_no',
        'be_date'           => 'be_date',
        'invoice_no'        => 'invoice_no',
        'invoice_ref'       => 'hbi_hawb_no',
        'invoice_date'      => 'invoice_date',
        'bl_no'             => 'bl_no',
        'bl_ref'            => 'mbl_mawb_no',
        'bl_date'           => 'bl_date',
        'assessable_value'  => 'assessable_value',
        'invoice_value_bdt' => 'invoice_value_2',
        'invoice_value'     => 'invoice_value_1',
        'currency_type'     => 'currency_type',
        'currency_rate'     => 'currency_rate',
    ];

    protected $fillable = [
        'bill_no', 'bill_serial', 'serial_branch_id', 'bill_year', 'bill_suffix', 'statement_bill_no',
        'branch_id', 'bill_type', 'bill_date',
        'job_id', 'customer_id',
        'quantity_remark', 'opc_iv_bc_ic', 'hs_code', 'remarks',
        'sub_total', 'commission_on', 'commission_rate', 'commission_amount', 'billing_case',
        'vat_rate', 'vat_amount',
        'total_payable', 'less_customs_duty_tax', 'income_tax_cnf_com', 'round_off',
        'net_payable', 'advance_amount', 'due_amount', 'received_amount', 'status',
        'received_ait', 'received_vat', 'settled_amount', 'excess_amount', 'bank_fund_id',
    ];

    protected function casts(): array
    {
        return [
            'bill_date'    => 'date',
            'bank_fund_id' => 'integer',
        ];
    }

    /**
     * Narrows a fund query to the accounts a bill may name: an active bank account, or the one it already has
     * (context/plans/142).
     */
    public static function bankAccountChoice(?int $savedFundId): Closure
    {
        return fn ($query) => $query
            ->where(fn ($inner) => $inner->where('fund_type', AccFund::TYPE_BANK)->where('is_active', true))
            ->orWhere('id', $savedFundId);
    }

    /**
     * The account the bill prints for payment. Not every bill has one, and only some prints show it.
     */
    public function bankFund(): BelongsTo
    {
        return $this->belongsTo(AccFund::class, 'bank_fund_id');
    }

    public function job()
    {
        return $this->belongsTo(ChevronJob::class, 'job_id');
    }

    /**
     * A name of FROM_JOB reads the bill's job, a partial job with its main job's value where its own is blank
     * (context/plans/094). Null without a job.
     *
     * @param  string  $key
     */
    public function getAttribute($key): mixed
    {
        if (! isset(self::FROM_JOB[$key])) {
            return parent::getAttribute($key);
        }

        return $this->job ? BillHeaderFields::jobWithParentValues($this->job)->getAttribute(self::FROM_JOB[$key]) : null;
    }

    /**
     * The customer whose print format the bill is printed in (context/plans/035). Not every bill has one.
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(ChevronCustomer::class, 'customer_id');
    }

    /**
     * The number of the bill's job. The bill keeps no copy of it (context/plans/043).
     */
    protected function jobNo(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->job?->job_no);
    }

    /**
     * Who the bill is to: its customer, else the party named on the job.
     */
    protected function partyName(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->customer ? $this->customer->name : $this->job?->party_name);
    }

    /**
     * The customer's address. Without one, the job's address, when the job is for the same party. A print that shows
     * another address has it in printAddress.
     */
    protected function partyAddress(): Attribute
    {
        return Attribute::get(function (): ?string {
            if ($this->printAddress !== null) {
                return $this->printAddress;
            }

            if (filled($this->customer?->address)) {
                return $this->customer->address;
            }

            return $this->jobIsForBillParty() ? $this->job->party_address : null;
        });
    }

    /**
     * The address written on the job, for the party the bill is to: the job's own, else the main job's on a partial
     * job (context/plans/152). Null when there is none or the job is for another party.
     */
    public function jobAddress(): ?string
    {
        if (! $this->jobIsForBillParty()) {
            return null;
        }

        $address = filled($this->job->party_address) ? $this->job->party_address : $this->job->parent?->party_address;

        return filled($address) ? $address : null;
    }

    private function jobIsForBillParty(): bool
    {
        $job = $this->job;
        $customer = $this->customer;

        return $job && (! $customer || ($job->customer_id
            ? (int) $job->customer_id === (int) $customer->id
            : $job->party_name === $customer->name));
    }

    /**
     * What rounding adds to (plus) or takes off (minus) the net payable of a bill, so it has no paisa
     * (context/plans/125). A half goes up.
     */
    public static function roundOffOf(float $netPayable): float
    {
        return round(round($netPayable) - $netPayable, 2);
    }

    /**
     * The round off with its sign, as it is shown: +0.33, -0.12, 0.00. Empty for a bill that keeps paisa.
     */
    protected function roundOffText(): Attribute
    {
        return Attribute::get(function (): string {
            if ($this->round_off === null) {
                return '';
            }

            $amount = round((float) $this->round_off, 2);

            return ($amount > 0 ? '+' : '').number_format($amount, 2);
        });
    }

    /**
     * The VAT of an amount (context/plans/079). The bill's VAT is this of everything it applies to.
     */
    public static function vatOn(float $rate, float $base): float
    {
        return round($base * $rate / 100, 2);
    }

    /**
     * The VAT percentage as it is written: 15, 7.5.
     */
    protected function vatRateText(): Attribute
    {
        return Attribute::get(fn (): string => rtrim(rtrim(number_format((float) $this->vat_rate, 2, '.', ''), '0'), '.'));
    }

    /**
     * The bill's VAT shared between the blocks of a print, by the amount of each block that has VAT. The last such
     * block takes the rounding remainder, so the blocks always add up to the bill.
     *
     * @param  array<int|string, float>  $bases  the amount with VAT of each block
     * @return array<int|string, float>
     */
    public function vatShares(array $bases): array
    {
        $shares = array_map(fn () => 0.0, $bases);
        $taxed = array_keys(array_filter($bases, fn (float|int $base) => round($base, 2) != 0.0));
        $last = array_pop($taxed) ?? array_key_last($bases);

        foreach ($taxed as $key) {
            $shares[$key] = self::vatOn((float) $this->vat_rate, (float) $bases[$key]);
        }

        if ($last !== null) {
            $shares[$last] = round((float) $this->vat_amount - array_sum($shares), 2);
        }

        return $shares;
    }

    public static function billTypes(): array
    {
        return [self::TYPE_CNF, 'Transport', self::TYPE_ADVANCE, 'Others'];
    }

    /**
     * The posted accounting voucher of this bill, whichever screen posted it.
     */
    public function postedVoucher(): HasOne
    {
        return $this->hasOne(AccVoucher::class, 'source_id')
            ->where('source_type', self::ACCOUNTING_SOURCE)
            ->posted();
    }

    /**
     * Only the bill's own branch may edit, delete or post it, also when the active branch is the main branch.
     */
    public function belongsToBranch(int $branchId): bool
    {
        return (int) $this->branch_id === $branchId;
    }

    /**
     * Whether the branch may read the bill, edit it and change its number: its own, or every bill for the main
     * branch. Delete and voucher posting stay with belongsToBranch().
     */
    public function isOpenToBranch(int $branchId): bool
    {
        return $this->belongsToBranch($branchId) || ChevronBranch::isMain($branchId);
    }

    /**
     * Why the bill can no longer be changed, or null when it can.
     */
    public function lockReason(): ?string
    {
        return $this->postedVoucher
            ? "Voucher {$this->postedVoucher->voucher_no} is posted. Cancel it in Accounting to change this bill."
            : null;
    }

    public function isEditable(): bool
    {
        return $this->lockReason() === null;
    }

    /**
     * lockReason() inside a transaction that is about to change the bill. It is a locking read, so a voucher committed
     * after the transaction took its snapshot is still seen.
     */
    public function currentLockReason(): ?string
    {
        $this->setRelation('postedVoucher', $this->postedVoucher()->sharedLock()->first());

        return $this->lockReason();
    }

    /**
     * Whether posting is offered. The voucher preview still checks the customer, the amounts and the ledgers.
     */
    public function canBePosted(): bool
    {
        return ! $this->postedVoucher && $this->bill_type !== self::TYPE_ADVANCE && (float) $this->total_payable > 0;
    }

    /**
     * The value printed beside the commission: the value of a percentage commission, else (minimum, maximum, fixed,
     * slab) the value the customer's rule for the case is based on, else the assessable value, else the invoice
     * value. Null when the bill has no such value.
     */
    public function commissionValue(?string $ruleBase): ?float
    {
        $assessable = (float) $this->assessable_value;
        $invoice = (float) $this->invoice_value_bdt;
        $base = in_array($this->commission_on, ['ASSESSABLE', 'INVOICE VALUE'], true) ? $this->commission_on : $ruleBase;

        $value = match ($base) {
            'ASSESSABLE'    => $assessable,
            'INVOICE VALUE' => $invoice,
            default         => $assessable ?: $invoice,
        };

        return $value > 0 ? $value : null;
    }

    /**
     * MINIMUM or MAXIMUM when a limit set the commission and not its rate, else empty. The saved mode says so: the
     * amount is as billed, and the job's value it was worked out from may have changed since.
     */
    public function commissionLimit(): string
    {
        return in_array($this->commission_on, ['MINIMUM', 'MAXIMUM'], true) ? $this->commission_on : '';
    }

    public static function commissionOnOptions(): array
    {
        return ['ASSESSABLE', 'INVOICE VALUE', ...self::typedAmountCommissionModes()];
    }

    /**
     * The commission modes where the amount is typed (or comes from a billing rule) and the rate is 0. The other two
     * work the amount out from the rate and the invoice or assessable value. The form, the script and the save all read this list.
     *
     * @return list<string>
     */
    public static function typedAmountCommissionModes(): array
    {
        return ['MINIMUM', 'MAXIMUM', 'FIXED', 'SLAB'];
    }

    /**
     * The serial of a new bill (context/plans/048 and 070), as the column keeps it.
     */
    public static function nextBillSerial(string $prefix = ChevronJobTypeSeries::DEFAULT_PREFIX): int
    {
        return (int) self::nextWrittenSerial($prefix);
    }

    /**
     * The serial of a new bill as its number shows it: the 2-digit prefix and a running number, such as 003127 or
     * 1010000. Bills of one prefix share a series, that a new year does not restart. No bill of any branch or year may
     * already have the serial, in the ERP or as the number on its paper bill. It carries on from the highest of those
     * in the prefix among the years from SERIAL_CONTINUES_FROM and passes over used ones. Old bills share serials, so
     * this is checked here and not by a database key. Call inside the transaction that saves the bill: the lock makes a
     * second save wait.
     */
    private static function nextWrittenSerial(string $prefix): string
    {
        $used = [];
        $highest = 0;

        foreach (static::lockForUpdate()->toBase()->get(['bill_no', 'bill_serial', 'bill_year', 'statement_bill_no']) as $bill) {
            // The column drops leading zeros, so the ERP serial is read from the number when the two agree.
            $written = preg_match('/^\d+/', (string) $bill->bill_no, $part) === 1 && (int) $part[0] === (int) $bill->bill_serial
                ? $part[0]
                : (string) $bill->bill_serial;

            // The paper number carries the Dhaka or transport prefix, which the ERP serial of an upload does not.
            foreach ([$written, BillNumber::paperDigits($bill->statement_bill_no)] as $serial) {
                if ($serial === '') {
                    continue;
                }

                $used[(int) $serial] = true;

                if ((int) $bill->bill_year >= self::SERIAL_CONTINUES_FROM) {
                    $highest = max($highest, ChevronJobTypeSeries::running($serial, $prefix) ?? 0);
                }
            }
        }

        $running = $highest + 1;

        while (isset($used[(int) ChevronJobTypeSeries::serial($prefix, $running)])) {
            $running++;
        }

        return ChevronJobTypeSeries::serial($prefix, $running);
    }

    /**
     * Every serial a paper running number may be written with: under each bill prefix, transport's and 00.
     *
     * @param  list<int>  $runnings
     * @return list<int>
     */
    public static function writtenSerials(array $runnings): array
    {
        return ChevronJobTypeSeries::pluck('bill_prefix')
            ->merge(ChevronBranch::get()->pluck('transport_bill_prefix')->filter())
            ->push(ChevronJobTypeSeries::DEFAULT_PREFIX, ChevronJobTypeSeries::TRANSPORT_PREFIX)
            ->unique()
            ->crossJoin($runnings)
            ->map(fn (array $pair) => (int) ChevronJobTypeSeries::serial($pair[0], $pair[1]))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * What uploaded bills may not repeat among these written serials, by BillNumber::seriesKey(). A serial of a bill
     * made in the ERP is taken in every branch. A serial of a statement bill is taken in its own branch, because two
     * branches can have the same one on paper.
     *
     * @param  list<int>  $serials
     * @return array<string, true>
     */
    public static function seriesTaken(array $serials, bool $lock = false, ?int $ignoreId = null): array
    {
        $query = static::query()->whereNotNull('serial_branch_id')->whereIn('bill_serial', array_values(array_unique($serials)));
        if ($ignoreId) {
            $query->whereKeyNot($ignoreId);
        }
        if ($lock) {
            $query->lockForUpdate();
        }

        $branchIds = ChevronBranch::pluck('id');

        $taken = [];
        foreach ($query->toBase()->get(['serial_branch_id', 'bill_year', 'bill_serial', 'bill_suffix', 'statement_bill_no']) as $bill) {
            foreach ($bill->statement_bill_no === null ? $branchIds : [$bill->serial_branch_id] as $branchId) {
                $taken[BillNumber::seriesKey((int) $branchId, (int) $bill->bill_year, (int) $bill->bill_serial, (string) $bill->bill_suffix)] = true;
            }
        }

        return $taken;
    }

    /**
     * The number of a new bill for a job branch, with the columns that keep its parts. $seriesPrefix is
     * ChevronJob::billSeriesPrefix(). Call inside the transaction that saves the bill.
     *
     * @return array{bill_no: string, bill_serial: int, serial_branch_id: int, bill_year: int, bill_suffix: string}
     */
    public static function numberInSeries(int $branchId, int $year, string $prefix, string $seriesPrefix = ChevronJobTypeSeries::DEFAULT_PREFIX): array
    {
        $serial = self::nextWrittenSerial($seriesPrefix);

        return [
            'bill_no'          => BillNumber::format((int) $serial, $prefix, (string) ChevronBranch::whereKey($branchId)->value('code'), $year, width: strlen($serial)),
            'bill_serial'      => (int) $serial,
            'serial_branch_id' => $branchId,
            'bill_year'        => $year,
            'bill_suffix'      => '',
        ];
    }

    /**
     * This bill's number with another customer prefix. A number that does not have the four parts comes back as it is.
     */
    public function billNoWithPrefix(string $prefix): string
    {
        $parts = explode('/', (string) $this->bill_no);

        if (count($parts) !== 4) {
            return (string) $this->bill_no;
        }

        $parts[1] = $prefix;

        return implode('/', $parts);
    }

    public function items()
    {
        return $this->hasMany(ChevronBillItem::class, 'bill_id');
    }

    /**
     * Advance drawn from a customer's advance balance by bills of a branch (the bill's `advance_amount`),
     * optionally ignoring one bill. Bills not linked to a customer never draw from the balance.
     */
    public static function advanceApplied(int $branchId, int $customerId, ?int $exceptBillId = null): float
    {
        return round((float) static::query()
            ->where('branch_id', $branchId)
            ->where('customer_id', $customerId)
            ->when($exceptBillId, fn ($q) => $q->where('id', '!=', $exceptBillId))
            ->sum('advance_amount'), 2);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(ChevronMoneyReceiptAllocation::class, 'bill_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(ChevronBranch::class, 'branch_id');
    }

    /**
     * Advance money collected from the customer for this bill's job, one entry per Advance receipt, oldest first.
     * Empty when the bill has no job or no customer can be found for it.
     *
     * @return Collection<int, array{receipt_id: int, receipt_no: string, receipt_date: ?Carbon, amount: float}>
     */
    public function advanceCollections(): Collection
    {
        $customerId = $this->customer_id ?: $this->job?->customer_id;

        if (! $customerId || ! $this->job_id) {
            return collect();
        }

        return ChevronMoneyReceipt::advanceCollectionsForJob((int) $this->branch_id, (int) $customerId, (int) $this->job_id);
    }

    /**
     * Money receipts collected against this bill, one entry per receipt, oldest first.
     *
     * @return Collection<int, array{receipt_id: int, branch_id: int, receipt_no: string, receipt_date: ?Carbon, pay_type: ?string, amount: float}>
     */
    public function receiptCollections(): Collection
    {
        return $this->allocations()
            ->with('receipt:id,branch_id,receipt_no,receipt_date,pay_type')
            ->get()
            ->filter(fn (ChevronMoneyReceiptAllocation $allocation) => $allocation->receipt !== null)
            ->groupBy('receipt_id')
            ->map(fn (Collection $rows) => [
                'receipt_id'   => (int) $rows->first()->receipt_id,
                'branch_id'    => (int) $rows->first()->receipt->branch_id,
                'receipt_no'   => (string) $rows->first()->receipt->receipt_no,
                'receipt_date' => $rows->first()->receipt->receipt_date,
                'pay_type'     => $rows->first()->receipt->pay_type,
                'amount'       => round((float) $rows->sum('amount'), 2),
            ])
            ->sortBy(fn (array $row) => ($row['receipt_date']?->format('Y-m-d') ?? '').'-'.str_pad((string) $row['receipt_id'], 10, '0', STR_PAD_LEFT))
            ->values();
    }

    /** Money receipts collect against what was due when the bill was made (see HasBillCollections). */
    public function collectableAmount(): float
    {
        return (float) $this->due_amount;
    }
}
