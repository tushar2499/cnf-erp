<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\BookingActivityEnum;
use App\Enums\NasFreights\BookingItemStatusEnum;
use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Http\Controllers\Controller;
use App\Http\Controllers\NasFreights\Concerns\TotalsListColumns;
use App\Http\Requests\NasFreights\Booking\ConfirmBookingRequest;
use App\Http\Requests\NasFreights\Booking\CorrectBookingItemRequest;
use App\Http\Requests\NasFreights\Booking\CreateBookingRequest;
use App\Http\Requests\NasFreights\Booking\DestroyBookingRequest;
use App\Http\Requests\NasFreights\Booking\EditBookingRequest;
use App\Http\Requests\NasFreights\Booking\IndexBookingRequest;
use App\Http\Requests\NasFreights\Booking\PrintBookingRequest;
use App\Http\Requests\NasFreights\Booking\RejectBookingRequest;
use App\Http\Requests\NasFreights\Booking\ShowBookingRequest;
use App\Http\Requests\NasFreights\Booking\StoreBookingRequest;
use App\Http\Requests\NasFreights\Booking\UpdateBookingItemStatusRequest;
use App\Http\Requests\NasFreights\Booking\UpdateBookingRequest;
use App\Models\Company;
use App\Models\NasFreights\NasFreightsBooking;
use App\Models\NasFreights\NasFreightsBookingItem;
use App\Models\NasFreights\NasFreightsBookingProduct;
use App\Models\NasFreights\NasFreightsBranch;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\NasFreights\NasFreightsCustomerBillItem;
use App\Models\NasFreights\NasFreightsEmployee;
use App\Models\NasFreights\NasFreightsSupplier;
use App\Models\NasFreights\NasFreightsTransportMoneyReceiptAllocation;
use App\Models\NasFreights\NasFreightsVehicle;
use App\Services\ActivityLogService;
use App\Services\NasFreights\BillBookingAmounts;
use App\Services\NasFreights\BookingItemCorrectionService;
use App\Services\NasFreights\BookingItemStatusService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

class BookingController extends Controller
{
    use TotalsListColumns;

    public function __construct(
        private ActivityLogService $activityLogService,
        private BookingItemStatusService $itemStatusService,
        private BookingItemCorrectionService $correctionService,
    ) {}

