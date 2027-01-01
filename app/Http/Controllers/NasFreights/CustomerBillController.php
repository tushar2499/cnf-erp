<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\BillActivityEnum;
use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Helpers\CollectionCell;
use App\Http\Controllers\Controller;
use App\Http\Controllers\NasFreights\Concerns\SearchesListColumns;
use App\Http\Controllers\NasFreights\Concerns\TotalsListColumns;
use App\Http\Requests\NasFreights\CustomerBill\ConfirmCustomerBillRequest;
use App\Http\Requests\NasFreights\CustomerBill\CreateCustomerBillRequest;
use App\Http\Requests\NasFreights\CustomerBill\DestroyCustomerBillRequest;
use App\Http\Requests\NasFreights\CustomerBill\EditCustomerBillRequest;
use App\Http\Requests\NasFreights\CustomerBill\IndexCustomerBillRequest;
use App\Http\Requests\NasFreights\CustomerBill\LoadItemsCustomerBillRequest;
use App\Http\Requests\NasFreights\CustomerBill\PrintCustomerBillRequest;
use App\Http\Requests\NasFreights\CustomerBill\ShowCustomerBillRequest;
use App\Http\Requests\NasFreights\CustomerBill\StoreCustomerBillRequest;
use App\Http\Requests\NasFreights\CustomerBill\UpdateCustomerBillRequest;
use App\Models\NasFreights\NasFreightsBookingItem;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\NasFreights\NasFreightsCustomerBill;
use App\Models\NasFreights\NasFreightsCustomerBillItem;
use App\Models\NasFreights\NasFreightsVehicle;
use App\Services\ActivityLogService;
use App\Services\NasFreights\BillBookingAmounts;
use App\Services\NasFreights\BookingItemStatusService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Yajra\DataTables\Facades\DataTables;

class CustomerBillController extends Controller
{
    use SearchesListColumns;
    use TotalsListColumns;

    public function __construct(
        private ActivityLogService $activityLogService,
        private BookingItemStatusService $itemStatusService,
        private BillBookingAmounts $bookingAmounts,
    ) {}

