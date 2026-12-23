<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\Activity\MoneyReceiptActivityEnum;
use App\Enums\NasFreights\FreightReceiptDirectionEnum;
use App\Helpers\NumberHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\NasFreights\FreightReceipt\FreightReceiptRequest;
use App\Http\Requests\NasFreights\FreightReceipt\SaveFreightReceiptRequest;
use App\Models\Company;
use App\Models\NasFreights\NasFreightsBank;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\NasFreights\NasFreightsFreightBooking;
use App\Models\NasFreights\NasFreightsFreightReceipt as Receipt;
use App\Models\NasFreights\NasFreightsOverseasAgent;
use App\Services\ActivityLogService;
use App\Services\MoneyReceipt\CollectionSplit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

/**
 * Money receipts of freight export and freight import bills (context/plans/068). The child class names the
 * direction. The money rules are those of the Chevron receipt: Amount, AIT, VAT, Settle and over-collection.
 */
abstract class FreightMoneyReceiptController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    abstract protected function direction(): FreightReceiptDirectionEnum;

    public function index(FreightReceiptRequest $request)
    {
        $direction = $this->direction();

        if (! $request->ajax()) {
            return view('nas-freights.freight-money-receipts.index', ['direction' => $direction]);
        }

        $user = $request->user();
        $type = $request->input('receipt_type');

        $query = Receipt::with([
            'items',
            'allocations.'.$direction->allocationBillRelation().'.'.$direction->bookingRelation(),
            'allocations.'.$direction->allocationBookingRelation(),
        ])
            ->where('direction', $direction->value)
            ->where('branch_id', $this->branchId())
            ->when(in_array($type, Receipt::receiptTypes(), true), fn ($q) => $q->where('receipt_type', $type))
            ->when($request->input('from_date'), fn ($q, $date) => $q->whereDate('receipt_date', '>=', $date))
            ->when($request->input('to_date'), fn ($q, $date) => $q->whereDate('receipt_date', '<=', $date))
            ->orderByDesc('id');

        return DataTables::of($query)
            ->addIndexColumn()
            ->editColumn('receipt_date', fn (Receipt $r) => $r->receipt_date?->format('d M Y') ?? '—')
            ->editColumn('total_amount', fn (Receipt $r) => number_format((float) $r->total_amount, 2))
            ->addColumn('reference', fn (Receipt $r) => $this->referenceLabel($r))
            ->filterColumn('reference', fn (Builder $q, string $keyword) => $this->filterByReference($q, $keyword))
            ->addColumn('pay_types', fn (Receipt $r) => $r->items->pluck('payment_type')->unique()->implode(', ') ?: '—')
            ->addColumn('action', function (Receipt $r) use ($direction, $user) {
                $name = e($r->receipt_no);
                $link = fn (string $route, string $style, string $icon, string $title, string $extra = '') => '<a href="'.route($direction->routeName($route), $r->id)
                    .'" class="btn btn-sm btn-outline-'.$style.' py-0 px-1" title="'.$title.'" aria-label="'.$title.' receipt '.$name.'"'.$extra.'><i class="fa fa-'.$icon.'" aria-hidden="true"></i></a> ';
                $html = '';

                if ($user->hasPermission($direction->permission('view'))) {
                    $html .= $link('show', 'info', 'eye', 'View');
                }
                if ($user->hasPermission($direction->permission('print'))) {
                    $html .= $link('print', 'dark', 'print', 'Print', ' target="_blank" rel="noopener"');
                }
                if ($user->hasPermission($direction->permission('edit'))) {
                    $html .= $link('edit', 'primary', 'edit', 'Edit');
                }
                if ($user->hasPermission($direction->permission('delete'))) {
                    $html .= '<button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 btn-delete" data-url="'.route($direction->routeName('destroy'), $r->id)
                        .'" data-name="'.$name.'" title="Delete" aria-label="Delete receipt '.$name.'"><i class="fa fa-trash" aria-hidden="true"></i></button>';
                }

                return $html;
            })
            ->removeColumn('items', 'allocations')
            ->rawColumns(['action'])
            ->make(true);
    }

    public function create(FreightReceiptRequest $request)
    {
        return view('nas-freights.freight-money-receipts.create', $this->formData(null));
    }

    public function store(SaveFreightReceiptRequest $request)
    {
        $receipt = $this->persist($request);

        return redirect()->route($this->direction()->routeName('index'))
            ->with('success', "Money receipt {$receipt->receipt_no} created successfully.");
    }

    public function edit(FreightReceiptRequest $request, Receipt $freightReceipt)
    {
        $this->guardReceipt($freightReceipt);

        return view('nas-freights.freight-money-receipts.create', $this->formData($freightReceipt));
    }

    public function update(SaveFreightReceiptRequest $request, Receipt $freightReceipt)
    {
        $this->guardReceipt($freightReceipt);
        $this->persist($request, $freightReceipt);

        return redirect()->route($this->direction()->routeName('index'))
            ->with('success', 'Money receipt updated successfully.');
    }

    public function destroy(FreightReceiptRequest $request, Receipt $freightReceipt): JsonResponse
    {
        $this->guardReceipt($freightReceipt);
        $direction = $this->direction();

        try {
            DB::transaction(function () use ($freightReceipt, $direction) {
                $receipt = Receipt::lockForUpdate()->findOrFail($freightReceipt->id);
                $this->lockParty($receipt->party_type, $receipt->partyId());

                $billIds = $receipt->allocations()->whereNotNull($direction->billColumn())->pluck($direction->billColumn());
                $bills = $direction->billModel()::whereIn('id', $billIds)->orderBy('id')->lockForUpdate()->get();

                $this->logActivity($receipt, MoneyReceiptActivityEnum::DELETE, ['old' => $this->activitySnapshot($receipt)]);

                $receipt->allocations()->delete();
                $receipt->items()->delete();
                $receipt->delete();

                $bills->each->syncReceivedAmount();

                if (Receipt::advanceBalance($receipt->pot()) < -0.004) {
                    throw ValidationException::withMessages([
                        'receipt' => 'Part of this advance is already adjusted against bills, so the receipt cannot be deleted.',
                    ]);
                }
            });
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->validator->errors()->first()], 422);
        }

        return response()->json(['message' => 'Money receipt deleted.']);
    }

    public function show(FreightReceiptRequest $request, Receipt $freightReceipt)
    {
        return view('nas-freights.freight-money-receipts.show', $this->documentData($freightReceipt) + [
            'canEdit' => (bool) $request->user()->hasPermission($this->direction()->permission('edit')),
        ]);
    }

    public function printView(FreightReceiptRequest $request, Receipt $freightReceipt)
    {
        return view('nas-freights.freight-money-receipts.print', $this->documentData($freightReceipt) + [
            'company' => Company::where('slug', 'nas-freights')->first(),
        ]);
    }

    public function searchParties(FreightReceiptRequest $request): JsonResponse
    {
        $term = (string) $request->input('q', '');

        $parties = $request->input('party_type') === Receipt::PARTY_AGENT && in_array(Receipt::PARTY_AGENT, $this->direction()->partyTypes(), true)
            ? NasFreightsOverseasAgent::where('name', 'like', "%{$term}%")->orderBy('name')->limit(20)->get(['id', 'name'])
            : NasFreightsCustomer::forBusiness($this->direction()->businessType())
                ->where('name', 'like', "%{$term}%")->orderBy('name')->limit(20)->get(['id', 'name']);

        return response()->json(['results' => $parties->map(fn ($p) => ['id' => $p->id, 'text' => $p->name])]);
    }

    /**
     * Bills of the party, in the receipt's currency, that still have a balance. When editing,
     * `receipt_id` leaves that receipt's own collection out of what is already collected.
     */
    public function partyBills(FreightReceiptRequest $request): JsonResponse
    {
        $direction = $this->direction();
        $partyId = $request->integer('party_id');

        if (! $partyId) {
            return response()->json(['bills' => []]);
        }

        $own = collect();

        if ($request->filled('receipt_id')) {
            $receipt = Receipt::where('direction', $direction->value)->where('branch_id', $this->branchId())->find($request->integer('receipt_id'));
            $own = $receipt
                ? $receipt->allocations()->whereNotNull($direction->billColumn())->get()->mapWithKeys(fn ($a) => [
                    $a->{$direction->billColumn()} => (float) $a->amount + (float) $a->ait_amount + (float) $a->vat_amount
                        + (float) $a->settled_amount - (float) $a->excess_amount,
                ])
                : collect();
        }

        $bills = $this->partyBillsQuery((string) $request->input('party_type'), $partyId, (string) $request->input('currency'))
            ->with($direction->bookingRelation())
            ->orderBy('bill_date')
            ->orderBy('id')
            ->get()
            ->map(function (Model $bill) use ($own) {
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

        return response()->json(['bills' => $bills]);
    }

    public function partyAdvance(FreightReceiptRequest $request): JsonResponse
    {
        if (! $request->integer('party_id')) {
            return response()->json(['balance' => 0]);
        }

        $pot = $this->pot((string) $request->input('party_type'), $request->integer('party_id'), (string) $request->input('currency'));

        return response()->json(['balance' => Receipt::advanceBalance($pot, $request->integer('receipt_id') ?: null)]);
    }

    public function partyBookings(FreightReceiptRequest $request): JsonResponse
    {
        $direction = $this->direction();
        $column = $direction->bookingNoColumn();
        $term = trim((string) $request->input('q'));
        $page = max(1, $request->integer('page', 1));
        $perPage = 30;

        $bookings = $this->partyBookingsQuery((string) $request->input('party_type'), $request->integer('party_id'))
            ->when($term !== '', fn (Builder $q) => $q->where($column, 'like', "%{$term}%"))
            ->orderByDesc('id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage + 1)
            ->get(['id', $column]);

        return response()->json([
            'results'    => $bookings->take($perPage)->map(fn ($b) => ['id' => $b->id, 'text' => $b->{$column}])->values(),
            'pagination' => ['more' => $bookings->count() > $perPage],
        ]);
    }

    private function persist(SaveFreightReceiptRequest $request, ?Receipt $receipt = null): Receipt
    {
        return DB::transaction(function () use ($request, $receipt) {
            $direction = $this->direction();
            $data = $request->validated();
            $type = $data['receipt_type'];
            $partyType = $data['party_type'];
            $partyId = (int) $data['party_id'];
            $pot = $this->pot($partyType, $partyId, $data['currency']);
            $items = collect($data['items'] ?? []);
            $allocations = collect($type === Receipt::TYPE_BILL ? ($data['allocations'] ?? []) : []);
            $totalAmount = round((float) $items->sum('amount'), 2);
            $adjustmentTotal = round((float) $items->where('payment_type', Receipt::ADVANCE_ADJUSTMENT)->sum('amount'), 2);
            $billColumn = $direction->billColumn();

            if (! in_array($partyType, $direction->partyTypes(), true)) {
                throw ValidationException::withMessages(['party_id' => 'Select a customer.']);
            }

            if ($receipt) {
                $receipt = Receipt::lockForUpdate()->findOrFail($receipt->id);
            }

            // Party rows are the lock that serialises every change to a party's advance. Same order for everyone.
            $parties = collect([$receipt ? [$receipt->party_type, $receipt->partyId()] : null, [$partyType, $partyId]])
                ->filter()->sortBy(fn (array $p) => $p[0].'-'.$p[1])
                ->map(fn (array $p) => [$p, $this->lockParty($p[0], $p[1])]);
            $party = $parties->first(fn (array $row) => $row[0] === [$partyType, $partyId])[1] ?? null;

            if (! $party) {
                throw ValidationException::withMessages(['party_id' => 'Select the party from the list.']);
            }

            $previousBillIds = [];
            $previousPot = null;
            $before = null;

            if ($receipt) {
                $before = $this->activitySnapshot($receipt);
                $previousPot = $receipt->pot();
                $previousBillIds = $receipt->allocations()->whereNotNull($billColumn)->pluck($billColumn)->all();
            }

            if ($adjustmentTotal > 0) {
                if ($type !== Receipt::TYPE_BILL) {
                    throw ValidationException::withMessages(['items' => 'Advance adjustment can only be used when collecting against bills.']);
                }

                $available = Receipt::advanceBalance($pot, $receipt?->id);

                if (round($adjustmentTotal - $available, 2) > 0) {
                    throw ValidationException::withMessages([
                        'items' => 'Advance adjustment ('.number_format($adjustmentTotal, 2).') exceeds the available advance balance ('.number_format(max($available, 0), 2).').',
                    ]);
                }
            }

            $requestedBillIds = $allocations->pluck('bill_id')->map(fn ($id) => (int) $id)->all();
            $lockIds = collect($previousBillIds)->merge($requestedBillIds)->unique()->sort()->values();
            $bills = $direction->billModel()::whereIn('id', $lockIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            if ($receipt) {
                $receipt->allocations()->delete();
                $bills->each->syncReceivedAmount();
            }

            $rows = $type === Receipt::TYPE_BILL
                ? $this->billRows($allocations, $bills, $this->partyBillsQuery($partyType, $partyId, $data['currency'])->whereIn('id', $requestedBillIds)->pluck('id')->flip(), $totalAmount, $adjustmentTotal)
                : $this->advanceRows($data, $partyType, $partyId, $totalAmount);

            $attributes = [
                'receipt_date'      => $data['receipt_date'],
                'receipt_type'      => $type,
                'party_type'        => $partyType,
                'customer_id'       => $partyType === Receipt::PARTY_CUSTOMER ? $partyId : null,
                'overseas_agent_id' => $partyType === Receipt::PARTY_AGENT ? $partyId : null,
                'party_name'        => $party->name,
                'currency'          => $data['currency'],
                'exchange_rate'     => $data['currency'] === 'BDT' ? 1 : $data['exchange_rate'],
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
                    'direction'  => $direction,
                    'receipt_no' => Receipt::generateReceiptNo($direction),
                    'branch_id'  => $this->branchId(),
                    'created_by' => auth()->id(),
                    'updated_by' => auth()->id(),
                ]);
            }

            foreach ($items as $item) {
                $isAdjustment = $item['payment_type'] === Receipt::ADVANCE_ADJUSTMENT;

                $receipt->items()->create([
                    'payment_type'       => $item['payment_type'],
                    'bank_id'            => $isAdjustment ? null : ($item['bank_id'] ?? null),
                    'cheque_card_holder' => $isAdjustment ? null : ($item['cheque_card_holder'] ?? null),
                    'cheque_card_no'     => $isAdjustment ? null : ($item['cheque_card_no'] ?? null),
                    'amount'             => $item['amount'],
                    'cheque_date'        => $isAdjustment ? null : ($item['cheque_date'] ?? null),
                ]);
            }

            $receipt->allocations()->createMany($rows);
            $bills->each->syncReceivedAmount();

            foreach (array_filter([$previousPot, $pot]) as $affected) {
                $balance = Receipt::advanceBalance($affected);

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
     * Allocation rows of a Bill receipt. Money above a bill's balance becomes the party's advance.
     *
     * @param  Collection<int|string, array<string, mixed>>  $allocations
     * @param  Collection<int, Model>  $bills
     * @param  Collection<int, int>  $allowedIds
     * @return list<array<string, mixed>>
     */
    private function billRows(Collection $allocations, Collection $bills, Collection $allowedIds, float $totalAmount, float $adjustmentTotal): array
    {
        $direction = $this->direction();
        $rows = [];
        $allocated = 0.0;
        $excess = 0.0;

        foreach ($allocations as $key => $row) {
            $bill = $bills->get((int) $row['bill_id']);

            if (! $bill || ! $allowedIds->has($bill->id)) {
                throw ValidationException::withMessages([
                    "allocations.{$key}.bill_id" => 'This bill is not available for the selected party and currency.',
                ]);
            }

            $balance = $bill->balance;
            $split = CollectionSplit::make($balance, (float) ($row['amount'] ?? 0), (float) ($row['ait'] ?? 0), (float) ($row['vat'] ?? 0), ! empty($row['settle']));

            if ($problem = CollectionSplit::problem($balance, $split)) {
                throw ValidationException::withMessages(["allocations.{$key}.{$problem[0]}" => $this->billNo($bill).': '.$problem[1]]);
            }

            $allocated += $split['amount'];
            $excess += $split['excess_amount'];
            $rows[] = [
                $direction->billColumn()    => $bill->id,
                $direction->bookingColumn() => $bill->{$direction->billBookingKey()},
            ] + $split;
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
    private function advanceRows(array $data, string $partyType, int $partyId, float $totalAmount): array
    {
        $direction = $this->direction();
        $requested = collect(($data['advance_mode'] ?? '') === 'general' ? [] : ($data['booking_allocations'] ?? []));
        $allowed = $this->partyBookingsQuery($partyType, $partyId)->whereIn('id', $requested->pluck('booking_id'))->pluck('id')->flip();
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
            $rows[] = [$direction->bookingColumn() => (int) $row['booking_id'], 'amount' => $amount];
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
     * Bills of the active branch that are billed to the party, in one currency. Freight bills have no confirm step,
     * so every saved bill can be collected.
     */
    private function partyBillsQuery(string $partyType, int $partyId, string $currency): Builder
    {
        $direction = $this->direction();

        return $direction->billModel()::query()
            ->where('branch_id', $this->branchId())
            ->where('currency', $currency)
            ->when($direction === FreightReceiptDirectionEnum::EXPORT, fn (Builder $q) => $q->where('bill_type', $partyType))
            ->whereHas($direction->bookingRelation(), fn (Builder $booking) => $booking->where(Receipt::partyColumn($partyType), $partyId));
    }

    private function partyBookingsQuery(string $partyType, int $partyId): Builder
    {
        return $this->direction()->bookingModel()::query()
            ->where('branch_id', $this->branchId())
            ->where(Receipt::partyColumn($partyType), $partyId);
    }

    private function lockParty(string $partyType, int $partyId): ?Model
    {
        $model = $partyType === Receipt::PARTY_AGENT ? NasFreightsOverseasAgent::class : NasFreightsCustomer::class;

        return $model::whereKey($partyId)->lockForUpdate()->first();
    }

    /**
     * @return array{direction: FreightReceiptDirectionEnum, branch_id: int, party_type: string, party_id: int, currency: string}
     */
    private function pot(string $partyType, int $partyId, string $currency): array
    {
        return [
            'direction'  => $this->direction(),
            'branch_id'  => $this->branchId(),
            'party_type' => $partyType,
            'party_id'   => $partyId,
            'currency'   => $currency,
        ];
    }

    private function branchId(): int
    {
        return (int) session('nas_freights_branch_id');
    }

    private function guardReceipt(Receipt $receipt): void
    {
        abort_unless($receipt->direction === $this->direction() && (int) $receipt->branch_id === $this->branchId(), 404);
    }

    /** The bill number with its own Bill Ref prefix, as it is printed. */
    private function billNo(Model $bill): string
    {
        return $bill->bill_no.$bill->bill_prefix_ref;
    }

    private function referenceLabel(Receipt $receipt): string
    {
        $direction = $this->direction();

        if ($receipt->receipt_type === Receipt::TYPE_BILL) {
            return $receipt->allocations
                ->map(function ($row) use ($direction) {
                    $bill = $row->{$direction->allocationBillRelation()};

                    return $bill ? $this->billNo($bill).($bill->jobRefNo() ? ' ('.$bill->jobRefNo().')' : '') : null;
                })
                ->filter()->implode(', ');
        }

        $bookingNos = $receipt->allocations
            ->map(fn ($row) => $row->{$direction->allocationBookingRelation()}?->{$direction->bookingNoColumn()})
            ->filter()->implode(', ');

        if ($bookingNos === '') {
            return 'General advance';
        }

        return $receipt->allocations->contains(fn ($row) => $row->{$direction->bookingColumn()} === null) ? $bookingNos.' + General' : $bookingNos;
    }

    /** Matches the bill number or the booking/job number of any row. */
    private function filterByReference(Builder $query, string $keyword): void
    {
        $direction = $this->direction();
        $like = "%{$keyword}%";

        $query->whereHas('allocations', fn (Builder $row) => $row->where(fn (Builder $match) => $match
            ->whereHas($direction->allocationBillRelation(), fn (Builder $bill) => $bill->where('bill_no', 'like', $like))
            ->orWhereHas($direction->allocationBillRelation().'.'.$direction->bookingRelation(), fn (Builder $booking) => $booking->where($direction->bookingNoColumn(), 'like', $like))
            ->orWhereHas($direction->allocationBookingRelation(), fn (Builder $booking) => $booking->where($direction->bookingNoColumn(), 'like', $like))));
    }

    /**
     * What the create and edit form shows.
     *
     * @return array<string, mixed>
     */
    private function formData(?Receipt $receipt): array
    {
        $direction = $this->direction();
        $receipt?->load(['items', 'allocations.'.$direction->allocationBookingRelation()]);

        $usedBankIds = $receipt?->items->pluck('bank_id')->filter()->all() ?? [];

        $items = $receipt?->items->map(fn ($i) => [
            'payment_type'       => $i->payment_type,
            'bank_id'            => $i->bank_id,
            'cheque_card_holder' => $i->cheque_card_holder,
            'cheque_card_no'     => $i->cheque_card_no,
            'amount'             => $i->amount,
            'cheque_date'        => $i->cheque_date?->format('Y-m-d'),
        ])->values()->all() ?? [];

        $billRows = $receipt?->allocations->whereNotNull($direction->billColumn())
            ->map(fn ($a) => [
                'bill_id' => $a->{$direction->billColumn()},
                'amount'  => (float) $a->amount,
                'ait'     => (float) $a->ait_amount,
                'vat'     => (float) $a->vat_amount,
                'settle'  => (bool) $a->is_settled,
            ])->values()->all() ?? [];

        $bookingRows = $receipt?->receipt_type === Receipt::TYPE_ADVANCE
            ? $receipt->allocations->whereNotNull($direction->bookingColumn())->map(fn ($a) => [
                'booking_id' => $a->{$direction->bookingColumn()},
                'booking_no' => $a->{$direction->allocationBookingRelation()}?->{$direction->bookingNoColumn()},
                'amount'     => (float) $a->amount,
            ])->values()->all()
            : [];

        // After a failed save the form is drawn again from what was sent.
        if (old('receipt_type')) {
            $items = array_values(old('items', []));
            $billRows = array_values(old('allocations', []));
            $numbers = $direction->bookingModel()::whereIn('id', collect(old('booking_allocations', []))->pluck('booking_id')->filter())
                ->pluck($direction->bookingNoColumn(), 'id');
            $bookingRows = collect(old('booking_allocations', []))->map(fn ($row) => [
                'booking_id' => (int) ($row['booking_id'] ?? 0),
                'booking_no' => $numbers[(int) ($row['booking_id'] ?? 0)] ?? null,
                'amount'     => $row['amount'] ?? '',
            ])->values()->all();
        }

        $partyType = (string) old('party_type', $receipt?->party_type ?? Receipt::PARTY_CUSTOMER);
        $partyId = (int) old('party_id', $receipt?->partyId());
        $partyName = $partyId
            ? (string) ($partyType === Receipt::PARTY_AGENT ? NasFreightsOverseasAgent::whereKey($partyId)->value('name') : NasFreightsCustomer::whereKey($partyId)->value('name'))
            : '';

        return [
            'direction'          => $direction,
            'receipt'            => $receipt,
            'partyType'          => $partyType,
            'partyId'            => $partyId ?: null,
            'partyName'          => $partyName,
            'currencies'         => NasFreightsFreightBooking::currencies(),
            'receiptTypes'       => Receipt::receiptTypes(),
            'rowPayTypes'        => Receipt::rowPayTypes(),
            'banks'              => NasFreightsBank::where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $usedBankIds))
                ->orderBy('account_name')
                ->get(['id', 'account_name', 'account_number', 'bank_name'])
                ->toArray(),
            'existingItems'       => $items,
            'existingBillRows'    => $billRows,
            'existingBookingRows' => $bookingRows,
        ];
    }

    /**
     * What the view and print pages show.
     *
     * @return array<string, mixed>
     */
    private function documentData(Receipt $receipt): array
    {
        $this->guardReceipt($receipt);
        $direction = $this->direction();

        $receipt->load([
            'items.bank',
            'allocations.'.$direction->allocationBillRelation().'.'.$direction->bookingRelation(),
            'allocations.'.$direction->allocationBookingRelation(),
        ]);

        return [
            'direction'     => $direction,
            'receipt'       => $receipt,
            'amountInWords' => $receipt->currency === 'BDT'
                ? NumberHelper::amountInWords((float) $receipt->total_amount)
                // The helper speaks in Taka; another currency keeps the words and names itself.
                : $receipt->currency.' '.trim(str_replace(['BDT ', ' TAKA', ' PAISA ONLY'], ['', '', ' CENTS ONLY'], NumberHelper::amountInWords((float) $receipt->total_amount))),
            'billRows'      => $receipt->allocations->whereNotNull($direction->billColumn())->values(),
            'advanceRows'   => $receipt->receipt_type === Receipt::TYPE_ADVANCE ? $receipt->allocations->values() : collect(),
        ];
    }

    /**
     * The saved receipt with its payments and allocations, for the activity log.
     *
     * @return array<string, mixed>
     */
    private function activitySnapshot(Receipt $receipt): array
    {
        $direction = $this->direction();
        $receipt = $receipt->fresh([
            'items',
            'allocations.'.$direction->allocationBillRelation(),
            'allocations.'.$direction->allocationBookingRelation(),
        ]);

        return $this->activityLogService->values($receipt) + [
            'payments' => $receipt->items
                ->map(fn ($item) => $item->payment_type.': '.number_format((float) $item->amount, 2))
                ->implode('; '),
            'allocations' => $receipt->allocations
                ->map(function ($row) use ($direction) {
                    $bill = $row->{$direction->allocationBillRelation()};
                    $label = $bill ? $this->billNo($bill) : ($row->{$direction->allocationBookingRelation()}?->{$direction->bookingNoColumn()} ?? 'Unassigned');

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
            logName: $this->direction()->logName(),
            description: $event->value.': '.$receipt->receipt_no,
            subject: $receipt,
            additionalProperties: $properties,
            event: $event->name,
        );
    }
}