    public function index(IndexBookingRequest $request)
    {
        if ($request->ajax()) {
            $fromDate = $request->input('from_date');
            $toDate = $request->input('to_date');

            $branchMap = NasFreightsBranch::pluck('name', 'id')->all();
            $canView = $request->user()->hasPermission('freight.booking.view');

            $query = NasFreightsBooking::with('items')
                ->where('branch_id', session('nas_freights_branch_id'))
                ->when($fromDate, fn ($q) => $q->whereDate('job_date', '>=', $fromDate))
                ->when($toDate, fn ($q) => $q->whereDate('job_date', '<=', $toDate))
                ->orderBy('job_no', 'desc');

            return DataTables::of($query)
                ->withQuery('totals', fn (Builder $filtered) => $this->listTotals(
                    (clone $filtered)->leftJoinSub(
                        NasFreightsBookingItem::selectRaw('booking_id, SUM(CASE WHEN status IN (?, ?) THEN 0 ELSE amount END) as item_amount', BookingItemStatusEnum::blockedValues())->groupBy('booking_id'),
                        'item_totals', 'item_totals.booking_id', '=', 'nas_freights_bookings.id',
                    ),
                    [
                        'item_amount'      => 'item_totals.item_amount',
                        'ait_amount'       => 'ait_amount',
                        'tds_amount'       => 'tds_amount',
                        'vat_amount'       => 'vat_amount',
                        'total_amount'     => 'total_amount',
                        'discount'         => 'discount',
                        'forfeited_amount' => 'forfeited_amount',
                    ],
                ))
                ->setRowId(fn ($r) => 'booking-'.$r->id)
                ->addIndexColumn()
                ->removeColumn('items')
                ->addColumn('branch_name', fn ($r) => e($branchMap[$r->branch_id] ?? '—'))
                ->addColumn('item_rows', fn ($r) => $this->itemRowsJson($r))
                ->filterColumn('item_details', function ($q, $keyword) {
                    $q->whereHas('items', fn ($qi) => $qi->where('cover_van_no', 'like', "%{$keyword}%"));
                })
                ->filterColumn('capacity_details', function ($q, $keyword) {
                    $q->whereHas('items', fn ($qi) => $qi->where('capacity', 'like', "%{$keyword}%"));
                })
                ->filterColumn('supplier_details', function ($q, $keyword) {
                    $q->whereHas('items', fn ($qi) => $qi->where('supplier_name', 'like', "%{$keyword}%"));
                })
                ->addColumn('location_from', fn ($r) => e($r->items->pluck('location_from')->filter()->unique()->join(', ')))
                ->filterColumn('location_from', function ($q, $keyword) {
                    $q->whereHas('items', fn ($qi) => $qi->where('location_from', 'like', "%{$keyword}%"));
                })
                ->addColumn('location_to', fn ($r) => e($r->items->pluck('location_to')->filter()->unique()->join(', ')))
                ->filterColumn('location_to', function ($q, $keyword) {
                    $q->whereHas('items', fn ($qi) => $qi->where('location_to', 'like', "%{$keyword}%"));
                })
                ->addColumn('item_amount', fn ($r) => number_format($r->items->reject->isBlocked()->sum('amount'), 2))
                ->editColumn('job_date', fn ($r) => $r->job_date ? date('d M Y', strtotime($r->job_date)) : '—')
                ->editColumn('delivery_date', fn ($r) => $r->delivery_date ? date('d M Y', strtotime($r->delivery_date)) : '—')
                ->addColumn('status_badge', fn ($r) => match ($r->status) {
                    'Approved'  => '<span class="badge bg-success">APPROVED</span>',
                    'Submitted' => '<span class="badge bg-warning text-dark">SUBMITTED</span>',
                    'Rejected'  => '<span class="badge bg-danger">REJECTED</span>',
                    default     => '<span class="badge bg-secondary">DRAFT</span>',
                }.$this->blockedVansNote($r))
                ->addColumn('billed_badge', function ($r) {
                    $billed = NasFreightsCustomerBillItem::where('booking_id', $r->id)->exists();

                    return $billed
                        ? '<span class="badge bg-success">BILLED</span>'
                        : '<span class="badge bg-warning text-dark">Submitted</span>';
                })
                ->addColumn('action', function ($r) use ($canView) {
                    $canAct = ! in_array($r->status, ['Approved', 'Rejected']);
                    $html = '<div class="d-flex flex-nowrap gap-1">';
                    if ($canView) {
                        $html .= '<a href="'.route('nas-freights.bookings.show', $r->id).'" class="btn btn-xs btn-outline-info" title="View" aria-label="View booking '.e($r->job_no).'"><i class="fa fa-eye"></i></a>';
                    }
                    $html .= '<a href="'.route('nas-freights.bookings.print', $r->id).'" target="_blank" rel="noopener" class="btn btn-xs btn-outline-dark" title="Print" aria-label="Print booking '.e($r->job_no).'"><i class="fa fa-print"></i></a>';
                    if ($canAct) {
                        $html .= '<a href="'.route('nas-freights.bookings.edit', $r->id).'" class="btn btn-xs btn-outline-primary" title="Edit"><i class="fa fa-edit"></i></a>';
                        $html .= '<button class="btn btn-xs btn-success btn-confirm"
                            data-url="'.route('nas-freights.bookings.confirm', $r->id).'"
                            data-no="'.e($r->job_no).'">Confirm</button>';
                        $html .= '<button class="btn btn-xs btn-danger btn-reject"
                            data-url="'.route('nas-freights.bookings.reject', $r->id).'"
                            data-no="'.e($r->job_no).'">Reject</button>';
                    }
                    $html .= '</div>';

                    return $html;
                })
                ->rawColumns(['item_rows', 'status_badge', 'billed_badge', 'action'])
                ->make(true);
        }

        return view('nas-freights.bookings.index');
    }