    public function index(IndexCustomerBillRequest $request)
    {
        $tab = $request->input('tab');
        $tab = is_string($tab) && array_key_exists($tab, NasFreightsCustomerBill::LIST_TABS) ? $tab : 'all';

        if ($request->ajax()) {
            $fromDate = $request->input('from_date');
            $toDate = $request->input('to_date');

            $base = NasFreightsCustomerBill::where('branch_id', session('nas_freights_branch_id'))
                ->when($fromDate, fn ($q) => $q->whereDate('bill_date', '>=', $fromDate))
                ->when($toDate, fn ($q) => $q->whereDate('bill_date', '<=', $toDate));

            $statusCounts = (clone $base)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
            $tabCounts = collect(NasFreightsCustomerBill::LIST_TABS)
                ->map(fn (?array $statuses) => (int) ($statuses === null ? $statusCounts : $statusCounts->only($statuses))->sum());

            $query = (clone $base)
                ->with(['allocations.receipt:id,receipt_no', 'items.booking.items'])
                ->when(NasFreightsCustomerBill::LIST_TABS[$tab], fn ($q, array $statuses) => $q->whereIn('status', $statuses))
                // A column sort has to lead, so newest first applies only when no column is sorted.
                ->when(! $request->filled('order'), fn ($q) => $q->latest());

            $changed = [];
            $bookingChanged = function (NasFreightsCustomerBill $bill) use (&$changed): bool {
                return $changed[$bill->id] ??= $this->bookingAmounts->differs($bill, BillBookingAmounts::CUSTOMER);
            };

            return DataTables::of($query)
                ->with('tabCounts', $tabCounts)
                ->withQuery('totals', fn (Builder $filtered) => $this->listTotals($filtered, [
                    'sub_total'       => 'sub_total',
                    'tds_amount'      => 'tds_amount',
                    'total_amount'    => 'total_amount',
                    'received_amount' => 'received_amount',
                    'settled_amount'  => 'settled_amount',
                    'balance'         => 'total_amount - ('.NasFreightsCustomerBill::COVERED_SQL.')',
                ]))
                ->addIndexColumn()
                ->filterColumn('bill_date', fn ($q, $k) => $this->whereShownDate($q, 'bill_date', $k))
                ->filterColumn('from_date', fn ($q, $k) => $this->whereShownDate($q, 'from_date', $k))
                ->filterColumn('to_date', fn ($q, $k) => $this->whereShownDate($q, 'to_date', $k))
                ->editColumn('bill_date', fn ($r) => $r->bill_date?->format('d M Y') ?? '—')
                ->editColumn('from_date', fn ($r) => $r->from_date?->format('d M Y') ?? '—')
                ->editColumn('to_date', fn ($r) => $r->to_date?->format('d M Y') ?? '—')
                ->editColumn('sub_total', fn ($r) => number_format($r->sub_total, 2))
                ->editColumn('tds_amount', fn ($r) => number_format($r->tds_amount, 2))
                ->editColumn('total_amount', fn ($r) => number_format($r->total_amount, 2))
                ->editColumn('settled_amount', fn ($r) => number_format((float) $r->settled_amount, 2))
                ->addColumn('received_html', fn ($r) => CollectionCell::received($r, false))
                ->addColumn('balance_html', fn ($r) => CollectionCell::balance($r))
                ->addColumn('receipt_html', fn ($r) => view('nas-freights.customer-bills._money-receipts', ['bill' => $r])->render())
                ->filterColumn('receipt_html', fn ($q, $k) => $q->whereHas('allocations.receipt', fn ($receipt) => $receipt->where('receipt_no', 'like', '%'.trim($k).'%')))
                ->addColumn('status_badge', fn ($r) => match ($r->status) {
                    'Approved'  => '<span class="badge bg-success">CONFIRMED</span>',
                    'Paid'      => '<span class="badge bg-primary">PAID</span>',
                    'Submitted' => '<span class="badge bg-warning text-dark">SUBMITTED</span>',
                    default     => '<span class="badge bg-secondary">DRAFT</span>',
                }.($bookingChanged($r) ? '<div><span class="badge bg-info text-dark">Booking changed</span></div>' : ''))
                ->addColumn('action', function ($r) use ($bookingChanged) {
                    // A confirmed or paid bill is opened for editing only to take a corrected booking amount.
                    $edit = ($r->status === 'Draft' || $r->status === 'Submitted' || $bookingChanged($r))
                        ? '<a href="'.route('nas-freights.customer-bills.edit', $r->id).'" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fa fa-edit"></i></a> '
                        : '';
                    $view = '<a href="'.route('nas-freights.customer-bills.show', $r->id).'" class="btn btn-sm btn-outline-info" title="View"><i class="fa fa-eye"></i></a> '
                          .'<a href="'.route('nas-freights.customer-bills.print', $r->id).'" target="_blank" class="btn btn-sm btn-outline-dark" title="Print"><i class="fa fa-print"></i></a> '
                          .'<a href="'.route('nas-freights.customer-bills.mushak', $r->id).'" target="_blank" class="btn btn-sm btn-outline-secondary" title="Mushak-6.3"><i class="fa fa-file-invoice"></i></a> '
                          .'<a href="'.route('nas-freights.customer-bills.excel', $r->id).'" class="btn btn-sm btn-outline-success" title="Excel"><i class="fa fa-file-excel"></i></a> '
                          .$edit;
                    $confirm = ($r->status === 'Draft' || $r->status === 'Submitted')
                        ? '<button class="btn btn-sm btn-outline-success btn-confirm" data-url="'.route('nas-freights.customer-bills.confirm', $r->id).'" data-name="'.e($r->bill_no).'" title="Confirm"><i class="fa fa-check"></i></button> '
                        : '';
                    $del = ($r->status !== 'Paid')
                        ? '<button class="btn btn-sm btn-outline-danger btn-delete" data-url="'.route('nas-freights.customer-bills.destroy', $r->id).'" data-name="'.e($r->bill_no).'"><i class="fa fa-trash"></i></button>'
                        : '';

                    return $view.$confirm.$del;
                })
                ->removeColumn('items')
                ->rawColumns(['received_html', 'balance_html', 'receipt_html', 'status_badge', 'action'])
                ->make(true);
        }

        return view('nas-freights.customer-bills.index', compact('tab'));
    }

    /**
     * Show the new customer bill filter form
     *
     * @param  CreateCustomerBillRequest  $request  The validated request
     * @return View
     */
    public function create(CreateCustomerBillRequest $request)
    {
        return view('nas-freights.customer-bills.create', [
            'deliveryTypes' => NasFreightsCustomerBill::deliveryTypes(),
            'billTypes'     => NasFreightsCustomerBill::billTypes(),
            'printFormats'  => NasFreightsCustomerBill::printFormats(),
            'capacities'    => $this->capacityOptions(),
        ]);
    }

