<?php

namespace App\Services\NasFreights;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\MoneyReceiptActivityEnum;
use App\Helpers\NumberHelper;
use App\Models\Accounting\AccFund;
use App\Models\Accounting\AccVoucher;
use App\Models\NasFreights\NasFreightsBooking as Booking;
use App\Models\NasFreights\NasFreightsBranch;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\NasFreights\NasFreightsCustomerBill as Bill;
use App\Models\NasFreights\NasFreightsTransportMoneyReceipt as Receipt;
use App\Models\NasFreights\NasFreightsTransportMoneyReceiptAllocation as Allocation;
use App\Models\NasFreights\NasFreightsTransportMoneyReceiptItem as Item;
use App\Services\ActivityLogService;
use App\Services\MoneyReceipt\CollectionSplit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Money receipts of transport customer bills (context/plans/069). Export and import have their own services.
 */
class TransportMoneyReceiptService
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function listQuery(int $branchId, ?string $type, ?string $from, ?string $to): Builder
    {
        return Receipt::with(['items', 'allocations.bill.items.booking', 'allocations.booking'])
            ->where('branch_id', $branchId)
            ->when(in_array($type, Receipt::receiptTypes(), true), fn ($q) => $q->where('receipt_type', $type))
            ->when($from, fn ($q) => $q->whereDate('receipt_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('receipt_date', '<=', $to))
            ->orderByDesc('id');
    }

    /** The bills or jobs of a receipt, as one line of the list. */
    public function referenceLabel(Receipt $receipt): string
    {
        if ($receipt->receipt_type === Receipt::TYPE_BILL) {
            return $receipt->allocations
                ->map(fn (Allocation $row) => $row->bill
                    ? $this->billNo($row->bill).($row->bill->jobRefNo() ? ' ('.$row->bill->jobRefNo().')' : '')
                    : null)
                ->filter()->implode(', ');
        }

        $bookingNos = $receipt->allocations->map(fn (Allocation $row) => $row->booking?->job_no)->filter()->implode(', ');

        if ($bookingNos === '') {
            return 'General advance';
        }

        return $receipt->allocations->contains(fn (Allocation $row) => $row->booking_id === null) ? $bookingNos.' + General' : $bookingNos;
    }

    /** Matches the bill number or the booking/job number of any row. */
    public function filterByReference(Builder $query, string $keyword): void
    {
        $like = "%{$keyword}%";

        $query->whereHas('allocations', fn (Builder $row) => $row->where(fn (Builder $match) => $match
            ->whereHas('bill', fn (Builder $bill) => $bill->where('bill_no', 'like', $like))
            ->orWhereHas('bill.items.booking', fn (Builder $booking) => $booking->where('job_no', 'like', $like))
            ->orWhereHas('booking', fn (Builder $booking) => $booking->where('job_no', 'like', $like))));
    }

    /**
     * @return Collection<int, array{id: int, text: string}>
     */
    public function searchParties(string $term): Collection
    {
        return NasFreightsCustomer::forBusiness(Receipt::businessType())
            ->where(fn (Builder $q) => $q->where('name', 'like', "%{$term}%")->orWhere('customer_id', 'like', "%{$term}%"))
            ->orderBy('name')->limit(20)
            ->get(['id', 'customer_id', 'name'])
            ->map(fn (NasFreightsCustomer $party) => ['id' => $party->id, 'text' => implode(' | ', array_filter([$party->customer_id, $party->name]))]);
    }

    /**
     * Confirmed bills of the customer that still have a balance. When editing,
     * the receipt's own collection is left out of what is already collected.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function partyBills(int $branchId, int $partyId, ?int $receiptId): Collection
    {
        $receipt = $receiptId ? Receipt::where('branch_id', $branchId)->find($receiptId) : null;
        $own = $receipt
            ? $receipt->allocations()->whereNotNull('bill_id')->get()->mapWithKeys(fn (Allocation $a) => [
                $a->bill_id => (float) $a->amount + (float) $a->ait_amount + (float) $a->vat_amount
                    + (float) $a->settled_amount - (float) $a->excess_amount,
            ])
            : collect();

        return $this->partyBillsQuery($branchId, $partyId, $own->keys()->all())
            ->with('items.booking')
            ->orderBy('bill_date')
            ->orderBy('id')
            ->get()
            ->map(function (Bill $bill) use ($own) {
                $ownAmount = (float) ($own[$bill->id] ?? 0);

                return [
                    'id'              => $bill->id,
                    'bill_no'         => $this->billNo($bill),
                    'bill_date'       => $bill->bill_date?->format('d-M-Y'),
                    'job_no'          => $bill->jobRefNo(),
                    'due_amount'      => $bill->collectableAmount(),
                    'received_amount' => round($bill->coveredAmount() - $ownAmount, 2),
                    'balance'         => round($bill->balance + $ownAmount, 2),
                ];
            })
            ->filter(fn (array $row) => $row['balance'] > 0)
            ->values();
    }

    /** Money the party has in advance: Advance receipts and money above the bills, less what was adjusted. */
    public function advanceBalance(int $branchId, int $partyId, ?int $exceptReceiptId = null): float
    {
        $receipts = fn (string $type) => Receipt::query()
            ->where('branch_id', $branchId)
            ->where('customer_id', $partyId)
            ->where('receipt_type', $type)
            ->when($exceptReceiptId, fn (Builder $q) => $q->where('id', '!=', $exceptReceiptId));

        $received = (float) $receipts(Receipt::TYPE_ADVANCE)->sum('total_amount')
            + (float) Allocation::whereIn('receipt_id', $receipts(Receipt::TYPE_BILL)->select('id'))->sum('excess_amount');
        $adjusted = (float) Item::where('payment_type', Receipt::ADVANCE_ADJUSTMENT)
            ->whereIn('receipt_id', $receipts(Receipt::TYPE_BILL)->select('id'))
            ->sum('amount');

        return round(round($received, 2) - round($adjusted, 2), 2);
    }

    /**
     * @return array{results: Collection<int, array{id: int, text: string}>, pagination: array{more: bool}}
     */
    public function partyBookings(int $branchId, int $partyId, string $term, int $page): array
    {
        $perPage = 30;
        $bookings = $this->partyBookingsQuery($branchId, $partyId)
            ->when($term !== '', fn (Builder $q) => $q->where('job_no', 'like', "%{$term}%"))
            ->orderByDesc('id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage + 1)
            ->get(['id', 'job_no']);

        return [
            'results'    => $bookings->take($perPage)->map(fn (Booking $b) => ['id' => $b->id, 'text' => $b->job_no])->values(),
            'pagination' => ['more' => $bookings->count() > $perPage],
        ];
    }

    /**
     * Creates or updates a receipt from validated form data.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(array $data, int $branchId, ?Receipt $receipt = null): Receipt
    {
        return DB::transaction(function () use ($data, $branchId, $receipt) {
            $type = $data['receipt_type'];
            $partyId = (int) $data['party_id'];
            $items = collect($data['items'] ?? []);
            $allocations = collect($type === Receipt::TYPE_BILL ? ($data['allocations'] ?? []) : []);
            $totalAmount = round((float) $items->sum('amount'), 2);
            $adjustmentTotal = round((float) $items->where('payment_type', Receipt::ADVANCE_ADJUSTMENT)->sum('amount'), 2);

            if ($receipt) {
                $receipt = Receipt::lockForUpdate()->findOrFail($receipt->id);
                $this->refusePosted($receipt, 'items');
            }

            // Customer rows are the lock that serialises every change to a customer's advance. Same order for everyone.
            $customers = collect([$receipt?->customer_id, $partyId])->filter()->map(fn ($id) => (int) $id)->unique()->sort()
                ->mapWithKeys(fn (int $id) => [$id => $this->lockCustomer($id)]);
            $party = $customers[$partyId] ?? null;

            if (! $party) {
                throw ValidationException::withMessages(['party_id' => 'Select the customer from the list.']);
            }

            $previousBillIds = [];
            $previousPot = null;
            $before = null;

            if ($receipt) {
                $before = $this->activitySnapshot($receipt);
                $previousPot = (int) $receipt->customer_id;
                $previousBillIds = $receipt->allocations()->whereNotNull('bill_id')->pluck('bill_id')->all();
            }

            if ($adjustmentTotal > 0) {
                if ($type !== Receipt::TYPE_BILL) {
                    throw ValidationException::withMessages(['items' => 'Advance adjustment can only be used when collecting against bills.']);
                }

                $available = $this->advanceBalance($branchId, $partyId, $receipt?->id);

                if (round($adjustmentTotal - $available, 2) > 0) {
                    throw ValidationException::withMessages([
                        'items' => 'Advance adjustment ('.number_format($adjustmentTotal, 2).') exceeds the available advance balance ('.number_format(max($available, 0), 2).').',
                    ]);
                }
            }

            $requestedBillIds = $allocations->pluck('bill_id')->map(fn ($id) => (int) $id)->all();
            $lockIds = collect($previousBillIds)->merge($requestedBillIds)->unique()->sort()->values();
            $bills = Bill::whereIn('id', $lockIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            if ($receipt) {
                $receipt->allocations()->delete();
                $bills->each->syncReceivedAmount();
            }

            $rows = $type === Receipt::TYPE_BILL
                ? $this->billRows($allocations, $bills, $this->partyBillsQuery($branchId, $partyId)->whereIn('id', $requestedBillIds)->pluck('id')->flip(), $totalAmount, $adjustmentTotal)
                : $this->advanceRows($data, $branchId, $partyId, $totalAmount);

            $attributes = [
                'receipt_date'      => $data['receipt_date'],
                'receipt_type'      => $type,
                'customer_id'       => $partyId,
                'party_name'        => $party->name,
                'hard_copy_no'      => $data['hard_copy_no'] ?? null,
                'total_amount'      => $totalAmount,
                'description'       => $data['description'] ?? null,
            ];

            if ($receipt) {
                $receipt->update($attributes + ['updated_by' => auth()->id()]);
                // Rows may be all that changed: the shown "last updated" date must still move.
                $receipt->touch();
                $receipt->items()->delete();
            } else {
                $receipt = Receipt::create($attributes + [
                    'receipt_no' => Receipt::generateReceiptNo(),
                    'branch_id'  => $branchId,
                    'created_by' => auth()->id(),
                    'updated_by' => auth()->id(),
                ]);
            }

            foreach ($items as $item) {
                $isAdjustment = $item['payment_type'] === Receipt::ADVANCE_ADJUSTMENT;

                $receipt->items()->create([
                    'payment_type'       => $item['payment_type'],
                    'fund_id'            => $isAdjustment ? null : ($item['fund_id'] ?? null),
                    'cheque_card_holder' => $isAdjustment ? null : ($item['cheque_card_holder'] ?? null),
                    'cheque_card_no'     => $isAdjustment ? null : ($item['cheque_card_no'] ?? null),
                    'amount'             => $item['amount'],
                    'cheque_date'        => $isAdjustment ? null : ($item['cheque_date'] ?? null),
                ]);
            }

            $receipt->allocations()->createMany($rows);
            $bills->each->syncReceivedAmount();

            foreach (array_unique(array_filter([$previousPot, $partyId])) as $customerId) {
                $balance = $this->advanceBalance($branchId, $customerId);

                if ($balance < -0.004) {
                    throw ValidationException::withMessages([
                        'items' => 'This change would leave the advance balance at '.number_format($balance, 2).'. Part of the advance is already adjusted against bills.',
                    ]);
                }
            }

            $before === null
                ? $this->logActivity($receipt, MoneyReceiptActivityEnum::CREATE, ['attributes' => $this->activitySnapshot($receipt)])
                : $this->logActivity($receipt, MoneyReceiptActivityEnum::UPDATE, $this->activityLogService->difference($before, $this->activitySnapshot($receipt)));

            return $receipt;
        });
    }

    /**
     * @throws ValidationException when part of the receipt's advance is already adjusted.
     */
    public function delete(Receipt $receipt): void
    {
        DB::transaction(function () use ($receipt) {
            $receipt = Receipt::lockForUpdate()->findOrFail($receipt->id);
            $this->refusePosted($receipt, 'receipt');
            $this->lockCustomer((int) $receipt->customer_id);

            $billIds = $receipt->allocations()->whereNotNull('bill_id')->pluck('bill_id');
            $bills = Bill::whereIn('id', $billIds)->orderBy('id')->lockForUpdate()->get();

            $this->logActivity($receipt, MoneyReceiptActivityEnum::DELETE, ['old' => $this->activitySnapshot($receipt)]);

            $receipt->allocations()->delete();
            $receipt->items()->delete();
            $receipt->delete();

            $bills->each->syncReceivedAmount();

            if ($this->advanceBalance((int) $receipt->branch_id, (int) $receipt->customer_id) < -0.004) {
                throw ValidationException::withMessages([
                    'receipt' => 'Part of this advance is already adjusted against bills, so the receipt cannot be deleted.',
                ]);
            }
        });
    }

    /**
     * What the create and edit form shows.
     *
     * @return array<string, mixed>
     */
    public function formData(?Receipt $receipt, ?int $billId = null): array
    {
        $receipt?->load(['items', 'allocations.booking']);
        $usedBankIds = $receipt?->items->pluck('fund_id')->filter()->all() ?? [];

        $items = $receipt?->items->map(fn (Item $i) => [
            'payment_type'       => $i->payment_type,
            'fund_id'            => $i->fund_id,
            'cheque_card_holder' => $i->cheque_card_holder,
            'cheque_card_no'     => $i->cheque_card_no,
            'amount'             => $i->amount,
            'cheque_date'        => $i->cheque_date?->format('Y-m-d'),
        ])->values()->all() ?? [];

        $billRows = $receipt?->allocations->whereNotNull('bill_id')->map(fn (Allocation $a) => [
            'bill_id' => $a->bill_id,
            'amount'  => (float) $a->amount,
            'ait'     => (float) $a->ait_amount,
            'vat'     => (float) $a->vat_amount,
            'settle'  => (bool) $a->is_settled,
        ])->values()->all() ?? [];

        $bookingRows = $receipt?->receipt_type === Receipt::TYPE_ADVANCE
            ? $receipt->allocations->whereNotNull('booking_id')->map(fn (Allocation $a) => [
                'booking_id' => $a->booking_id,
                'booking_no' => $a->booking?->job_no,
                'amount'     => (float) $a->amount,
            ])->values()->all()
            : [];

        // After a failed save the form is drawn again from what was sent.
        if (old('receipt_type')) {
            $items = array_values(old('items', []));
            $billRows = array_values(old('allocations', []));
            $numbers = Booking::whereIn('id', collect(old('booking_allocations', []))->pluck('booking_id')->filter())->pluck('job_no', 'id');
            $bookingRows = collect(old('booking_allocations', []))->map(fn (array $row) => [
                'booking_id' => (int) ($row['booking_id'] ?? 0),
                'booking_no' => $numbers[(int) ($row['booking_id'] ?? 0)] ?? null,
                'amount'     => $row['amount'] ?? '',
            ])->values()->all();
        }

        $picked = $billId && ! $receipt && ! old('receipt_type')
            ? Bill::where('branch_id', session('nas_freights_branch_id'))->where('status', 'Approved')->find($billId)
            : null;

        if ($picked && $picked->balance > 0) {
            $billRows = [['bill_id' => $picked->id, 'amount' => $picked->balance, 'ait' => 0, 'vat' => 0, 'settle' => false]];
        } else {
            $picked = null;
        }

        $partyId = (int) old('party_id', $receipt?->customer_id ?? $picked?->customer_id);
        $partyName = $partyId ? (string) NasFreightsCustomer::whereKey($partyId)->value('name') : '';

        return [
            'receipt'             => $receipt,
            'partyId'             => $partyId ?: null,
            'partyName'           => $partyName,
            'receiptTypes'        => Receipt::receiptTypes(),
            'rowPayTypes'         => Receipt::rowPayTypes(),
            'banks'               => AccFund::forSlug('nas-freights')->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $usedBankIds))
                ->orderBy('account_name')
                ->get(['id', 'account_name', 'account_no', 'bank_name'])
                ->toArray(),
            'existingItems'       => $items,
            'existingBillRows'    => $billRows,
            'existingBookingRows' => $bookingRows,
            'pickedBill'          => $picked !== null,
        ];
    }

    /**
     * What the view and print pages show.
     *
     * @return array<string, mixed>
     */
    public function documentData(Receipt $receipt): array
    {
        $receipt->load(['items.bank', 'allocations.bill.items.booking', 'allocations.booking']);
        $total = (float) $receipt->total_amount;

        return [
            'receipt'       => $receipt,
            'branch'        => NasFreightsBranch::find($receipt->branch_id),
            'amountInWords' => NumberHelper::amountInWords($total),
            'billRows'      => $receipt->allocations->whereNotNull('bill_id')->values(),
            'advanceRows'   => $receipt->receipt_type === Receipt::TYPE_ADVANCE ? $receipt->allocations->values() : collect(),
        ];
    }

    /**
     * Allocation rows of a Bill receipt. Money above a bill's balance becomes the party's advance.
     *
     * @param  Collection<int|string, array<string, mixed>>  $allocations
     * @param  Collection<int, Bill>  $bills
     * @param  Collection<int, int>  $allowedIds
     * @return list<array<string, mixed>>
     */
    private function billRows(Collection $allocations, Collection $bills, Collection $allowedIds, float $totalAmount, float $adjustmentTotal): array
    {
        $rows = [];
        $allocated = 0.0;
        $excess = 0.0;

        foreach ($allocations as $key => $row) {
            $bill = $bills->get((int) $row['bill_id']);

            if (! $bill || ! $allowedIds->has($bill->id)) {
                throw ValidationException::withMessages([
                    "allocations.{$key}.bill_id" => 'This bill is not available for the selected customer.',
                ]);
            }

            $balance = $bill->balance;
            $split = CollectionSplit::make($balance, (float) ($row['amount'] ?? 0), (float) ($row['ait'] ?? 0), (float) ($row['vat'] ?? 0), ! empty($row['settle']));

            if ($problem = CollectionSplit::problem($balance, $split)) {
                throw ValidationException::withMessages(["allocations.{$key}.{$problem[0]}" => $this->billNo($bill).': '.$problem[1]]);
            }

            $allocated += $split['amount'];
            $excess += $split['excess_amount'];
            $rows[] = ['bill_id' => $bill->id] + $split;
        }

        if (round($allocated - $totalAmount, 2) !== 0.0) {
            throw ValidationException::withMessages([
                'allocations' => 'Collected total ('.number_format($totalAmount, 2).') must equal the amount allocated to bills ('.number_format($allocated, 2).').',
            ]);
        }

        // Only money can go above a bill: an advance cannot be turned into a new advance.
        if (round($excess - ($totalAmount - $adjustmentTotal), 2) > 0) {
            throw ValidationException::withMessages(['items' => 'Advance adjustment cannot be more than what the bills still need.']);
        }

        return $rows;
    }

    /**
     * Allocation rows of an Advance receipt: per booking/job, with the rest kept general.
     *
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function advanceRows(array $data, int $branchId, int $partyId, float $totalAmount): array
    {
        $requested = collect(($data['advance_mode'] ?? '') === 'general' ? [] : ($data['booking_allocations'] ?? []));
        $allowed = $this->partyBookingsQuery($branchId, $partyId)->whereIn('id', $requested->pluck('booking_id'))->pluck('id')->flip();
        $rows = [];
        $assigned = 0.0;

        foreach ($requested as $key => $row) {
            if (! $allowed->has((int) $row['booking_id'])) {
                throw ValidationException::withMessages([
                    "booking_allocations.{$key}.booking_id" => 'This booking/job is not available for the selected party.',
                ]);
            }

            $amount = round((float) $row['amount'], 2);
            $assigned += $amount;
            $rows[] = ['booking_id' => (int) $row['booking_id'], 'amount' => $amount];
        }

        $unassigned = round($totalAmount - $assigned, 2);

        if ($unassigned < 0) {
            throw ValidationException::withMessages([
                'booking_allocations' => 'Job-wise advance ('.number_format($assigned, 2).') cannot exceed the collected total ('.number_format($totalAmount, 2).').',
            ]);
        }

        if ($unassigned > 0) {
            $rows[] = ['amount' => $unassigned];
        }

        return $rows;
    }

    /**
     * Confirmed bills of the branch for the customer. A paid bill is added only when it is one of the
     * edited receipt's own.
     *
     * @param  list<int>  $ownBillIds
     */
    private function partyBillsQuery(int $branchId, int $partyId, array $ownBillIds = []): Builder
    {
        return Bill::query()
            ->where('branch_id', $branchId)
            ->where('customer_id', $partyId)
            ->where(fn (Builder $q) => $q->where('status', 'Approved')->orWhereIn('id', $ownBillIds));
    }

    private function partyBookingsQuery(int $branchId, int $partyId): Builder
    {
        return Booking::query()
            ->where('branch_id', $branchId)
            ->where('customer_id', $partyId)
            ->whereNotNull('job_no');
    }

    /** A posted voucher must not drift from its receipt. */
    private function refusePosted(Receipt $receipt, string $field): void
    {
        $voucher = AccVoucher::where('source_ref', 'freights.money_receipt:'.$receipt->id)->posted()->first();

        if ($voucher) {
            throw ValidationException::withMessages([
                $field => "Voucher {$voucher->voucher_no} is posted. Cancel it in Accounting to change this receipt.",
            ]);
        }
    }

    private function lockCustomer(int $customerId): ?Model
    {
        return NasFreightsCustomer::whereKey($customerId)->lockForUpdate()->first();
    }

    /** The bill number, as it is printed. */
    private function billNo(Bill $bill): string
    {
        return $bill->bill_no;
    }

    /**
     * The saved receipt with its payments and allocations, for the activity log.
     *
     * @return array<string, mixed>
     */
    private function activitySnapshot(Receipt $receipt): array
    {
        $receipt = $receipt->fresh(['items', 'allocations.bill', 'allocations.booking']);

        return $this->activityLogService->values($receipt) + [
            'payments'    => $receipt->items
                ->map(fn (Item $item) => $item->payment_type.': '.number_format((float) $item->amount, 2))
                ->implode('; '),
            'allocations' => $receipt->allocations
                ->map(function (Allocation $row) {
                    $label = $row->bill ? $this->billNo($row->bill) : ($row->booking?->job_no ?? 'Unassigned');

                    return $label.': '.number_format((float) $row->amount, 2)
                        .collect(['AIT' => $row->ait_amount, 'VAT' => $row->vat_amount, 'Settled' => $row->settled_amount, 'Excess' => $row->excess_amount])
                            ->filter(fn ($value) => (float) $value > 0)
                            ->map(fn ($value, $name) => ", {$name} ".number_format((float) $value, 2))
                            ->implode('');
                })
                ->implode('; '),
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function logActivity(Receipt $receipt, MoneyReceiptActivityEnum $event, array $properties): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_MONEY_RECEIPT,
            description: $event->value.': '.$receipt->receipt_no,
            subject: $receipt,
            additionalProperties: $properties,
            event: $event->name,
        );
    }
}