    public function confirm(ConfirmBookingRequest $request, NasFreightsBooking $booking)
    {
        $original = $booking->getRawOriginal();

        $booking->update(['status' => 'Approved', 'updated_by' => auth()->id()]);

        $this->logActivity($booking, BookingActivityEnum::CONFIRM, $this->activityLogService->changes($booking, $original));

        return response()->json(['message' => 'Booking '.$booking->job_no.' confirmed.']);
    }

    public function reject(RejectBookingRequest $request, NasFreightsBooking $booking)
    {
        DB::transaction(function () use ($booking) {
            // The lock on the vans makes a bill that is being saved right now finish first.
            $booking->items()->lockForUpdate()->get();
            $this->itemStatusService->refuseBilledBooking($booking);

            $original = $booking->getRawOriginal();

            $booking->update(['status' => 'Rejected', 'updated_by' => auth()->id()]);

            $this->logActivity($booking, BookingActivityEnum::REJECT, $this->activityLogService->changes($booking, $original));
        });

        return response()->json(['message' => 'Booking '.$booking->job_no.' rejected.']);
    }

    /** Reject, refund or restore one van. Also for an Approved booking, whose edit page is locked. */
    public function updateItemStatus(UpdateBookingItemStatusRequest $request, NasFreightsBooking $booking, NasFreightsBookingItem $item)
    {
        abort_unless((int) $booking->branch_id === (int) session('nas_freights_branch_id'), 404);
        abort_unless((int) $item->booking_id === (int) $booking->id, 404);

        $status = BookingItemStatusEnum::from($request->validated('status'));

        DB::transaction(function () use ($request, $booking, $item, $status) {
            // Lock before the first read, so a bill saved a moment ago is seen.
            $booking->items()->lockForUpdate()->get();
            $before = $this->activitySnapshot($booking);

            $this->itemStatusService->change($booking, $item, $status, $request->validated('reason'));

            $this->logActivity($booking, match ($status) {
                BookingItemStatusEnum::Rejected => BookingActivityEnum::REJECT_VAN,
                BookingItemStatusEnum::Refunded => BookingActivityEnum::REFUND_VAN,
                BookingItemStatusEnum::Active   => BookingActivityEnum::RESTORE_VAN,
            }, $this->activityLogService->difference($before, $this->activitySnapshot($booking)));
        });

        return response()->json(['message' => "Cover van {$item->cover_van_no} is now {$status->value}."]);
    }

    /** Change a van that is already on a bill, with a reason. The only way past its lock. */
    public function correctItem(CorrectBookingItemRequest $request, NasFreightsBooking $booking, NasFreightsBookingItem $item)
    {
        abort_unless((int) $booking->branch_id === (int) session('nas_freights_branch_id'), 404);
        abort_unless((int) $item->booking_id === (int) $booking->id, 404);

        $bills = DB::transaction(function () use ($request, $booking, $item) {
            // Lock before the first read, so a bill saved a moment ago is seen.
            $booking->items()->lockForUpdate()->get();
            $item->refresh();
            $original = $item->getRawOriginal();

            $bills = $this->correctionService->correct($booking, $item, $request->safe()->except('reason'));

            $changes = $this->activityLogService->changes($item, $original);

            if ($changes['attributes'] === []) {
                throw ValidationException::withMessages(['reason' => 'Nothing was changed.']);
            }

            $this->logActivity($booking, BookingActivityEnum::CORRECT_VAN, array_merge_recursive($changes, [
                'attributes' => ['cover_van_no' => $item->cover_van_no, 'reason' => $request->validated('reason'), 'bills' => implode(', ', $bills)],
            ]));

            return $bills;
        });

        return response()->json(['message' => "Cover van {$item->cover_van_no} is corrected. Open and update: ".implode(', ', $bills).'.']);
    }

    public function create(CreateBookingRequest $request)
    {
        return view('nas-freights.bookings.create', $this->formData());
    }