    /**
     * Load billable booking items for a customer and date range
     *
     * @param  LoadItemsCustomerBillRequest  $request  The validated request
     * @return JsonResponse
     */
    public function loadItems(LoadItemsCustomerBillRequest $request)
    {

        // (booking_id, cover_van_no) pairs already present in any customer bill item
        $billedPairs = NasFreightsCustomerBillItem::select('booking_id', 'item_code')
            ->whereNotNull('booking_id')
            ->get()
            ->map(fn ($r) => $r->booking_id.'_'.$r->item_code)
            ->flip()
            ->toArray();

        $capacityFilter = (string) $request->input('capacity', '');

        [$bookingItems, $blockedItems] = NasFreightsBookingItem::with('booking')
            ->join('nas_freights_bookings as load_booking', 'load_booking.id', '=', 'nas_freights_booking_items.booking_id')
            ->select('nas_freights_booking_items.*')
            ->whereBetween('load_booking.job_date', [$request->from_date, $request->to_date])
            ->where('load_booking.customer_id', $request->customer_id)
            ->orderBy('load_booking.job_date')
            ->orderBy('nas_freights_booking_items.id')
            ->get()
            ->filter(fn ($item) => ! isset($billedPairs[$item->booking_id.'_'.$item->cover_van_no]))
            ->filter(fn ($item) => NasFreightsBookingItem::capacityOverlaps($item->capacity, $capacityFilter))
            ->values()
            ->partition(fn (NasFreightsBookingItem $item) => $item->isBillable());
        $bookingItems = $bookingItems->values();

        $firstBooking = $bookingItems->first()?->booking;

        $items = $bookingItems->map(function ($item) {
            $b = $item->booking;
            $loc = trim(($item->location_from ?? '').($item->location_to ? ' - '.$item->location_to : ''));

            return [
                'booking_id'       => $b->id,
                'booking_item_id'  => $item->id,
                'job_no'           => $b->job_no,
                'booking_url'      => $b->openUrl(),
                'booking_date'     => $b->job_date?->format('Y-m-d'),
                'delivery_date'    => $b->delivery_date?->format('Y-m-d'),
                'item_code'        => $item->cover_van_no,
                'item_name'        => $item->cover_van_no.($item->location_from ? ' || '.$item->location_from : ''),
                'location'         => $loc,
                'price'            => (float) $item->customer_rate,
                'disc_percent'     => 0,
                'discount'         => 0,
                'ait_percent'      => (float) ($b->ait_percent ?? 0),
                'demurrage_day'    => (float) ($item->demurrage_days ?: 0),
                'demurrage_rate'   => (float) ($item->cus_demurrage_charge ?: 0),
                'demurrage_amount' => round((float) ($item->demurrage_days ?: 0) * (float) ($item->cus_demurrage_charge ?: 0), 2),
                'line_amount'      => round((float) $item->customer_rate, 2),
            ];
        });

        $customerAddress = '';
        if ($request->customer_id) {
            $customer = NasFreightsCustomer::find($request->customer_id);
            $customerAddress = $customer?->address ?? '';
        }

        $onScreen = array_filter(json_decode((string) $request->input('rows', '[]'), true) ?: [], 'is_array');

        return response()->json([
            'items'            => $items,
            'current'          => $this->bookingAmounts->apply($onScreen, BillBookingAmounts::CUSTOMER),
            'blocked_count'    => $blockedItems->count(),
            'customer_address' => $customerAddress,
            'delivery_type'    => $firstBooking?->sales_type ?? '',
            'tds_percent'      => (float) ($firstBooking?->tds_percent ?? 0),
            'ait_percent'      => (float) ($firstBooking?->ait_percent ?? 0),
            'vat_percent'      => (float) ($firstBooking?->vat_percent ?? 0),
        ]);
    }

