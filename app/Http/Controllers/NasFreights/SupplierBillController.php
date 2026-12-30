<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\PaymentOrderActivityEnum;
use App\Http\Controllers\Controller;
use App\Http\Controllers\NasFreights\Concerns\TotalsListColumns;
use App\Http\Requests\NasFreights\SupplierBill\ConfirmSupplierBillRequest;
use App\Http\Requests\NasFreights\SupplierBill\CreateSupplierBillRequest;
use App\Http\Requests\NasFreights\SupplierBill\DestroySupplierBillRequest;
use App\Http\Requests\NasFreights\SupplierBill\EditSupplierBillRequest;
use App\Http\Requests\NasFreights\SupplierBill\IndexSupplierBillRequest;
use App\Http\Requests\NasFreights\SupplierBill\LoadItemsSupplierBillRequest;
use App\Http\Requests\NasFreights\SupplierBill\PrintSupplierBillRequest;
use App\Http\Requests\NasFreights\SupplierBill\ShowSupplierBillRequest;
use App\Http\Requests\NasFreights\SupplierBill\StoreSupplierBillRequest;
use App\Http\Requests\NasFreights\SupplierBill\UpdateSupplierBillRequest;
use App\Models\Company;
use App\Models\NasFreights\NasFreightsBookingItem;
use App\Models\NasFreights\NasFreightsSupplier;
use App\Models\NasFreights\NasFreightsSupplierBill;
use App\Models\NasFreights\NasFreightsSupplierBillItem;
use App\Services\ActivityLogService;
use App\Services\NasFreights\BillBookingAmounts;
use App\Services\NasFreights\BookingItemStatusService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class SupplierBillController extends Controller
{
    use TotalsListColumns;

    private const PAYMENT_ORDER_VIEW = 'nas_freights_transport_supplier_payment_order_view';

    public function __construct(
        private ActivityLogService $activityLogService,
        private BookingItemStatusService $itemStatusService,
        private BillBookingAmounts $bookingAmounts,
    ) {}

    public function index(IndexSupplierBillRequest $request)
    {
        if ($request->ajax()) {
            $fromDate = $request->input('from_date');
            $toDate = $request->input('to_date');

            $canPay = (bool) $request->user()->hasPermission('freight.supplier-payment.create');

            // Only a bill that can still be edited is marked when its booking has changed.
            $changed = [];
            $bookingChanged = function (NasFreightsSupplierBill $bill) use (&$changed): bool {
                return $changed[$bill->id] ??= $this->isUnconfirmed($bill)
                    && $this->bookingAmounts->differs($bill, BillBookingAmounts::SUPPLIER);
            };

            $query = NasFreightsSupplierBill::with(['allocations.payment', 'items.booking.items'])
                ->where('branch_id', session('nas_freights_branch_id'))
                ->when($fromDate, fn ($q) => $q->whereDate('bill_date', '>=', $fromDate))
                ->when($toDate, fn ($q) => $q->whereDate('bill_date', '<=', $toDate))
                ->latest();

            return DataTables::of($query)
                ->addIndexColumn()
                ->editColumn('bill_date', fn ($r) => $r->bill_date?->format('d M Y') ?? '—')
                ->editColumn('from_date', fn ($r) => $r->from_date?->format('d M Y') ?? '—')
                ->editColumn('to_date', fn ($r) => $r->to_date?->format('d M Y') ?? '—')
                ->editColumn('total_amount', fn ($r) => number_format($r->total_amount, 2))
                ->addColumn('status_badge', fn ($r) => match ($r->status) {
                    'Approved'  => '<span class="badge bg-success">CONFIRMED</span>',
                    'Paid'      => '<span class="badge bg-primary">PAID</span>',
                    'Submitted' => '<span class="badge bg-warning text-dark">SUBMITTED</span>',
                    default     => '<span class="badge bg-secondary">DRAFT</span>',
                }.($r->status === 'Approved' && $r->coveredAmount() > 0 ? '<div class="small text-muted">Partial</div>' : '')
                    .($bookingChanged($r) ? '<div><span class="badge bg-info text-dark">Booking changed</span></div>' : ''))
                ->addColumn('payments_html', fn ($r) => view('nas-freights.supplier-bills._payment-numbers', ['bill' => $r])->render())
                ->filterColumn('payments_html', fn ($q, string $keyword) => $q->whereHas('allocations.payment', fn ($payment) => $payment
                    ->where(fn ($match) => $match->where('payment_no', 'like', "%{$keyword}%")->orWhere('supplier_mr_no', 'like', "%{$keyword}%"))))
                ->addColumn('action', function ($r) use ($canPay) {
                    $edit = ($r->status === 'Draft' || $r->status === 'Submitted')
                        ? '<a href="'.route('nas-freights.supplier-bills.edit', $r->id).'" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fa fa-edit"></i></a> '
                        : '';
                    $print = '<a href="'.route('nas-freights.supplier-bills.print', $r->id).'" target="_blank" class="btn btn-sm btn-outline-dark" title="Print"><i class="fa fa-print"></i></a> ';
                    $view = '<a href="'.route('nas-freights.supplier-bills.show', $r->id).'" class="btn btn-sm btn-outline-info" title="View"><i class="fa fa-eye"></i></a> '.$print.$edit;
                    $confirm = ($r->status === 'Draft' || $r->status === 'Submitted')
                        ? '<button class="btn btn-sm btn-outline-success btn-confirm" data-url="'.route('nas-freights.supplier-bills.confirm', $r->id).'" data-name="'.e($r->pay_order_no).'" title="Confirm"><i class="fa fa-check"></i></button> '
                        : '';
                    $pay = ($canPay && $r->status === 'Approved' && $r->supplier_id && $r->balance > 0)
                        ? '<a href="'.route('nas-freights.supplier-payments.create', ['bill_id' => $r->id]).'" class="btn btn-sm btn-outline-success" title="Pay" aria-label="Pay '.e($r->pay_order_no).'"><i class="fa fa-money-bill-wave" aria-hidden="true"></i></a> '
                        : '';
                    $del = ($r->status !== 'Paid' && $r->allocations->isEmpty())
                        ? '<button class="btn btn-sm btn-outline-danger btn-delete" data-url="'.route('nas-freights.supplier-bills.destroy', $r->id).'" data-name="'.e($r->pay_order_no).'"><i class="fa fa-trash"></i></button>'
                        : '';

                    return $view.$confirm.$pay.$del;
                })
                ->withQuery('totals', fn (Builder $filtered) => $this->listTotals($filtered, ['total_amount' => 'total_amount']))
                ->removeColumn('allocations', 'items')
                ->rawColumns(['status_badge', 'action', 'payments_html'])
                ->make(true);
        }

        return view('nas-freights.supplier-bills.index');
    }

    public function create(CreateSupplierBillRequest $request)
    {
        return view('nas-freights.supplier-bills.create');
    }

    public function loadItems(LoadItemsSupplierBillRequest $request)
    {

        // (booking_id, cover_van_no) pairs already present in any supplier bill item
        $billedPairs = NasFreightsSupplierBillItem::select('booking_id', 'item_code')
            ->whereNotNull('booking_id')
            ->get()
            ->map(fn ($r) => $r->booking_id.'_'.$r->item_code)
            ->flip()
            ->toArray();

        [$bookingItems, $blockedItems] = NasFreightsBookingItem::with('booking')
            ->join('nas_freights_bookings as load_booking', 'load_booking.id', '=', 'nas_freights_booking_items.booking_id')
            ->select('nas_freights_booking_items.*')
            ->whereBetween('load_booking.job_date', [$request->from_date, $request->to_date])
            ->when($request->supplier_id, fn ($q) => $q->where('nas_freights_booking_items.supplier_id', $request->supplier_id))
            ->orderBy('load_booking.job_date')
            ->orderBy('nas_freights_booking_items.id')
            ->get()
            ->filter(fn ($item) => ! isset($billedPairs[$item->booking_id.'_'.$item->cover_van_no]))
            ->partition(fn (NasFreightsBookingItem $item) => $item->isBillable());

        $items = $bookingItems
            ->values()
            ->map(function ($item) {
                $b = $item->booking;
                $loc = trim(
                    ($b->customer_name ? $b->customer_name.' ' : '').
                    ($item->location_from ?? '').
                    ($item->location_to ? ' - '.$item->location_to : '')
                );

                return [
                    'booking_id'       => $b->id,
                    'booking_item_id'  => $item->id,
                    'job_no'           => $b->job_no,
                    'booking_url'      => $b->openUrl(),
                    'booking_date'     => $b->job_date?->format('Y-m-d'),
                    'entry_date'       => $b->created_at?->format('Y-m-d'),
                    'item_code'        => $item->cover_van_no,
                    'item_name'        => $item->cover_van_no.($item->location_from ? ' || '.$item->location_from : ''),
                    'location'         => $loc,
                    'price'            => (float) $item->supplier_rate,
                    'demurrage_day'    => (float) ($item->demurrage_days ?? 0),
                    'demurrage_rate'   => (float) ($item->sup_demurrage_charge ?? 0),
                    'demurrage_amount' => round((float) ($item->demurrage_days ?? 0) * (float) ($item->sup_demurrage_charge ?? 0), 2),
                    'line_amount'      => round((float) $item->supplier_rate + (float) ($item->demurrage_days ?? 0) * (float) ($item->sup_demurrage_charge ?? 0), 2),
                    'notes'            => '',
                ];
            });

        $onScreen = array_filter(json_decode((string) $request->input('rows', '[]'), true) ?: [], 'is_array');

        return response()->json([
            'items'         => $items,
            'blocked_count' => $blockedItems->count(),
            'current'       => $this->bookingAmounts->apply($onScreen, BillBookingAmounts::SUPPLIER),
        ]);
    }

    public function store(StoreSupplierBillRequest $request)
    {

        DB::transaction(function () use ($request) {
            // This locks the vans, so the amounts read next cannot change under the bill.
            $this->itemStatusService->refuseUnbillableRows($request->items);

            $items = $this->bookingRows($request->items);
            $total = collect($items)->sum('line_amount');

            $bill = NasFreightsSupplierBill::create([
                'branch_id'          => session('nas_freights_branch_id'),
                'pay_order_no'       => NasFreightsSupplierBill::generatePayOrderNo(),
                'from_date'          => $request->from_date,
                'to_date'            => $request->to_date,
                'supplier_id'        => $request->supplier_id ?: null,
                'supplier_name'      => $request->supplier_name,
                'bill_date'          => $request->bill_date,
                'invoice_no'         => $request->invoice_no ?: null,
                'payment_date'       => $request->payment_date ?: null,
                'money_receipt_no'   => $request->money_receipt_no ?: null,
                'money_receipt_date' => $request->money_receipt_date ?: null,
                'bill_by'            => $request->bill_by,
                'note'               => $request->note,
                'total_amount'       => $total,
                'status'             => 'Draft',
                'entry_by'           => Auth::user()?->name ?? 'System',
                'created_by'         => auth()->id(),
                'updated_by'         => auth()->id(),
            ]);

            foreach ($items as $item) {
                NasFreightsSupplierBillItem::create([
                    'bill_id'          => $bill->id,
                    'booking_id'       => $item['booking_id'] ?: null,
                    'booking_item_id'  => $item['booking_item_id'] ?: null,
                    'booking_date'     => $item['booking_date'] ? Carbon::parse($item['booking_date'])->format('Y-m-d') : null,
                    'entry_date'       => $item['entry_date'] ? Carbon::parse($item['entry_date'])->format('Y-m-d') : null,
                    'item_code'        => $item['item_code'] ?? null,
                    'item_name'        => $item['item_name'] ?? null,
                    'location'         => $item['location'] ?? null,
                    'b_qty'            => $item['b_qty'] ?? 1,
                    'd_qty'            => $item['d_qty'] ?? 1,
                    'due_qty'          => $item['due_qty'] ?? 0,
                    'price'            => $item['price'] ?? 0,
                    'demurrage_day'    => $item['demurrage_day'] ?? 0,
                    'demurrage_amount' => $item['demurrage_amount'] ?? 0,
                    'line_amount'      => $item['line_amount'] ?? 0,
                    'notes'            => $item['notes'] ?? null,
                ]);
            }

            $this->logActivity($bill, PaymentOrderActivityEnum::CREATE, ['attributes' => $this->activitySnapshot($bill)]);
        });

        return response()->json(['message' => 'Payment order created successfully.', 'redirect' => route('nas-freights.supplier-bills.index')]);
    }

    public function show(ShowSupplierBillRequest $request, NasFreightsSupplierBill $supplierBill)
    {
        $supplierBill->load('allocations.payment');

        $paymentOrderRows = DB::table(self::PAYMENT_ORDER_VIEW)
            ->where('bill_id', $supplierBill->id)
            ->orderBy('id')
            ->get();

        return view('nas-freights.supplier-bills.show', compact('supplierBill', 'paymentOrderRows'));
    }

    public function printView(PrintSupplierBillRequest $request, NasFreightsSupplierBill $supplierBill)
    {
        $supplierBill->load(['items.booking']);
        $supplier = $supplierBill->supplier_id
            ? NasFreightsSupplier::find($supplierBill->supplier_id)
            : null;
        $company = Company::where('slug', 'nas-freights')->first();

        return view('nas-freights.supplier-bills.print', compact('supplierBill', 'supplier', 'company'));
    }

    public function edit(EditSupplierBillRequest $request, NasFreightsSupplierBill $supplierBill)
    {
        $supplierBill->load('items.booking');

        $bookingAmounts = $this->bookingAmounts->forEdit($supplierBill->items, BillBookingAmounts::SUPPLIER);

        return view('nas-freights.supplier-bills.edit', compact('supplierBill', 'bookingAmounts'));
    }

    public function update(UpdateSupplierBillRequest $request, NasFreightsSupplierBill $supplierBill)
    {
        if (! $this->isUnconfirmed($supplierBill)) {
            return $this->refuse('A confirmed or paid payment order cannot be edited.');
        }

        DB::transaction(function () use ($request, $supplierBill) {
            $this->itemStatusService->refuseUnbillableRows($request->items);

            $before = $this->activitySnapshot($supplierBill);

            $items = $this->bookingRows($request->items, $this->bookingAmounts->rowsOf($supplierBill->items()->get()));
            $total = collect($items)->sum('line_amount');

            $supplierBill->update([
                'from_date'          => $request->from_date,
                'to_date'            => $request->to_date,
                'supplier_id'        => $request->supplier_id ?: null,
                'supplier_name'      => $request->supplier_name,
                'bill_date'          => $request->bill_date,
                'invoice_no'         => $request->invoice_no ?: null,
                'payment_date'       => $request->payment_date ?: null,
                'money_receipt_no'   => $request->money_receipt_no ?: null,
                'money_receipt_date' => $request->money_receipt_date ?: null,
                'bill_by'            => $request->bill_by,
                'note'               => $request->note,
                'total_amount'       => $total,
                'updated_by'         => auth()->id(),
            ]);
            // Rows or lists may be all that changed: the shown "last updated" date must still move.
            $supplierBill->touch();

            $supplierBill->items()->delete();
            foreach ($items as $item) {
                NasFreightsSupplierBillItem::create([
                    'bill_id'          => $supplierBill->id,
                    'booking_id'       => $item['booking_id'] ?: null,
                    'booking_item_id'  => $item['booking_item_id'] ?: null,
                    'booking_date'     => $item['booking_date'] ? Carbon::parse($item['booking_date'])->format('Y-m-d') : null,
                    'entry_date'       => $item['entry_date'] ? Carbon::parse($item['entry_date'])->format('Y-m-d') : null,
                    'item_code'        => $item['item_code'] ?? null,
                    'item_name'        => $item['item_name'] ?? null,
                    'location'         => $item['location'] ?? null,
                    'b_qty'            => $item['b_qty'] ?? 1,
                    'd_qty'            => $item['d_qty'] ?? 1,
                    'due_qty'          => $item['due_qty'] ?? 0,
                    'price'            => $item['price'] ?? 0,
                    'demurrage_day'    => $item['demurrage_day'] ?? 0,
                    'demurrage_amount' => $item['demurrage_amount'] ?? 0,
                    'line_amount'      => $item['line_amount'] ?? 0,
                    'notes'            => $item['notes'] ?? null,
                ]);
            }

            $this->logActivity($supplierBill, PaymentOrderActivityEnum::UPDATE, $this->activityLogService->difference($before, $this->activitySnapshot($supplierBill)));
        });

        return response()->json(['message' => 'Payment order updated successfully.', 'redirect' => route('nas-freights.supplier-bills.index')]);
    }

    public function confirm(ConfirmSupplierBillRequest $request, NasFreightsSupplierBill $supplierBill)
    {
        if (! $this->isUnconfirmed($supplierBill)) {
            return $this->refuse('Only a draft or submitted payment order can be confirmed.');
        }

        $original = $supplierBill->getRawOriginal();

        $supplierBill->update(['status' => 'Approved', 'updated_by' => auth()->id()]);

        $this->logActivity($supplierBill, PaymentOrderActivityEnum::CONFIRM, $this->activityLogService->changes($supplierBill, $original));

        return response()->json(['message' => 'Payment order confirmed successfully.']);
    }

    public function destroy(DestroySupplierBillRequest $request, NasFreightsSupplierBill $supplierBill)
    {
        if ($supplierBill->status === 'Paid' || $supplierBill->allocations()->exists()) {
            return $this->refuse('A payment order with payments cannot be deleted.');
        }

        DB::transaction(function () use ($supplierBill) {
            $this->logActivity($supplierBill, PaymentOrderActivityEnum::DELETE, ['old' => $this->activitySnapshot($supplierBill)]);

            $supplierBill->items()->delete();
            $supplierBill->delete();
        });

        return response()->json(['message' => 'Payment order deleted.']);
    }

    public function searchSuppliers(Request $request)
    {
        $term = $request->input('q', '');

        return response()->json(
            NasFreightsSupplier::where('is_active', true)
                ->where('branch_id', session('nas_freights_branch_id'))
                ->where(fn ($q) => $q->where('company_name', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%"))
                ->limit(15)->get(['id', 'code', 'company_name'])
                ->map(fn ($s) => ['id' => $s->id, 'text' => $s->code.' | '.$s->company_name, 'name' => $s->company_name])
        );
    }

    /**
     * Posted rows with the booking's amounts; a line is the price plus the demurrage.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, array<string, mixed>>  $stored  The bill's saved rows
     * @return list<array<string, mixed>>
     */
    private function bookingRows(array $rows, array $stored = []): array
    {
        return array_map(
            fn (array $row) => array_merge($row, [
                'line_amount' => round((float) ($row['price'] ?? 0) + (float) ($row['demurrage_amount'] ?? 0), 2),
            ]),
            $this->bookingAmounts->apply($rows, BillBookingAmounts::SUPPLIER, $stored),
        );
    }

    private function isUnconfirmed(NasFreightsSupplierBill $bill): bool
    {
        return in_array($bill->status, ['Draft', 'Submitted'], true);
    }

    private function refuse(string $message): JsonResponse
    {
        return response()->json(['message' => $message], 422);
    }

    /**
     * The saved document with its rows, for the activity log.
     *
     * @return array<string, mixed>
     */
    private function activitySnapshot(NasFreightsSupplierBill $document): array
    {
        $document = $document->fresh();

        return $this->activityLogService->values($document) + [
            'rows' => $this->activityLogService->lines($document->items()->get(), ['item_name' => '', 'location' => '', 'd_qty' => 'qty', 'price' => 'price', 'line_amount' => 'amount']),
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function logActivity(NasFreightsSupplierBill $document, PaymentOrderActivityEnum $event, array $properties): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_SUPPLIER_BILL,
            description: $event->value.': '.$document->pay_order_no,
            subject: $document,
            additionalProperties: $properties,
            event: $event->name,
        );
    }
}