    public function store(StoreBookingRequest $request)
    {

        DB::transaction(function () use ($request) {
            $firstProduct = $request->products[0] ?? [];

            $booking = NasFreightsBooking::create([
                'job_no'            => NasFreightsBooking::generateJobNo(session('nas_freights_branch_id')),
                'booking_prefix'    => $request->booking_prefix,
                'sales_type'        => $request->sales_type,
                'sales_person_id'   => $request->sales_person_id ?: null,
                'sales_person_name' => $request->sales_person_name,
                'job_date'          => $request->job_date,
                'goods_name'        => $firstProduct['goods_name'] ?? '',
                'customer_id'       => $request->customer_id,
                'customer_name'     => $request->customer_name,
                'delivery_address'  => $request->delivery_address,
                'lc_no'             => $request->lc_no,
                'invoice_no'        => $request->invoice_no,
                'delivery_date'     => $request->delivery_date,
                'po_number'         => $request->po_number,
                'cover_van_no'      => $request->cover_van_no,
                'note'              => $request->note,
                'tds_section'       => $request->tds_section,
                'tds_percent'       => $request->tds_percent ?? 0,
                'tds_amount'        => $request->tds_amount ?? 0,
                'vat_percent'       => $request->vat_percent ?? 0,
                'vat_amount'        => $request->vat_amount ?? 0,
                'ait_percent'       => $request->ait_percent ?? 0,
                'ait_amount'        => $request->ait_amount ?? 0,
                'total_amount'      => $request->total_amount ?? 0,
                'discount'          => $request->discount ?? 0,
                'forfeited_amount'  => $request->forfeited_amount ?? 0,
                'status'            => 'Draft',
                'delivery_status'   => 'Pending',
                'entry_by'          => auth()->user()?->name ?? 'System',
                'branch_id'         => session('nas_freights_branch_id'),
                'created_by'        => auth()->id(),
                'updated_by'        => auth()->id(),
            ]);

            foreach ($request->products ?? [] as $product) {
                NasFreightsBookingProduct::create([
                    'booking_id'  => $booking->id,
                    'goods_name'  => $product['goods_name'] ?? '',
                    'qty'         => $product['qty'] ?? 0,
                    'qty_unit'    => $product['qty_unit'] ?? null,
                    'net_weight'  => $product['net_weight'] ?? 0,
                    'weight_unit' => $product['weight_unit'] ?? null,
                ]);
            }

            $this->saveItems($booking, $request->items);

            $this->logActivity($booking, BookingActivityEnum::CREATE, ['attributes' => $this->activitySnapshot($booking)]);
        });

        return response()->json(['message' => 'Booking created successfully.', 'redirect' => route('nas-freights.bookings.index')]);
    }

    public function edit(EditBookingRequest $request, NasFreightsBooking $booking)
    {
        $booking->load(['items', 'products']);

        // A van on a bill is locked, whole or in part, and shows its bills by kind.
        $bills = $this->itemStatusService->billsByVan($booking);
        $locks = $this->correctionService->editLocks($bills);
        $booking->items->each(fn (NasFreightsBookingItem $item) => $item
            ->setAttribute('edit_lock', $locks[$item->id] ?? null)
            ->setAttribute('bill_groups', $this->billGroups($bills[$item->id] ?? [])));

        return view('nas-freights.bookings.edit', array_merge($this->formData(), compact('booking')));
    }