    public function store(StoreCustomerBillRequest $request)
    {

        // Items arrive as a JSON string, not a nested array — a bill with enough
        // rows (17 fields each) blows past PHP's default max_input_vars (1000)
        // if posted as `items[0][field]=...`, silently truncating the row list.
        $items = json_decode($request->input('items', '[]'), true) ?: [];

        if (empty($items)) {
            return response()->json(['message' => 'Add at least one item row.'], 422);
        }

        DB::transaction(function () use ($request, $items) {
            // This locks the vans, so the amounts read next cannot change under the bill.
            $this->itemStatusService->refuseUnbillableRows($items);

            $calc = $this->calculateBill(
                $this->bookingAmounts->apply($items, BillBookingAmounts::CUSTOMER),
                (float) ($request->tds_percent ?? 0),
                (float) ($request->ait_percent ?? 0),
                (float) ($request->vat_percent ?? 0),
                $request->boolean('vat_on_ait'),
            );

            $billNo = NasFreightsCustomerBill::generateBillNo(session('nas_freights_branch_id'), $request->delivery_type);

            $bill = NasFreightsCustomerBill::create([
                'bill_no'          => $billNo,
                'from_date'        => $request->from_date,
                'to_date'          => $request->to_date,
                'customer_id'      => $request->customer_id ?: null,
                'customer_name'    => $request->customer_name,
                'customer_address' => $request->customer_address,
                'bill_date'        => $request->bill_date,
                'delivery_no'      => $billNo,
                'challan_no'       => $request->challan_no,
                'delivery_type'    => $request->delivery_type,
                'tds_percent'      => $calc['tds_percent'],
                'tds_amount'       => $calc['tds_amount'],
                'ait_percent'      => $calc['ait_percent'],
                'ait_amount'       => $calc['ait_amount'],
                'vat_percent'      => $calc['vat_percent'],
                'vat_amount'       => $calc['vat_amount'],
                'vat_on_ait'       => $calc['vat_on_ait'],
                'bill_type'        => $request->bill_type,
                'bill_by'          => $request->bill_by,
                'print_format'     => $request->input('print_format') ?: NasFreightsCustomerBill::DEFAULT_PRINT_FORMAT,
                'note'             => $request->note,
                'sub_total'        => $calc['sub_total'],
                'total_amount'     => $calc['total_amount'],
                'branch_id'        => session('nas_freights_branch_id'),
                'status'           => 'Draft',
                'entry_by'         => Auth::user()?->name ?? 'System',
                'created_by'       => auth()->id(),
                'updated_by'       => auth()->id(),
            ]);

            $this->saveItems($bill, $calc['rows']);

            $this->logActivity($bill, BillActivityEnum::CREATE, ['attributes' => $this->activitySnapshot($bill)]);
        });

        return response()->json(['message' => 'Customer bill created successfully.', 'redirect' => route('nas-freights.customer-bills.index')]);
    }

    public function show(ShowCustomerBillRequest $request, NasFreightsCustomerBill $customerBill)
    {
        $customerBill->load(['items.booking', 'items.bookingItem', 'allocations.receipt']);

        return view('nas-freights.customer-bills.show', compact('customerBill'));
    }

    public function edit(EditCustomerBillRequest $request, NasFreightsCustomerBill $customerBill)
    {
        $customerBill->load('items.booking');

        return view('nas-freights.customer-bills.edit', [
            'customerBill'   => $customerBill,
            'bookingAmounts' => $this->bookingAmounts->forEdit($customerBill->items, BillBookingAmounts::CUSTOMER),
            'deliveryTypes'  => NasFreightsCustomerBill::deliveryTypes(),
            'billTypes'      => NasFreightsCustomerBill::billTypes(),
            'printFormats'   => NasFreightsCustomerBill::printFormats(),
            'capacities'     => $this->capacityOptions(),
        ]);
    }

