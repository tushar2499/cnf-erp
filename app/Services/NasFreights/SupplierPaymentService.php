<?php

namespace App\Services\NasFreights;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\SupplierPaymentActivityEnum;
use App\Helpers\NumberHelper;
use App\Models\Accounting\AccFund;
use App\Models\Accounting\AccVoucher;
use App\Models\NasFreights\NasFreightsBooking as Booking;
use App\Models\NasFreights\NasFreightsBranch;
use App\Models\NasFreights\NasFreightsSupplier as Supplier;
use App\Models\NasFreights\NasFreightsSupplierBill as Bill;
use App\Models\NasFreights\NasFreightsSupplierPayment as Payment;
use App\Models\NasFreights\NasFreightsSupplierPaymentAllocation as Allocation;
use App\Models\NasFreights\NasFreightsSupplierPaymentItem as Item;
use App\Services\ActivityLogService;
use App\Services\MoneyReceipt\CollectionSplit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payments of transport supplier bills, built like the transport money receipt (context/plans/083).
 */
class SupplierPaymentService
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function listQuery(int $branchId, ?string $type, ?string $from, ?string $to): Builder
    {
        return Payment::with(['items', 'allocations.bill.items.booking', 'allocations.booking'])
            ->where('branch_id', $branchId)
            ->when(in_array($type, Payment::paymentTypes(), true), fn ($q) => $q->where('payment_for', $type))
            ->when($from, fn ($q) => $q->whereDate('payment_date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('payment_date', '<=', $to));
    }

    /** The bills or jobs of a payment, as one line of the list. */
    public function referenceLabel(Payment $payment): string
    {
        if ($payment->payment_for === Payment::TYPE_BILL) {
            return $payment->allocations
                ->map(fn (Allocation $row) => $row->bill
                    ? $row->bill->pay_order_no.($row->bill->jobRefNo() ? ' ('.$row->bill->jobRefNo().')' : '')
                    : null)
                ->filter()->implode(', ');
        }

        $bookingNos = $payment->allocations->map(fn (Allocation $row) => $row->booking?->job_no)->filter()->implode(', ');

        if ($bookingNos === '') {
            return 'General advance';
        }

        return $payment->allocations->contains(fn (Allocation $row) => $row->booking_id === null) ? $bookingNos.' + General' : $bookingNos;
    }

    /** Matches the pay order number or the booking/job number of any row. */
    public function filterByReference(Builder $query, string $keyword): void
    {
        $like = "%{$keyword}%";

        $query->whereHas('allocations', fn (Builder $row) => $row->where(fn (Builder $match) => $match
            ->whereHas('bill', fn (Builder $bill) => $bill->where('pay_order_no', 'like', $like))
            ->orWhereHas('bill.items.booking', fn (Builder $booking) => $booking->where('job_no', 'like', $like))
            ->orWhereHas('booking', fn (Builder $booking) => $booking->where('job_no', 'like', $like))));
    }

    /**
     * @return Collection<int, array{id: int, text: string}>
     */
    public function searchParties(int $branchId, string $term): Collection
    {
        return $this->partiesQuery($branchId)
            ->where(fn (Builder $q) => $q->where('company_name', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%"))
            ->orderBy('company_name')->limit(20)
            ->get(['id', 'code', 'company_name'])
            ->map(fn (Supplier $party) => ['id' => $party->id, 'text' => implode(' | ', array_filter([$party->code, $party->company_name]))]);
    }

    /**
     * Confirmed bills of the supplier that still have a balance. When editing,
     * the payment's own amounts are left out of what is already paid.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function partyBills(int $branchId, int $partyId, ?int $paymentId): Collection
    {
        $payment = $paymentId ? Payment::where('branch_id', $branchId)->find($paymentId) : null;
        $own = $payment
            ? $payment->allocations()->whereNotNull('bill_id')->get()->mapWithKeys(fn (Allocation $a) => [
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

                // The keys are the ones the money receipt form reads: "received" is what we have paid.
                return [
                    'id'              => $bill->id,
                    'bill_no'         => $bill->pay_order_no,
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

    /** Money the supplier holds in advance: Advance payments and money above the bills, less what was adjusted. */
    public function advanceBalance(int $branchId, int $partyId, ?int $exceptPaymentId = null): float
    {
        $payments = fn (string $type) => Payment::query()
            ->where('branch_id', $branchId)
            ->where('supplier_id', $partyId)
            ->where('payment_for', $type)
            ->when($exceptPaymentId, fn (Builder $q) => $q->where('id', '!=', $exceptPaymentId));

        $paid = (float) $payments(Payment::TYPE_ADVANCE)->sum('amount_paid')
            + (float) Allocation::whereIn('payment_id', $payments(Payment::TYPE_BILL)->select('id'))->sum('excess_amount');
        $adjusted = (float) Item::where('payment_type', Payment::ADVANCE_ADJUSTMENT)
            ->whereIn('payment_id', $payments(Payment::TYPE_BILL)->select('id'))
            ->sum('amount');

        return round(round($paid, 2) - round($adjusted, 2), 2);
    }

    /**
     * Bookings of the branch that have a cover van of the supplier.
     *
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
     * Creates or updates a payment from validated form data.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(array $data, int $branchId, ?Payment $payment = null): Payment
    {
        return DB::transaction(function () use ($data, $branchId, $payment) {
            $type = $data['payment_for'];
            $partyId = (int) $data['party_id'];
            $items = collect($data['items'] ?? []);
            $allocations = collect($type === Payment::TYPE_BILL ? ($data['allocations'] ?? []) : []);
            $totalAmount = round((float) $items->sum('amount'), 2);
            $adjustmentTotal = round((float) $items->where('payment_type', Payment::ADVANCE_ADJUSTMENT)->sum('amount'), 2);

            if ($payment) {
                $payment = Payment::lockForUpdate()->findOrFail($payment->id);
                $this->refusePosted($payment, 'items');
            }

            // Supplier rows are the lock that serialises every change to a supplier's advance. Same order for everyone.
            $suppliers = collect([$payment?->supplier_id, $partyId])->filter()->map(fn ($id) => (int) $id)->unique()->sort()
                ->mapWithKeys(fn (int $id) => [$id => $this->lockSupplier($id)]);
            $party = $suppliers[$partyId] ?? null;

            if (! $party || ! $this->partiesQuery($branchId)->whereKey($partyId)->exists()) {
                throw ValidationException::withMessages(['party_id' => 'Select the supplier from the list.']);
            }

            $previousBillIds = [];
            $previousPot = null;
            $before = null;

            if ($payment) {
                $before = $this->activitySnapshot($payment);
                $previousPot = $payment->supplier_id ? (int) $payment->supplier_id : null;
                $previousBillIds = $payment->allocations()->whereNotNull('bill_id')->pluck('bill_id')->all();
            }

            if ($adjustmentTotal > 0) {
                if ($type !== Payment::TYPE_BILL) {
                    throw ValidationException::withMessages(['items' => 'Advance adjustment can only be used when paying bills.']);
                }

                $available = $this->advanceBalance($branchId, $partyId, $payment?->id);

                if (round($adjustmentTotal - $available, 2) > 0) {
                    throw ValidationException::withMessages([
                        'items' => 'Advance adjustment ('.number_format($adjustmentTotal, 2).') exceeds the available advance balance ('.number_format(max($available, 0), 2).').',
                    ]);
                }
            }

            $requestedBillIds = $allocations->pluck('bill_id')->map(fn ($id) => (int) $id)->all();
            $lockIds = collect($previousBillIds)->merge($requestedBillIds)->unique()->sort()->values();
            $bills = Bill::whereIn('id', $lockIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            if ($payment) {
                $payment->allocations()->delete();
                $bills->each->syncReceivedAmount();
            }

            $rows = $type === Payment::TYPE_BILL
                ? $this->billRows($allocations, $bills, $this->partyBillsQuery($branchId, $partyId)->whereIn('id', $requestedBillIds)->pluck('id')->flip(), $totalAmount, $adjustmentTotal)
                : $this->advanceRows($data, $branchId, $partyId, $totalAmount);

            $attributes = [
                'payment_date'     => $data['payment_date'],
                'payment_for'      => $type,
                'supplier_id'      => $partyId,
                'supplier_name'    => $party->company_name,
                'hard_copy_no'     => $data['hard_copy_no'] ?? null,
                'supplier_mr_no'   => $data['supplier_mr_no'] ?? null,
                'supplier_mr_date' => $data['supplier_mr_date'] ?? null,
                'amount_paid'      => $totalAmount,
                'note'             => $data['description'] ?? null,
            ];

            if ($payment) {
                // The one-bill columns of old payments would contradict the rows from here on.
                $payment->update($attributes + ['bill_id' => null, 'bill_no' => null, 'bill_amount' => 0, 'reference_no' => null, 'updated_by' => auth()->id()]);
                // Rows may be all that changed: the shown "last updated" date must still move.
                $payment->touch();
                $payment->items()->delete();
            } else {
                $payment = Payment::create($attributes + [
                    'payment_no' => Payment::generatePaymentNo(),
                    'branch_id'  => $branchId,
                    'entry_by'   => auth()->user()?->name ?? 'System',
                    'created_by' => auth()->id(),
                    'updated_by' => auth()->id(),
                ]);
            }

            foreach ($items as $item) {
                $isAdjustment = $item['payment_type'] === Payment::ADVANCE_ADJUSTMENT;

                $payment->items()->create([
                    'payment_type'       => $item['payment_type'],
                    'fund_id'            => $isAdjustment ? null : ($item['fund_id'] ?? null),
                    'cheque_card_holder' => $isAdjustment ? null : ($item['cheque_card_holder'] ?? null),
                    'cheque_card_no'     => $isAdjustment ? null : ($item['cheque_card_no'] ?? null),
                    'amount'             => $item['amount'],
                    'cheque_date'        => $isAdjustment ? null : ($item['cheque_date'] ?? null),
                ]);
            }

            $payment->allocations()->createMany($rows);
            $bills->each->syncReceivedAmount();

            foreach (array_unique(array_filter([$previousPot, $partyId])) as $supplierId) {
                $balance = $this->advanceBalance($branchId, $supplierId);

                if ($balance < -0.004) {
                    throw ValidationException::withMessages([
                        'items' => 'This change would leave the advance balance at '.number_format($balance, 2).'. Part of the advance is already adjusted against bills.',
                    ]);
                }
            }

            $before === null
                ? $this->logActivity($payment, SupplierPaymentActivityEnum::CREATE, ['attributes' => $this->activitySnapshot($payment)])
                : $this->logActivity($payment, SupplierPaymentActivityEnum::UPDATE, $this->activityLogService->difference($before, $this->activitySnapshot($payment)));

            return $payment;
        });
    }

    /**
     * @throws ValidationException when part of the payment's advance is already adjusted.
     */
    public function delete(Payment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);
            $this->refusePosted($payment, 'payment');
            $this->lockSupplier((int) $payment->supplier_id);

            $billIds = $payment->allocations()->whereNotNull('bill_id')->pluck('bill_id');
            $bills = Bill::whereIn('id', $billIds)->orderBy('id')->lockForUpdate()->get();

            $this->logActivity($payment, SupplierPaymentActivityEnum::DELETE, ['old' => $this->activitySnapshot($payment)]);

            $payment->allocations()->delete();
            $payment->items()->delete();
            $payment->delete();

            $bills->each->syncReceivedAmount();

            if ($payment->supplier_id && $this->advanceBalance((int) $payment->branch_id, (int) $payment->supplier_id) < -0.004) {
                throw ValidationException::withMessages([
                    'payment' => 'Part of this advance is already adjusted against bills, so the payment cannot be deleted.',
                ]);
            }
        });
    }

    /**
     * What the create and edit form shows.
     *
     * @return array<string, mixed>
     */
    public function formData(?Payment $payment, ?int $billId = null): array
    {
        $payment?->load(['items', 'allocations.booking']);
        $usedBankIds = $payment?->items->pluck('fund_id')->filter()->all() ?? [];

        $items = $payment?->items->map(fn (Item $i) => [
            'payment_type'       => $i->payment_type,
            'fund_id'            => $i->fund_id,
            'cheque_card_holder' => $i->cheque_card_holder,
            'cheque_card_no'     => $i->cheque_card_no,
            'amount'             => $i->amount,
            'cheque_date'        => $i->cheque_date?->format('Y-m-d'),
        ])->values()->all() ?? [];

        $billRows = $payment?->allocations->whereNotNull('bill_id')->map(fn (Allocation $a) => [
            'bill_id' => $a->bill_id,
            'amount'  => (float) $a->amount,
            'ait'     => (float) $a->ait_amount,
            'vat'     => (float) $a->vat_amount,
            'settle'  => (bool) $a->is_settled,
        ])->values()->all() ?? [];

        $bookingRows = $payment?->payment_for === Payment::TYPE_ADVANCE
            ? $payment->allocations->whereNotNull('booking_id')->map(fn (Allocation $a) => [
                'booking_id' => $a->booking_id,
                'booking_no' => $a->booking?->job_no,
                'amount'     => (float) $a->amount,
            ])->values()->all()
            : [];

        // After a failed save the form is drawn again from what was sent.
        if (old('payment_for')) {
            $items = array_values(old('items', []));
            $billRows = array_values(old('allocations', []));
            $numbers = Booking::whereIn('id', collect(old('booking_allocations', []))->pluck('booking_id')->filter())->pluck('job_no', 'id');
            $bookingRows = collect(old('booking_allocations', []))->map(fn (array $row) => [
                'booking_id' => (int) ($row['booking_id'] ?? 0),
                'booking_no' => $numbers[(int) ($row['booking_id'] ?? 0)] ?? null,
                'amount'     => $row['amount'] ?? '',
            ])->values()->all();
        }

        $picked = $billId && ! $payment && ! old('payment_for')
            ? Bill::where('branch_id', session('nas_freights_branch_id'))->where('status', 'Approved')->find($billId)
            : null;

        if ($picked && $picked->supplier_id && $picked->balance > 0) {
            $billRows = [['bill_id' => $picked->id, 'amount' => $picked->balance, 'ait' => 0, 'vat' => 0, 'settle' => false]];
        } else {
            $picked = null;
        }

        $partyId = (int) old('party_id', $payment?->supplier_id ?? $picked?->supplier_id);
        $partyName = $partyId ? (string) Supplier::whereKey($partyId)->value('company_name') : '';

        return [
            'payment'             => $payment,
            'partyId'             => $partyId ?: null,
            'partyName'           => $partyName,
            'rowPayTypes'         => Payment::rowPayTypes(),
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
    public function documentData(Payment $payment): array
    {
        $payment->load(['items.bank', 'allocations.bill.items.booking', 'allocations.booking']);
        $total = (float) $payment->amount_paid;

        return [
            'payment'       => $payment,
            'branch'        => NasFreightsBranch::find($payment->branch_id),
            'amountInWords' => NumberHelper::amountInWords($total),
            'billRows'      => $payment->allocations->whereNotNull('bill_id')->values(),
            'advanceRows'   => $payment->payment_for === Payment::TYPE_ADVANCE ? $payment->allocations->values() : collect(),
        ];
    }

    /**
     * Allocation rows of a Bill payment. Money above a bill's balance becomes the supplier advance.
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
                    "allocations.{$key}.bill_id" => 'This bill is not available for the selected supplier.',
                ]);
            }

            $balance = $bill->balance;

            if ($balance <= 0) {
                throw ValidationException::withMessages(["allocations.{$key}.amount" => $bill->pay_order_no.': This bill is already fully paid.']);
            }

            $split = CollectionSplit::make($balance, (float) ($row['amount'] ?? 0), (float) ($row['ait'] ?? 0), (float) ($row['vat'] ?? 0), ! empty($row['settle']));

            if ($problem = CollectionSplit::problem($balance, $split)) {
                throw ValidationException::withMessages(["allocations.{$key}.{$problem[0]}" => $bill->pay_order_no.': '.$problem[1]]);
            }

            $allocated += $split['amount'];
            $excess += $split['excess_amount'];
            $rows[] = ['bill_id' => $bill->id] + $split;
        }

        if (round($allocated - $totalAmount, 2) !== 0.0) {
            throw ValidationException::withMessages([
                'allocations' => 'Paid total ('.number_format($totalAmount, 2).') must equal the amount allocated to bills ('.number_format($allocated, 2).').',
            ]);
        }

        // Only money can go above a bill: an advance cannot be turned into a new advance.
        if (round($excess - ($totalAmount - $adjustmentTotal), 2) > 0) {
            throw ValidationException::withMessages(['items' => 'Advance adjustment cannot be more than what the bills still need.']);
        }

        return $rows;
    }

    /**
     * Allocation rows of an Advance payment: per booking/job, with the rest kept general.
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
                    "booking_allocations.{$key}.booking_id" => 'This booking/job is not available for the selected supplier.',
                ]);
            }

            $amount = round((float) $row['amount'], 2);
            $assigned += $amount;
            $rows[] = ['booking_id' => (int) $row['booking_id'], 'amount' => $amount];
        }

        $unassigned = round($totalAmount - $assigned, 2);

        if ($unassigned < 0) {
            throw ValidationException::withMessages([
                'booking_allocations' => 'Job-wise advance ('.number_format($assigned, 2).') cannot exceed the paid total ('.number_format($totalAmount, 2).').',
            ]);
        }

        if ($unassigned > 0) {
            $rows[] = ['amount' => $unassigned];
        }

        return $rows;
    }

    /** Suppliers of the branch, and any other supplier the branch has a bill of. */
    private function partiesQuery(int $branchId): Builder
    {
        return Supplier::query()->where(fn (Builder $q) => $q
            ->where('branch_id', $branchId)
            ->orWhereIn('id', Bill::where('branch_id', $branchId)->whereNotNull('supplier_id')->select('supplier_id')));
    }

    /**
     * Confirmed bills of the branch for the supplier. A paid bill is added only when it is one of the
     * edited payment's own.
     *
     * @param  list<int>  $ownBillIds
     */
    private function partyBillsQuery(int $branchId, int $partyId, array $ownBillIds = []): Builder
    {
        return Bill::query()
            ->where('branch_id', $branchId)
            ->where('supplier_id', $partyId)
            ->where(fn (Builder $q) => $q->where('status', 'Approved')->orWhereIn('id', $ownBillIds));
    }

    private function partyBookingsQuery(int $branchId, int $partyId): Builder
    {
        return Booking::query()
            ->where('branch_id', $branchId)
            ->whereHas('items', fn (Builder $item) => $item->where('supplier_id', $partyId))
            ->whereNotNull('job_no');
    }

    /** A posted voucher must not drift from its payment. */
    private function refusePosted(Payment $payment, string $field): void
    {
        $voucher = AccVoucher::where('source_ref', 'freights.supplier_payment:'.$payment->id)->posted()->first();

        if ($voucher) {
            throw ValidationException::withMessages([
                $field => "Voucher {$voucher->voucher_no} is posted. Cancel it in Accounting to change this payment.",
            ]);
        }
    }

    private function lockSupplier(int $supplierId): ?Supplier
    {
        return Supplier::whereKey($supplierId)->lockForUpdate()->first();
    }

    /**
     * The saved payment with its rows, for the activity log.
     *
     * @return array<string, mixed>
     */
    private function activitySnapshot(Payment $payment): array
    {
        $payment = $payment->fresh(['items', 'allocations.bill', 'allocations.booking']);

        return $this->activityLogService->values($payment) + [
            'payments'    => $payment->items
                ->map(fn (Item $item) => $item->payment_type.': '.number_format((float) $item->amount, 2))
                ->implode('; '),
            'allocations' => $payment->allocations
                ->map(function (Allocation $row) {
                    $label = $row->bill ? $row->bill->pay_order_no : ($row->booking?->job_no ?? 'Unassigned');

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
    private function logActivity(Payment $payment, SupplierPaymentActivityEnum $event, array $properties): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_SUPPLIER_PAYMENT,
            description: $event->value.': '.$payment->payment_no,
            subject: $payment,
            additionalProperties: $properties,
            event: $event->name,
        );
    }
}