    public function update(UpdateBookingRequest $request, NasFreightsBooking $booking)
    {

        DB::transaction(function () use ($request, $booking) {
            $before = $this->activitySnapshot($booking);

            $firstProduct = $request->products[0] ?? [];

            $booking->update([
                'booking_prefix'    => $request->booking_prefix,
                'sales_type'        => $request->sales_type,
                'sales_person_id'   => $request->sales_person_id ?: null,
                'sales_person_name' => $request->sales_person_name,
                'job_date'          => $request->job_date,
                'goods_name'        => $firstProduct['goods_name'] ?? $booking->goods_name,
                'customer_id'       => $request->customer_id,
                'customer_name'     => $request->customer_name,
                'delivery_address'  => $request->delivery_address,
                'lc_no'             => $request->lc_no,
                'invoice_no'        => $request->invoice_no,
                'delivery_date'     => $request->delivery_date,
                'po_number'         => $request->po_number,
                'cover_van_no'      => $request->cover_van_no,
                'note'              => $request->note,
                'tds_section'       => $request->tds_section,
                'tds_percent'       => $request->tds_percent ?? 0,
                'tds_amount'        => $request->tds_amount ?? 0,
                'vat_percent'       => $request->vat_percent ?? 0,
                'vat_amount'        => $request->vat_amount ?? 0,
                'ait_percent'       => $request->ait_percent ?? 0,
                'ait_amount'        => $request->ait_amount ?? 0,
                'total_amount'      => $request->total_amount ?? 0,
                'updated_by'        => auth()->id(),
            ]);
            // Rows or lists may be all that changed: the shown "last updated" date must still move.
            $booking->touch();

            $booking->products()->delete();
            foreach ($request->products ?? [] as $product) {
                NasFreightsBookingProduct::create([
                    'booking_id'  => $booking->id,
                    'goods_name'  => $product['goods_name'] ?? '',
                    'qty'         => $product['qty'] ?? 0,
                    'qty_unit'    => $product['qty_unit'] ?? null,
                    'net_weight'  => $product['net_weight'] ?? 0,
                    'weight_unit' => $product['weight_unit'] ?? null,
                ]);
            }

            $this->saveItems($booking, $request->items ?? []);

            $this->logActivity($booking, BookingActivityEnum::UPDATE, $this->activityLogService->difference($before, $this->activitySnapshot($booking)));
        });

        return response()->json(['message' => 'Booking updated successfully.', 'redirect' => route('nas-freights.bookings.index')]);
    }

    public function show(ShowBookingRequest $request, NasFreightsBooking $booking)
    {
        abort_unless((int) $booking->branch_id === (int) session('nas_freights_branch_id'), 404);

        $booking->load(['items' => fn ($q) => $q->orderBy('id'), 'products', 'branch']);

        $canChangeVans = $booking->status !== 'Rejected' && $request->user()->hasPermission('freight.booking.reject');
        $canCorrectVans = $booking->status !== 'Rejected' && $request->user()->hasPermission('freight.booking.correct');
        $bills = $this->itemStatusService->billsByVan($booking);
        $billNumbers = array_map(fn (array $list) => array_values(array_unique(array_column($list, 'number'))), $bills);
        $confirmedSupplierBills = array_map($this->correctionService->confirmedSupplierBills(...), $bills);
        $billGroups = array_map($this->billGroups(...), $bills);

        return view('nas-freights.bookings.show', compact('booking', 'canChangeVans', 'canCorrectVans', 'billNumbers', 'billGroups', 'confirmedSupplierBills'));
    }

    public function printView(PrintBookingRequest $request, NasFreightsBooking $booking)
    {
        abort_unless((int) $booking->branch_id === (int) session('nas_freights_branch_id'), 404);

        $booking->load(['items', 'products', 'branch']);
        $company = Company::where('slug', 'nas-freights')->first();

        return view('nas-freights.bookings.print', compact('booking', 'company'));
    }

    public function destroy(DestroyBookingRequest $request, NasFreightsBooking $booking)
    {
        if (NasFreightsTransportMoneyReceiptAllocation::where('booking_id', $booking->id)->exists()) {
            return response()->json(['message' => 'This booking has a money receipt advance, so it cannot be deleted.'], 422);
        }

        DB::transaction(function () use ($booking) {
            $booking->items()->lockForUpdate()->get();
            $this->itemStatusService->refuseBilledBooking($booking);

            $this->logActivity($booking, BookingActivityEnum::DELETE, ['old' => $this->activitySnapshot($booking)]);

            $booking->items()->delete();
            $booking->delete();
        });

        return response()->json(['message' => 'Booking deleted.']);
    }

    public function searchEmployees(Request $request)
    {
        $term = $request->input('q', '');

        return response()->json(
            NasFreightsEmployee::where('status', 'Active')
                ->where('branch_id', session('nas_freights_branch_id'))
                ->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%"))
                ->limit(15)->get(['id', 'code', 'name'])
                ->map(fn ($e) => ['id' => $e->id, 'text' => $e->code.' — '.$e->name, 'name' => $e->name])
        );
    }