    public function update(UpdateCustomerBillRequest $request, NasFreightsCustomerBill $customerBill)
    {

        $items = json_decode($request->input('items', '[]'), true) ?: [];

        if (empty($items)) {
            return response()->json(['message' => 'Add at least one item row.'], 422);
        }

        DB::transaction(function () use ($request, $customerBill, $items) {
            // This locks the vans, so the amounts read next cannot change under the bill.
            $this->itemStatusService->refuseUnbillableRows($items);

            $calc = $this->calculateBill(
                $this->bookingAmounts->apply($items, BillBookingAmounts::CUSTOMER, $this->bookingAmounts->rowsOf($customerBill->items()->get())),
                (float) ($request->tds_percent ?? 0),
                (float) ($request->ait_percent ?? 0),
                (float) ($request->vat_percent ?? 0),
                $request->boolean('vat_on_ait'),
            );

            $locked = NasFreightsCustomerBill::lockForUpdate()->findOrFail($customerBill->id);
            $receipted = $locked->allocations()->exists();

            if ($problem = $locked->receiptedChangeProblem('BDT', $calc['total_amount'])) {
                throw ValidationException::withMessages([$problem[0] => $problem[1]]);
            }

            if ($receipted && (int) $request->customer_id !== (int) $locked->customer_id) {
                throw ValidationException::withMessages(['customer_id' => 'This bill has money receipts, so its customer cannot change.']);
            }

            $before = $this->activitySnapshot($customerBill);

            $customerBill->update([
                'from_date'        => $request->from_date,
                'to_date'          => $request->to_date,
                'customer_id'      => $request->customer_id ?: null,
                'customer_name'    => $request->customer_name,
                'customer_address' => $request->customer_address,
                'bill_date'        => $request->bill_date,
                'challan_no'       => $request->challan_no,
                'delivery_type'    => $request->delivery_type,
                'tds_percent'      => $calc['tds_percent'],
                'tds_amount'       => $calc['tds_amount'],
                'ait_percent'      => $calc['ait_percent'],
                'ait_amount'       => $calc['ait_amount'],
                'vat_percent'      => $calc['vat_percent'],
                'vat_amount'       => $calc['vat_amount'],
                'vat_on_ait'       => $calc['vat_on_ait'],
                'bill_type'        => $request->bill_type,
                'bill_by'          => $request->bill_by,
                'print_format'     => $request->input('print_format') ?: NasFreightsCustomerBill::DEFAULT_PRINT_FORMAT,
                'note'             => $request->note,
                'sub_total'        => $calc['sub_total'],
                'total_amount'     => $calc['total_amount'],
                'updated_by'       => auth()->id(),
            ]);
            // Rows or lists may be all that changed: the shown "last updated" date must still move.
            $customerBill->touch();

            $customerBill->items()->delete();
            $this->saveItems($customerBill, $calc['rows']);

            // A new total can turn a paid bill back into a confirmed one.
            if ($receipted) {
                $customerBill->syncReceivedAmount();
            }

            $this->logActivity($customerBill, BillActivityEnum::UPDATE, $this->activityLogService->difference($before, $this->activitySnapshot($customerBill)));
        });

        return response()->json(['message' => 'Customer bill updated successfully.', 'redirect' => route('nas-freights.customer-bills.index')]);
    }

    public function printView(PrintCustomerBillRequest $request, NasFreightsCustomerBill $customerBill)
    {
        $customerBill->load(['items.booking.products', 'items.bookingItem']);

        return view($customerBill->printViewName(), compact('customerBill'));
    }

    public function billExcel(PrintCustomerBillRequest $request, NasFreightsCustomerBill $customerBill)
    {
        $customerBill->load(['items.booking.products', 'items.bookingItem']);

        $firstItem = $customerBill->items->first();
        $firstBooking = $firstItem?->booking;
        $uniqueBookings = $customerBill->items->pluck('booking')->filter()->unique('id');
        $allProducts = $uniqueBookings->flatMap(fn ($b) => $b->products ?? collect());
        $goodsName = $allProducts->pluck('goods_name')->filter()->unique()->join(', ')
            ?: ($firstBooking?->goods_name ?? '—');
        $totalQty = $allProducts->sum('qty') ?: $customerBill->items->sum('b_qty');
        $qtyUnit = $allProducts->first()?->qty_unit ?? '';
        $totalWeight = $allProducts->sum('net_weight');
        $weightUnit = $allProducts->first()?->weight_unit ?? '';

        $subTotal = $customerBill->items->sum('net_amount');
        $totalDem = $customerBill->items->sum('demurrage_amount');
        $totalDemDays = $customerBill->items->sum('demurrage_day');
        $tdsAmt = (float) ($customerBill->tds_amount ?? 0);
        $tdsPct = (float) ($customerBill->tds_percent ?? 0);
        $vatPct = (float) ($customerBill->vat_percent ?? 0);
        $vatAmt = (float) ($customerBill->vat_amount ?? 0);
        $grossAmt = $subTotal + $totalDem + $tdsAmt + $vatAmt;

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet()->setTitle('Transport Bill');

        $sheet->mergeCells('A1:L1');
        $sheet->setCellValue('A1', 'TRANSPORT BILL');
        $sheet->getStyle('A1')->applyFromArray(['font' => ['bold' => true, 'size' => 14, 'underline' => true], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]]);
        $sheet->getRowDimension(1)->setRowHeight(22);

        $sheet->setCellValue('A3', 'To,');
        $sheet->setCellValue('A4', $customerBill->customer_name);
        $sheet->setCellValue('A5', $customerBill->customer_address);
        $sheet->getStyle('A4')->getFont()->setBold(true);