    public function searchCustomers(Request $request)
    {
        $term = $request->input('q', '');

        return response()->json(
            NasFreightsCustomer::where('status', 'Active')
                ->forBusiness(CustomerBusinessTypeEnum::TRANSPORT)
                ->where('branch_id', session('nas_freights_branch_id'))
                ->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('customer_id', 'like', "%{$term}%")->orWhere('mobile', 'like', "%{$term}%"))
                ->limit(15)->get(['id', 'customer_id', 'name', 'mobile', 'address'])
                ->map(fn ($c) => ['id' => $c->id, 'text' => $c->customer_id.'|'.$c->name.'|'.$c->mobile, 'name' => $c->name, 'address' => $c->address])
        );
    }

    public function searchVehicles(Request $request)
    {
        $term = $request->input('q', '');

        return response()->json(
            NasFreightsVehicle::where('status', 'Active')
                ->where('branch_id', session('nas_freights_branch_id'))
                ->where(fn ($q) => $q->where('vehicle_number', 'like', "%{$term}%")->orWhere('vehicle_name', 'like', "%{$term}%"))
                ->limit(15)->get(['id', 'vehicle_number', 'vehicle_name', 'vehicle_type'])
                ->map(fn ($v) => ['id' => $v->vehicle_number, 'text' => $v->vehicle_number.($v->vehicle_name ? ' — '.$v->vehicle_name : ''), 'vehicle_type' => $v->vehicle_type])
        );
    }

    /**
     * The booking rows shown in the list's cover van summary and detail panel, as one JSON string.
     *
     * A string in a raw column, because Yajra escapes every string inside an array and the browser
     * escapes each value itself. Rates and challan no are left out on purpose.
     */
    private function itemRowsJson(NasFreightsBooking $booking): string
    {
        $rows = $booking->items
            ->sortBy('id')
            ->values()
            ->map(fn (NasFreightsBookingItem $item) => [
                'cover_van_no'  => $item->cover_van_no,
                'capacity'      => $item->capacity,
                'supplier_name' => $item->supplier_name,
                'location_from' => $item->location_from,
                'location_to'   => $item->location_to,
                'amount'        => number_format((float) $item->amount, 2),
                'status'        => $item->currentStatus()->value,
            ])
            ->all();

        return json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
    }

    /** "1 of 3 rejected" under the booking status, or nothing when every van is Active. */
    private function blockedVansNote(NasFreightsBooking $booking): string
    {
        $counts = $booking->items
            ->filter->isBlocked()
            ->countBy(fn (NasFreightsBookingItem $item) => strtolower($item->currentStatus()->value));

        if ($counts->isEmpty()) {
            return '';
        }

        $text = $counts->map(fn (int $count, string $status) => "{$count} of {$booking->items->count()} {$status}")->implode(', ');

        return '<div class="blocked-vans-note">'.$text.'</div>';
    }

    /**
     * One van's bills by kind, for its row. A number has no link when the user may not view that bill.
     *
     * @param  list<array{side: string, id: int, number: string, status: string}>  $bills
     * @return list<array{label: string, bills: list<array{number: string, url: ?string}>}>
     */
    private function billGroups(array $bills): array
    {
        $kinds = [
            BillBookingAmounts::CUSTOMER => ['Customer bill', 'freight.customer-bill.view', 'nas-freights.customer-bills.show'],
            BillBookingAmounts::SUPPLIER => ['Supplier bill', 'freight.supplier-bill.view', 'nas-freights.supplier-bills.show'],
        ];
        $groups = [];

        foreach ($kinds as $side => [$label, $permission, $route]) {
            $ofKind = collect($bills)->where('side', $side)->unique('id')->values();

            if ($ofKind->isEmpty()) {
                continue;
            }

            $canView = auth()->user()->hasPermission($permission);
            $groups[] = [
                'label' => $label,
                'bills' => $ofKind->map(fn (array $bill) => ['number' => $bill['number'], 'url' => $canView ? route($route, $bill['id']) : null])->all(),
            ];
        }

        return $groups;
    }

    /**
     * Save the posted vans by id: change the known ones, add the new ones, delete the ones taken off
     * the form. A rejected or refunded van is never touched, and stays out of the booking amounts.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function saveItems(NasFreightsBooking $booking, array $rows): void
    {
        $vans = $booking->items()->lockForUpdate()->get()->keyBy('id');
        // Rejected, refunded and fully locked vans: nothing posted here changes or removes them.
        $locks = $this->correctionService->editLocks($this->itemStatusService->billsByVan($booking));
        [$locked, $active] = $vans->partition(fn (NasFreightsBookingItem $van) => $van->isBlocked()
            || ($locks[$van->id] ?? null) === BookingItemCorrectionService::LOCK_ROW);

        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);

            if ($locked->has($id)) {
                continue;
            }

            $values = [
                'cover_van_no'         => $row['cover_van_no'] ?? null,
                'challan_no'           => $row['challan_no'] ?? null,
                'capacity'             => $row['capacity'] ?? null,
                'supplier_id'          => ($row['supplier_id'] ?? null) ?: null,
                'supplier_name'        => $row['supplier_name'] ?? null,
                'qty'                  => $row['qty'] ?? 1,
                'supplier_rate'        => $row['supplier_rate'] ?? 0,
                'customer_rate'        => $row['customer_rate'] ?? 0,
                'demurrage_days'       => $row['demurrage_days'] ?? 0,
                'cus_demurrage_charge' => $row['cus_demurrage_charge'] ?? 0,
                'sup_demurrage_charge' => $row['sup_demurrage_charge'] ?? 0,
                'amount'               => $row['amount'] ?? 0,
                'location_from'        => $row['location_from'] ?? null,
                'location_to'          => $row['location_to'] ?? null,
            ];

            $item = $active->pull($id);

            // A van on an editable supplier bill keeps the number and supplier its bill row hangs on.
            if ($item && isset($locks[$item->id])) {
                $values = Arr::except($values, ['cover_van_no', 'supplier_id', 'supplier_name']);
            }

            $item ? $item->update($values) : $booking->items()->create($values);
        }

        // A van on a bill is never removed.
        $active->except(array_keys($locks))->each->delete();

        if ($locked->isNotEmpty() || $locks !== []) {
            $this->itemStatusService->recalculate($booking);
        }
    }

    private function formData(): array
    {
        return [
            'bookingPrefixes' => NasFreightsBooking::bookingPrefixes(),
            'salesTypes'      => NasFreightsBooking::salesTypes(),
            'qtyUnits'        => NasFreightsBooking::qtyUnits(),
            'weightUnits'     => NasFreightsBooking::weightUnits(),
            'suppliers'       => NasFreightsSupplier::where('is_active', true)->orderBy('company_name')->get(['id', 'code', 'company_name']),
        ];
    }

    /**
     * The saved document with its rows, for the activity log.
     *
     * @return array<string, mixed>
     */
    private function activitySnapshot(NasFreightsBooking $document): array
    {
        $document = $document->fresh();

        $blockedVans = $document->items()->get()
            ->filter->isBlocked()
            ->map(fn (NasFreightsBookingItem $item) => "{$item->cover_van_no} {$item->currentStatus()->value}: {$item->status_reason}")
            ->implode('; ');

        return $this->activityLogService->values($document) + ($blockedVans === '' ? [] : ['blocked_vans' => $blockedVans]) + [
            'products' => $this->activityLogService->lines($document->products()->get(), ['goods_name' => '', 'qty' => 'qty', 'qty_unit' => '']),
            'rows'     => $this->activityLogService->lines($document->items()->get(), ['cover_van_no' => '', 'supplier_name' => '', 'qty' => 'qty', 'supplier_rate' => 'buy', 'customer_rate' => 'sell', 'amount' => 'amount', 'location_from' => 'from', 'location_to' => 'to']),
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function logActivity(NasFreightsBooking $document, BookingActivityEnum $event, array $properties): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_BOOKING,
            description: $event->value.': '.$document->job_no,
            subject: $document,
            additionalProperties: $properties,
            event: $event->name,
        );
    }
}