        $sheet->setCellValue('H3', 'Bill Date:');
        $sheet->setCellValue('I3', $customerBill->bill_date?->format('d/m/Y'));
        $sheet->setCellValue('H4', 'Bill No:');
        $sheet->setCellValue('I4', $customerBill->bill_no);
        $sheet->setCellValue('H5', 'Goods Name:');
        $sheet->setCellValue('I5', $goodsName);
        $sheet->setCellValue('H6', 'Qty & N.Weight:');
        $sheet->setCellValue('I6', ($totalQty > 0 ? number_format($totalQty, 2).($qtyUnit ? ' '.$qtyUnit : '') : '—')
            .($totalWeight > 0 ? ' & '.number_format($totalWeight, 2).' '.$weightUnit : ''));
        $sheet->getStyle('H3:H6')->getFont()->setBold(true);
        $sheet->getStyle('I3:I4')->getFont()->setBold(true);

        $headers = ['SL', 'Job No', 'Delivery Date', 'Cover Van No', 'Challan No', 'Cover Van Type', 'Capacity', 'Destination', 'Net Amt', 'Dem. Days', 'Total Dem.', 'Total Amt'];
        $col = 'A';
        foreach ($headers as $h) {
            $sheet->setCellValue($col.'8', $h);
            $col++;
        }
        $sheet->getStyle('A8:L8')->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '000000']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $row = 9;
        foreach ($customerBill->items as $i => $item) {
            $bItem = $item->bookingItem
                ?? ($item->booking_id
                    ? NasFreightsBookingItem::where('booking_id', $item->booking_id)
                        ->where('cover_van_no', $item->item_code)->first()
                    : null);
            $demDays = (float) ($item->demurrage_day ?? 0);
            $demAmt = (float) ($item->demurrage_amount ?? 0);
            $netAmt = $item->net_amount;
            $rowTot = $netAmt + $demAmt;
            $capacity = $bItem?->capacity ?? '';
            $vehicle = NasFreightsVehicle::where('vehicle_number', $item->item_code)->first();
            $vanType = $vehicle?->vehicle_type ?? '';

            $sheet->fromArray([
                $i + 1,
                $item->booking?->job_no ?? '—',
                $item->booking?->delivery_date ? $item->booking->delivery_date->format('d M Y') : '—',
                $item->item_code,
                $bItem?->challan_no ?? '—',
                $vanType,
                $capacity,
                $item->location,
                $netAmt,
                $demDays,
                $demAmt,
                (float) $rowTot,
            ], null, 'A'.$row);
            foreach (['I', 'K', 'L'] as $c) {
                $sheet->getStyle($c.$row)->getNumberFormat()->setFormatCode('#,##0.00');
            }
            if ($row % 2 === 0) {
                $sheet->getStyle('A'.$row.':L'.$row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F5FAF9');
            }
            $row++;
        }

        $sheet->mergeCells('A'.$row.':H'.$row);
        $sheet->setCellValue('A'.$row, 'Total Amount');
        $sheet->setCellValue('I'.$row, $subTotal);
        $sheet->setCellValue('J'.$row, $totalDemDays);
        $sheet->setCellValue('K'.$row, $totalDem);
        $sheet->setCellValue('L'.$row, $subTotal + $totalDem);
        $sheet->getStyle('A'.$row.':L'.$row)->applyFromArray(['font' => ['bold' => true], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E8E8E8']]]);
        $sheet->getStyle('A'.$row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        foreach (['I', 'K', 'L'] as $c) {
            $sheet->getStyle($c.$row)->getNumberFormat()->setFormatCode('#,##0.00');
        }
        $row++;

        $sheet->setCellValue('K'.$row, 'TDS Amount ('.number_format($tdsPct, 2).'%)');
        $sheet->setCellValue('L'.$row, $tdsAmt);
        $sheet->getStyle('K'.$row)->getFont()->setBold(true);
        $sheet->getStyle('L'.$row)->getNumberFormat()->setFormatCode('#,##0.00');
        $row++;

        $sheet->setCellValue('K'.$row, 'VAT Amount ('.number_format($vatPct, 2).'%)');
        $sheet->setCellValue('L'.$row, $vatAmt);
        $sheet->getStyle('K'.$row)->getFont()->setBold(true);
        $sheet->getStyle('L'.$row)->getNumberFormat()->setFormatCode('#,##0.00');
        $row++;

        $sheet->setCellValue('K'.$row, 'Gross Amount');
        $sheet->setCellValue('L'.$row, $grossAmt);
        $sheet->getStyle('K'.$row.':L'.$row)->applyFromArray(['font' => ['bold' => true], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D0D0D0']]]);
        $sheet->getStyle('L'.$row)->getNumberFormat()->setFormatCode('#,##0.00');
        $row += 2;

        $sheet->setCellValue('A'.$row, 'Please make all CHEQUE payable to NAS Freights And Logistics Ltd.');
        $sheet->getStyle('A'.$row)->getFont()->setBold(true)->getColor()->setRGB('C00000');
        $row++;
        $sheet->setCellValue('A'.$row, 'A/C: Mercantile Bank PLC.(1111001335991)');
        $row++;
        $sheet->setCellValue('A'.$row, 'For NAS Freights And Logistics Ltd.');
        $sheet->getStyle('A'.$row)->getFont()->setBold(true);

        foreach (['A' => 5, 'B' => 12, 'C' => 12, 'D' => 12, 'E' => 12, 'F' => 12, 'G' => 9, 'H' => 20, 'I' => 12, 'J' => 10, 'K' => 12, 'L' => 12] as $c => $w) {
            $sheet->getColumnDimension($c)->setWidth($w);
        }
        $sheet->getStyle('A8:L'.($row - 4))->applyFromArray(['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CCCCCC']]]]);

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(
            fn () => $writer->save('php://output'),
            "transport-bill-{$customerBill->bill_no}.xlsx",
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'max-age=0']
        );
    }

    public function mushakView(PrintCustomerBillRequest $request, NasFreightsCustomerBill $customerBill)
    {
        $customerBill->load('items');
        $customer = NasFreightsCustomer::find($customerBill->customer_id);

        return view('nas-freights.customer-bills.mushak', compact('customerBill', 'customer'));
    }

    public function confirm(ConfirmCustomerBillRequest $request, NasFreightsCustomerBill $customerBill)
    {
        if ($customerBill->status === 'Paid') {
            return response()->json(['message' => 'This bill is paid, so it cannot be confirmed again.'], 422);
        }

        $original = $customerBill->getRawOriginal();

        $customerBill->update(['status' => 'Approved', 'updated_by' => auth()->id()]);

        $this->logActivity($customerBill, BillActivityEnum::CONFIRM, $this->activityLogService->changes($customerBill, $original));

        return response()->json(['message' => 'Bill confirmed successfully.']);
    }

    public function destroy(DestroyCustomerBillRequest $request, NasFreightsCustomerBill $customerBill)
    {
        if ($customerBill->allocations()->exists()) {
            return response()->json(['message' => 'This bill has money receipts, so it cannot be deleted.'], 422);
        }

        DB::transaction(function () use ($customerBill) {
            $this->logActivity($customerBill, BillActivityEnum::DELETE, ['old' => $this->activitySnapshot($customerBill)]);

            $customerBill->items()->delete();
            $customerBill->delete();
        });

        return response()->json(['message' => 'Bill deleted.']);
    }

    public function searchCustomers(Request $request)
    {
        $term = $request->input('q', '');

        return response()->json(
            NasFreightsCustomer::where('status', 'Active')
                ->forBusiness(CustomerBusinessTypeEnum::TRANSPORT)
                ->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('customer_id', 'like', "%{$term}%")->orWhere('mobile', 'like', "%{$term}%"))
                ->limit(15)->get(['id', 'customer_id', 'name', 'mobile', 'address'])
                ->map(fn ($c) => [
                    'id'      => $c->id,
                    'text'    => $c->customer_id.'|'.$c->name.'|'.$c->mobile,
                    'name'    => $c->name,
                    'address' => $c->address,
                ])
        );
    }

    /**
     * Recalculate item rows and bill totals from quantity, price and the master rates
     *
     * The master AIT %, VAT % and TDS % apply to every row. They apply to the price only
     * (qty x price less discount), never to demurrage. A row's line amount is price base
     * + AIT + VAT; its TDS amount is shown beside it and added once at bill level.
     *
     * When $vatOnAit is true the VAT is charged on price base + AIT amount instead of
     * the price base alone.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     tds_percent: float, tds_amount: float,
     *     ait_percent: float, ait_amount: float,
     *     vat_percent: float, vat_amount: float, vat_on_ait: bool,
     *     sub_total: float, total_amount: float
     * }
     */
    private function calculateBill(array $items, float $tdsPercent, float $aitPercent, float $vatPercent, bool $vatOnAit = false): array
    {
        $tdsPercent = max(0.0, $tdsPercent);
        $aitPercent = max(0.0, $aitPercent);
        $vatPercent = max(0.0, $vatPercent);

        $rows = [];
        $aitAmount = $vatAmount = $tdsAmount = $subTotal = $demurrage = 0.0;

        foreach ($items as $item) {
            $gross = round((float) ($item['d_qty'] ?? 1) * (float) ($item['price'] ?? 0), 2);
            $discPercent = max(0.0, (float) ($item['disc_percent'] ?? 0));
            $discount = round($gross * $discPercent / 100, 2);
            $base = round($gross - $discount, 2);

            $rowAit = round($base * $aitPercent / 100, 2);
            $rowVat = round(($vatOnAit ? $base + $rowAit : $base) * $vatPercent / 100, 2);
            $rowTds = round($base * $tdsPercent / 100, 2);
            $lineAmount = round($base + $rowAit + $rowVat, 2);

            $rows[] = array_merge($item, [
                'disc_percent' => $discPercent,
                'discount'     => $discount,
                'ait_percent'  => $aitPercent,
                'ait_amount'   => $rowAit,
                'vat_amount'   => $rowVat,
                'tds_amount'   => $rowTds,
                'line_amount'  => $lineAmount,
            ]);

            $aitAmount += $rowAit;
            $vatAmount += $rowVat;
            $tdsAmount += $rowTds;
            $subTotal += $lineAmount;
            $demurrage += (float) ($item['demurrage_amount'] ?? 0);
        }

        return [
            'rows'         => $rows,
            'tds_percent'  => $tdsPercent,
            'tds_amount'   => round($tdsAmount, 2),
            'ait_percent'  => $aitPercent,
            'ait_amount'   => round($aitAmount, 2),
            'vat_percent'  => $vatPercent,
            'vat_amount'   => round($vatAmount, 2),
            'vat_on_ait'   => $vatOnAit,
            'sub_total'    => round($subTotal, 2),
            'total_amount' => round($subTotal + $demurrage + $tdsAmount, 2),
        ];
    }

    /**
     * Persist calculated item rows against a bill
     *
     * @param  array<int, array<string, mixed>>  $rows  Rows returned by calculateBill()
     */
    private function saveItems(NasFreightsCustomerBill $bill, array $rows): void
    {
        foreach ($rows as $item) {
            NasFreightsCustomerBillItem::create([
                'bill_id'          => $bill->id,
                'booking_id'       => $item['booking_id'] ?: null,
                'booking_item_id'  => $item['booking_item_id'] ?: null,
                'booking_date'     => $item['booking_date'] ? Carbon::parse($item['booking_date'])->format('Y-m-d') : null,
                'delivery_date'    => $item['delivery_date'] ? Carbon::parse($item['delivery_date'])->format('Y-m-d') : null,
                'item_code'        => $item['item_code'] ?? null,
                'item_name'        => $item['item_name'] ?? null,
                'location'         => $item['location'] ?? null,
                'b_qty'            => $item['b_qty'] ?? 1,
                'd_qty'            => $item['d_qty'] ?? 1,
                'due_qty'          => $item['due_qty'] ?? 0,
                'price'            => $item['price'] ?? 0,
                'disc_percent'     => $item['disc_percent'],
                'discount'         => $item['discount'],
                'ait_percent'      => $item['ait_percent'],
                'ait_amount'       => $item['ait_amount'],
                'vat_amount'       => $item['vat_amount'],
                'tds_amount'       => $item['tds_amount'],
                'demurrage_day'    => $item['demurrage_day'] ?? 0,
                'demurrage_amount' => $item['demurrage_amount'] ?? 0,
                'line_amount'      => $item['line_amount'],
                'note'             => filled($item['note'] ?? null) ? trim($item['note']) : null,
            ]);
        }
    }

    /**
     * Distinct capacity values used to suggest filter options
     *
     * @return Collection<int, string>
     */
    private function capacityOptions(): Collection
    {
        return NasFreightsBookingItem::query()
            ->whereNotNull('capacity')
            ->where('capacity', '!=', '')
            ->distinct()
            ->orderBy('capacity')
            ->pluck('capacity');
    }

    /**
     * The saved document with its rows, for the activity log.
     *
     * @return array<string, mixed>
     */
    private function activitySnapshot(NasFreightsCustomerBill $document): array
    {
        $document = $document->fresh();

        return $this->activityLogService->values($document) + [
            'rows' => $this->activityLogService->lines($document->items()->get(), ['item_name' => '', 'location' => '', 'd_qty' => 'qty', 'price' => 'price', 'line_amount' => 'amount']),
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function logActivity(NasFreightsCustomerBill $document, BillActivityEnum $event, array $properties): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_CUSTOMER_BILL,
            description: $event->value.': '.$document->bill_no,
            subject: $document,
            additionalProperties: $properties,
            event: $event->name,
        );
    }
}
