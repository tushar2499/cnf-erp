<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\BookingActivityEnum;
use App\Enums\Activity\CustomerActivityEnum;
use App\Enums\Activity\IncotermActivityEnum;
use App\Enums\Activity\OverseasAgentActivityEnum;
use App\Enums\Activity\PortActivityEnum;
use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Enums\NasFreights\LookupTypeEnum;
use App\Helpers\NumberHelper;
use App\Http\Controllers\Controller;
use App\Http\Controllers\NasFreights\Concerns\SearchesListColumns;
use App\Http\Controllers\NasFreights\Concerns\TotalsListColumns;
use App\Http\Requests\NasFreights\FreightExportBooking\CreateFreightExportBookingRequest;
use App\Http\Requests\NasFreights\FreightExportBooking\DestroyFreightExportBookingRequest;
use App\Http\Requests\NasFreights\FreightExportBooking\EditFreightExportBookingRequest;
use App\Http\Requests\NasFreights\FreightExportBooking\IndexFreightExportBookingRequest;
use App\Http\Requests\NasFreights\FreightExportBooking\QuickStoreCustomerRequest;
use App\Http\Requests\NasFreights\FreightExportBooking\QuickStoreIncotermRequest;
use App\Http\Requests\NasFreights\FreightExportBooking\QuickStoreOverseasAgentRequest;
use App\Http\Requests\NasFreights\FreightExportBooking\QuickStorePortRequest;
use App\Http\Requests\NasFreights\FreightExportBooking\ShowFreightExportBookingRequest;
use App\Http\Requests\NasFreights\FreightExportBooking\StoreFreightExportBookingRequest;
use App\Http\Requests\NasFreights\FreightExportBooking\StorePartialFreightExportBookingRequest;
use App\Http\Requests\NasFreights\FreightExportBooking\UpdateFreightExportBookingRequest;
use App\Models\Employee;
use App\Models\NasFreights\NasFreightsContainerType;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\NasFreights\NasFreightsExportMoneyReceiptAllocation;
use App\Models\NasFreights\NasFreightsFreightExportBooking;
use App\Models\NasFreights\NasFreightsFreightExportBookingBill;
use App\Models\NasFreights\NasFreightsFreightExportBookingDocument;
use App\Models\NasFreights\NasFreightsFreightExportBookingExpense;
use App\Models\NasFreights\NasFreightsLookup;
use App\Models\NasFreights\NasFreightsOverseasAgent;
use App\Models\NasFreights\NasFreightsPackageType;
use App\Models\NasFreights\NasFreightsShippingCarrier;
use App\Services\ActivityLogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class FreightExportBookingController extends Controller
{
    use SearchesListColumns;
    use TotalsListColumns;

    public function __construct(private ActivityLogService $activityLogService) {}

    private function formData(?NasFreightsFreightExportBooking $exportBooking = null): array
    {
        return [
            // A saved value that left the list stays on this booking's form, so saving does not change it.
            'serviceTypes'   => collect(NasFreightsFreightExportBooking::serviceTypes())
                ->push($exportBooking?->service_type)->filter()->unique()->values(),
            'statuses'       => NasFreightsFreightExportBooking::statuses(),
            'incoterms'      => NasFreightsLookup::names(LookupTypeEnum::EXPORT_INCOTERM)
                ->push($exportBooking?->incoterms)->filter()->unique()->values(),
            'polPorts'       => NasFreightsLookup::names(LookupTypeEnum::EXPORT_POL)
                ->push($exportBooking?->pol)->filter()->unique()->values(),
            'podPorts'       => NasFreightsLookup::names(LookupTypeEnum::EXPORT_POD)
                ->push($exportBooking?->pod)->filter()->unique()->values(),
            'currencies'     => ['BDT', 'USD', 'EUR', 'GBP', 'JPY', 'CNY', 'INR', 'SGD', 'AUD', 'AED'],
            'weightUnits'    => ['KG', 'MT', 'LB'],
            'containerSizes' => NasFreightsContainerType::active()->pluck('name'),
            'packageTypes'   => NasFreightsPackageType::active()->pluck('name'),
            'today'          => now()->format('Y-m-d'),
        ];
    }

    public function index(IndexFreightExportBookingRequest $request)
    {

        if ($request->ajax()) {
            $fromDate = $request->input('from_date');
            $toDate = $request->input('to_date');

            $canManageExpense = $request->user()->hasPermission('freight.export-booking.expense-manage');
            $canManageTransport = $request->user()->hasPermission('freight.export-booking.transport-manage');

            $query = NasFreightsFreightExportBooking::with(['customer', 'partyInvoices', 'documents', 'bills:id,export_booking_id,total_bdt_amount,vat_amount_bdt'])
                ->where('branch_id', session('nas_freights_branch_id'))
                ->when($request->status_filter, fn ($q, $s) => $q->where('status', $s))
                ->when($fromDate, fn ($q) => $q->whereDate('booking_date', '>=', $fromDate))
                ->when($toDate, fn ($q) => $q->whereDate('booking_date', '<=', $toDate));

            return DataTables::of($query)
                ->addIndexColumn()
                ->orderColumn('export_booking_no', NasFreightsFreightExportBooking::jobNumberOrderSql())
                ->editColumn('booking_date', fn ($r) => $r->booking_date?->format('d M Y') ?? '—')
                ->addColumn('customer_name', fn ($r) => $r->customer?->name ?? '—')
                ->addColumn('party_bill_ref_no', fn ($r) => $r->party_bill_ref_no ?? '—')
                ->editColumn('party_bill_date', fn ($r) => $r->party_bill_date?->format('d M Y') ?? '—')
                ->addColumn('party_invoice_no', fn ($r) => $r->partyInvoices->pluck('invoice_no')->filter()->unique()->implode(', ') ?: '—')
                ->addColumn('export_bl_no', fn ($r) => $r->documentNumbers(NasFreightsFreightExportBookingDocument::EXPORT_BL) ?: '—')
                ->addColumn('route', fn ($r) => ($r->pol ?? '—').' → '.($r->pod ?? '—'))
                ->addColumn('bill_amount', function ($r) {
                    $total = $r->bills->sum(fn ($bill) => $bill->totalWithVatBdt());

                    return $total > 0 ? number_format($total, 2) : '—';
                })
                ->addColumn('transport_amount', fn ($r) => $r->transport_amount > 0 ? number_format($r->transport_amount, 2) : '—')
                ->addColumn('expense_amount', function ($r) {
                    $total = NasFreightsFreightExportBookingExpense::where('booking_id', $r->id)
                        ->orderBy('id')
                        ->value('total_expense_amount');

                    return $total > 0 ? number_format($total, 2) : '—';
                })
                ->addColumn('status_badge', fn ($r) => match ($r->status) {
                    'Confirmed'  => '<span class="badge bg-success">Confirmed</span>',
                    'In-Transit' => '<span class="badge bg-info text-dark">In-Transit</span>',
                    'Delivered'  => '<span class="badge bg-primary">Delivered</span>',
                    'Cancelled'  => '<span class="badge bg-danger">Cancelled</span>',
                    default      => '<span class="badge bg-secondary">Draft</span>',
                })
                ->addColumn('action', function ($r) use ($canManageExpense, $canManageTransport) {
                    $html = '<div class="d-flex flex-nowrap gap-1">';

                    if ($canManageExpense) {
                        $expenseUrl = route('nas-freights.freight-export-bookings.expense.edit', $r->id);
                        $html .= '<a href="'.$expenseUrl.'" class="btn btn-sm btn-outline-success py-0 px-1" title="Expense"><i class="fa fa-receipt"></i></a>';
                    }

                    if ($canManageTransport) {
                        $transportUrl = route('nas-freights.freight-export-bookings.transport.edit', $r->id);
                        $html .= '<a href="'.$transportUrl.'" class="btn btn-sm btn-outline-warning py-0 px-1" title="Transport"><i class="fa fa-truck"></i></a>';
                    }

                    $html .= '<a href="'.route('nas-freights.freight-export-bookings.show', $r->id).'" class="btn btn-sm btn-outline-info py-0 px-1" title="View"><i class="fa fa-eye"></i></a>'
                    .'<a href="'.route('nas-freights.freight-export-bookings.edit', $r->id).'" class="btn btn-sm btn-outline-primary py-0 px-1" title="Edit"><i class="fa fa-edit"></i></a>'
                    .'<button class="btn btn-sm btn-outline-danger py-0 px-1 btn-delete"'
                    .' data-url="'.route('nas-freights.freight-export-bookings.destroy', $r->id).'"'
                    .' data-name="'.e($r->export_booking_no).'"><i class="fa fa-trash"></i></button>';

                    $html .= '</div>';

                    return $html;
                })
                ->filterColumn('export_booking_no', fn ($q, $k) => $this->whereJobNo($q, 'export_booking_no', $k))
                ->filterColumn('booking_date', fn ($q, $k) => $this->whereShownDate($q, 'booking_date', $k))
                ->filterColumn('party_bill_date', fn ($q, $k) => $this->whereShownDate($q, 'party_bill_date', $k))
                ->filterColumn('customer_name', fn ($q, $k) => $q->whereHas('customer', fn ($s) => $this->whereName($s, 'name', $k)))
                ->filterColumn('route', function ($q, $k) {
                    $ports = array_map('trim', preg_split('/→|->/u', $k, 2));

                    if (count($ports) === 2) {
                        $q->when($ports[0], fn ($s, $pol) => $s->where('pol', 'like', "%{$pol}%"))
                            ->when($ports[1], fn ($s, $pod) => $s->where('pod', 'like', "%{$pod}%"));

                        return;
                    }

                    $q->where(fn ($s) => $s->where('pol', 'like', "%{$k}%")->orWhere('pod', 'like', "%{$k}%"));
                })
                ->filterColumn('party_bill_ref_no', fn ($q, $k) => $q->where('party_bill_ref_no', 'like', "%{$k}%"))
                ->filterColumn('party_invoice_no', fn ($q, $k) => $q->whereHas('partyInvoices', fn ($s) => $s->where('invoice_no', 'like', "%{$k}%")))
                ->filterColumn('export_bl_no', fn ($q, $k) => $q->whereHas('documents', fn ($s) => $s->where('doc_type', NasFreightsFreightExportBookingDocument::EXPORT_BL)->where('doc_no', 'like', "%{$k}%")))
                ->rawColumns(['status_badge', 'action'])
                ->withQuery('totals', fn (Builder $filtered) => $this->amountTotals($filtered))
                ->make(true);
        }

        return view('nas-freights.freight-export-bookings.index');
    }

    public function create(CreateFreightExportBookingRequest $request)
    {
        return view('nas-freights.freight-export-bookings.create', array_merge($this->formData(), [
            'exportBooking' => null,
            'existingItems' => [],
            'nextBookingNo' => NasFreightsFreightExportBooking::generateExportBookingNo((int) session('nas_freights_branch_id')),
        ]));
    }

    public function store(StoreFreightExportBookingRequest $request)
    {

        // Tried again when two saves lock the same number series at once.
        $exportBooking = DB::transaction(function () use ($request) {
            $exportBooking = NasFreightsFreightExportBooking::create(array_merge($this->prepareData($request), [
                'export_booking_no' => $request->filled('export_booking_no')
                    ? $request->input('export_booking_no')
                    : NasFreightsFreightExportBooking::generateExportBookingNo((int) session('nas_freights_branch_id'), lock: true),
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]));
            $this->saveItems($exportBooking, $request->input('items', []));
            $this->savePartyDocuments($exportBooking, $request->input('party_documents', []));

            $this->logActivity($exportBooking, BookingActivityEnum::CREATE, ['attributes' => $this->activitySnapshot($exportBooking)]);

            return $exportBooking;
        }, 3);

        return redirect()->route('nas-freights.freight-export-bookings.index')
            ->with('success', 'Freight Export Booking/Job '.$exportBooking->export_booking_no.' created successfully.');
    }

    public function storePartial(StorePartialFreightExportBookingRequest $request, NasFreightsFreightExportBooking $exportBooking)
    {
        abort_unless((int) $exportBooking->branch_id === (int) session('nas_freights_branch_id'), 404);

        if ($exportBooking->isPartial()) {
            return redirect()->route('nas-freights.freight-export-bookings.show', $exportBooking)
                ->with('error', 'Booking/Job '.$exportBooking->export_booking_no.' is already a partial job. Create the partial from its parent job.');
        }

        $partial = DB::transaction(function () use ($exportBooking) {
            $partial = $exportBooking->createPartial();

            $this->logActivity($partial, BookingActivityEnum::CREATE, [
                'attributes' => $this->activitySnapshot($partial) + ['parent_job' => $exportBooking->export_booking_no],
            ]);

            return $partial;
        }, 3);

        $count = $exportBooking->partials()->count();
        $destination = $request->user()->hasPermission('freight.export-booking.edit')
            ? route('nas-freights.freight-export-bookings.edit', $partial)
            : route('nas-freights.freight-export-bookings.index');

        return redirect($destination)->with('success', 'Partial job '.$partial->export_booking_no.' created. '
            .$exportBooking->export_booking_no.' now has '.$count.' '.Str::plural('partial job', $count).'. Review and adjust the cargo.');
    }

    public function show(ShowFreightExportBookingRequest $request, NasFreightsFreightExportBooking $exportBooking)
    {
        $exportBooking->load(['parent', 'partials', 'customer', 'salesperson', 'overseasAgent', 'shippingCarrier', 'items', 'partyInvoices', 'documents', 'transportItems', 'bills', 'expense.items.expenseHead']);

        return view('nas-freights.freight-export-bookings.show', compact('exportBooking'));
    }

    public function edit(EditFreightExportBookingRequest $request, NasFreightsFreightExportBooking $exportBooking)
    {
        $exportBooking->load(['parent', 'partials', 'items', 'partyInvoices', 'documents', 'overseasAgent', 'shippingCarrier', 'transportItems', 'bills', 'expense.items.expenseHead']);
        $existingItems = $exportBooking->items->map(fn ($i) => [
            'item_type'          => $i->item_type,
            'container_size'     => $i->container_size,
            'container_no'       => $i->container_no,
            'seal_no'            => $i->seal_no,
            'package_type'       => $i->item_type === 'package' ? $i->package_type : null,
            'package_qty'        => $i->item_type === 'container' ? $i->package_qty : null,
            'package_unit'       => $i->item_type === 'container' ? $i->package_type : null,
            'quantity'           => $i->quantity,
            'gross_weight'       => NumberHelper::trimDecimals($i->gross_weight),
            'chargeable_weight'  => NumberHelper::trimDecimals($i->chargeable_weight),
            'weight_unit'        => $i->weight_unit,
            'volume_cbm'         => NumberHelper::trimDecimals($i->volume_cbm),
            'country_of_origin'  => $i->country_of_origin,
            'is_dangerous_goods' => $i->is_dangerous_goods ? '1' : '0',
            'special_handling'   => $i->special_handling,
        ])->values();

        return view('nas-freights.freight-export-bookings.create', array_merge($this->formData($exportBooking), [
            'exportBooking' => $exportBooking,
            'existingItems' => $existingItems,
        ]));
    }

    public function update(UpdateFreightExportBookingRequest $request, NasFreightsFreightExportBooking $exportBooking)
    {

        DB::transaction(function () use ($request, $exportBooking) {
            $before = $this->activitySnapshot($exportBooking);
            // Read before the save: the partial jobs are found by the old number.
            $partialNumbers = $request->has('export_booking_no') && $request->input('export_booking_no') !== $exportBooking->export_booking_no
                ? $exportBooking->partialRenames($request->input('export_booking_no'))
                : collect();

            $exportBooking->update(array_merge(
                $this->prepareData($request),
                $request->has('export_booking_no') ? ['export_booking_no' => $request->input('export_booking_no')] : [],
                ['updated_by' => auth()->id()],
            ));
            // Rows or lists may be all that changed: the shown "last updated" date must still move.
            $exportBooking->touch();
            $exportBooking->items()->delete();
            $this->saveItems($exportBooking, $request->input('items', []));

            // The form always posts every Party Document field, even when empty. A request without the
            // key (a form opened before Party Documents existed) must leave the saved rows alone.
            if ($request->has('party_documents')) {
                $exportBooking->partyInvoices()->delete();
                $exportBooking->documents()->delete();
                $this->savePartyDocuments($exportBooking, $request->input('party_documents', []));
            }

            $this->logActivity($exportBooking, BookingActivityEnum::UPDATE, $this->activityLogService->difference($before, $this->activitySnapshot($exportBooking)));
            $this->renamePartials($partialNumbers);
        });

        $destination = $request->user()->hasPermission('freight.export-booking.view')
            ? route('nas-freights.freight-export-bookings.show', $exportBooking)
            : route('nas-freights.freight-export-bookings.index');

        return redirect($destination)->with('success', 'Freight Export Booking/Job '.$exportBooking->export_booking_no.' updated.');
    }

    public function destroy(DestroyFreightExportBookingRequest $request, NasFreightsFreightExportBooking $exportBooking)
    {
        if (NasFreightsExportMoneyReceiptAllocation::where('booking_id', $exportBooking->id)->exists()) {
            return response()->json(['message' => 'This booking/job has money receipts, so it cannot be deleted.'], 422);
        }

        $partials = $exportBooking->partials()->count();

        if ($partials > 0) {
            return response()->json(['message' => 'This booking/job has '.$partials.' '.Str::plural('partial job', $partials).', so it cannot be deleted. Delete the partial jobs first.'], 422);
        }

        DB::transaction(function () use ($exportBooking) {
            $this->logActivity($exportBooking, BookingActivityEnum::DELETE, ['old' => $this->activitySnapshot($exportBooking)]);

            $exportBooking->delete();
        });

        return response()->json(['message' => 'Freight Export Booking/Job '.$exportBooking->export_booking_no.' deleted.']);
    }

    public function searchCustomers(Request $request)
    {
        $q = $request->get('q', '');

        return response()->json(
            NasFreightsCustomer::forBusiness(CustomerBusinessTypeEnum::EXPORT)
                ->where(fn ($query) => $query->where('name', 'like', '%'.$q.'%')->orWhere('customer_id', 'like', '%'.$q.'%'))
                ->limit(20)
                ->select(['id', 'name', 'customer_id', 'address'])
                ->get()
                ->map(fn ($c) => ['id' => $c->id, 'text' => $c->customer_id.' — '.$c->name, 'name' => $c->name, 'address' => $c->address])
        );
    }

    public function quickStoreCustomer(QuickStoreCustomerRequest $request)
    {
        $customer = DB::transaction(function () use ($request) {
            $prefix = 'CUS-';

            $customer = NasFreightsCustomer::create([
                'branch_id'     => session('nas_freights_branch_id'),
                'business_type' => CustomerBusinessTypeEnum::EXPORT,
                'id_prefix'     => $prefix,
                'customer_id'   => NasFreightsCustomer::generateCustomerId($prefix),
                'name'          => $request->name,
                'phone'         => $request->phone ?? '',
                'status'        => 'Active',
                'created_by'    => auth()->id(),
                'updated_by'    => auth()->id(),
            ]);

            $this->activityLogService->log(
                logName: ActivityLogNameEnum::NAS_FREIGHTS_CUSTOMER,
                description: CustomerActivityEnum::CREATE->value.': '.$customer->name,
                subject: $customer,
                additionalProperties: ['attributes' => $this->activityLogService->values($customer)],
                event: CustomerActivityEnum::CREATE->name,
            );

            return $customer;
        });

        return response()->json([
            'id'      => $customer->id,
            'text'    => $customer->customer_id.' — '.$customer->name,
            'name'    => $customer->name,
            'address' => $customer->address ?? '',
            'message' => 'Customer "'.$customer->name.'" created successfully.',
        ]);
    }

    public function quickStoreOverseasAgent(QuickStoreOverseasAgentRequest $request)
    {
        $agent = NasFreightsOverseasAgent::create([
            'agent_code'     => NasFreightsOverseasAgent::generateCode(),
            'name'           => $request->name,
            'country'        => $request->country,
            'city'           => $request->city,
            'address'        => $request->address,
            'contact_person' => $request->contact_person,
            'designation'    => $request->designation,
            'email'          => $request->email,
            'phone'          => $request->phone,
            'mobile'         => $request->mobile,
            'payment_terms'  => $request->payment_terms,
            'remarks'        => $request->remarks,
            'is_active'      => $request->boolean('is_active', true),
            'created_by'     => auth()->id(),
            'updated_by'     => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_OVERSEAS_AGENT,
            description: OverseasAgentActivityEnum::CREATE->value.': '.$agent->name,
            subject: $agent,
            additionalProperties: ['attributes' => $this->activityLogService->values($agent)],
            event: OverseasAgentActivityEnum::CREATE->name,
        );

        return response()->json([
            'id'      => $agent->id,
            'text'    => $agent->agent_code.' — '.$agent->name.' ('.$agent->country.')',
            'message' => 'Overseas agent "'.$agent->name.'" created successfully.',
        ]);
    }

    public function quickStoreIncoterm(QuickStoreIncotermRequest $request)
    {
        $incoterm = NasFreightsLookup::create([
            'type'       => LookupTypeEnum::EXPORT_INCOTERM,
            'name'       => $request->name,
            'sort_order' => NasFreightsLookup::where('type', LookupTypeEnum::EXPORT_INCOTERM)->max('sort_order') + 1,
            'is_active'  => true,
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_LOOKUP,
            description: IncotermActivityEnum::CREATE->value.': '.$incoterm->name,
            subject: $incoterm,
            additionalProperties: ['attributes' => $this->activityLogService->values($incoterm)],
            event: IncotermActivityEnum::CREATE->name,
        );

        return response()->json([
            'name'    => $incoterm->name,
            'message' => 'Incoterm "'.$incoterm->name.'" created successfully.',
        ]);
    }

    /** A new name for the POL or POD list. The booking saves the name itself, never this row's id. */
    public function quickStorePort(QuickStorePortRequest $request)
    {
        $port = NasFreightsLookup::create([
            'type'       => $request->lookupType(),
            'name'       => $request->name,
            'is_active'  => true,
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_LOOKUP,
            description: PortActivityEnum::CREATE->value.': '.$port->name,
            subject: $port,
            additionalProperties: ['attributes' => $this->activityLogService->values($port)],
            event: PortActivityEnum::CREATE->name,
        );

        return response()->json([
            'name'    => $port->name,
            'message' => 'Port "'.$port->name.'" created successfully.',
        ]);
    }

    public function searchEmployees(Request $request)
    {
        $q = $request->get('q', '');

        return response()->json(
            Employee::where('name', 'like', '%'.$q.'%')
                ->where('is_active', true)
                ->limit(20)
                ->select(['id', 'name', 'code'])
                ->get()
                ->map(fn ($e) => ['id' => $e->id, 'text' => $e->name])
        );
    }

    public function searchOverseasAgents(Request $request)
    {
        $q = $request->get('q', '');

        return response()->json(
            NasFreightsOverseasAgent::where('is_active', true)
                ->where(fn ($query) => $query->where('name', 'like', '%'.$q.'%')
                    ->orWhere('agent_code', 'like', '%'.$q.'%')
                    ->orWhere('country', 'like', '%'.$q.'%'))
                ->limit(20)
                ->get(['id', 'agent_code', 'name', 'country', 'city'])
                ->map(fn ($a) => ['id' => $a->id, 'text' => $a->agent_code.' — '.$a->name.' ('.$a->country.')'])
        );
    }

    public function searchShippingCarriers(Request $request)
    {
        $q = $request->get('q', '');

        return response()->json(
            NasFreightsShippingCarrier::where('is_active', true)
                ->where(fn ($query) => $query->where('name', 'like', '%'.$q.'%')
                    ->orWhere('carrier_code', 'like', '%'.$q.'%')
                    ->orWhere('scac_code', 'like', '%'.$q.'%'))
                ->limit(20)
                ->get(['id', 'carrier_code', 'name', 'scac_code'])
                ->map(fn ($c) => ['id' => $c->id, 'text' => $c->carrier_code.' — '.$c->name.($c->scac_code ? ' ('.$c->scac_code.')' : '')])
        );
    }

    /**
     * Billed, transport and expense totals of the bookings the list matches, counted as the cells count them.
     *
     * @return array<string, string>
     */
    private function amountTotals(Builder $filtered): array
    {
        $ids = fn () => $this->unpagedQuery($filtered)->select('nas_freights_freight_export_bookings.id');

        $billed = NasFreightsFreightExportBookingBill::whereIn('export_booking_id', $ids())->sum(DB::raw('total_bdt_amount + vat_amount_bdt'));
        // The cell shows one expense row of a booking, the first.
        $shown = NasFreightsFreightExportBookingExpense::selectRaw('MIN(id)')->whereIn('booking_id', $ids())->groupBy('booking_id');
        $spent = NasFreightsFreightExportBookingExpense::whereIn('id', $shown)->sum('total_expense_amount');

        return $this->listTotals($filtered, ['transport_amount' => 'transport_amount']) + [
            'bill_amount'    => number_format((float) $billed, 2),
            'expense_amount' => number_format((float) $spent, 2),
        ];
    }

    private function prepareData(Request $request): array
    {
        $currency = $request->currency ?: 'BDT';

        return [
            'branch_id'             => session('nas_freights_branch_id'),
            'customer_id'           => $request->customer_id ?: null,
            'party_bill_ref_no'     => $request->party_bill_ref_no ?: null,
            'party_bill_date'       => $request->party_bill_date ?: null,
            'salesperson_id'        => $request->salesperson_id ?: null,
            'overseas_agent_id'     => $request->overseas_agent_id ?: null,
            'shipping_carrier_id'   => $request->shipping_carrier_id ?: null,
            'booking_date'          => $request->booking_date,
            'service_type'          => $request->service_type,
            'incoterms'             => $request->incoterms ?: null,
            'currency'              => $currency,
            'exchange_rate'         => $currency === 'BDT' ? 1 : $request->exchange_rate,
            'pol'                   => $request->pol ?: null,
            'pod'                   => $request->pod ?: null,
            'place_of_receipt'      => $request->place_of_receipt ?: null,
            'commodity_description' => $request->commodity_description ?: null,
            // The form has no HS Code input: codes saved earlier or imported must survive an update.
            ...($request->has('hs_codes') ? ['hs_codes' => $this->normalizeHsCodes((array) $request->input('hs_codes'))] : []),
            'vessel_name'           => $request->vessel_name ?: null,
            'voyage_no'             => $request->voyage_no ?: null,
            'booking_note_no'       => $request->booking_note_no ?: null,
            'lc_no'                 => $request->lc_no ?: null,
            'etd'                   => $request->etd ?: null,
            'eta'                   => $request->eta ?: null,
            'status'                => $request->status ?: 'Draft',
            'remarks'               => $request->remarks ?: null,
        ];
    }

    /**
     * @param  array<int, mixed>  $codes
     * @return array<int, string>|null
     */
    private function normalizeHsCodes(array $codes): ?array
    {
        $clean = collect($codes)
            ->map(fn ($code) => trim((string) $code))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return $clean ?: null;
    }

    /**
     * Replace-all semantics: callers delete existing rows first on update.
     * Saves the Party Documents of the form. One Party Document is a Party Invoice plus an Export
     * B/L, HAWB/HBL, EXP and S.B., each with a number and a date. A Party Invoice needs a number;
     * the other four need a number or a date. A Party Document with nothing left is skipped and
     * one identical to an earlier one is dropped; the same B/L in two different Party Documents
     * is kept in both. The saved ones are numbered 1, 2, 3 in typed order and every row carries
     * its number, so a row can always be traced to its Party Document.
     *
     * @param  array<int, array<string, array{no?: mixed, date?: mixed}>>  $partyDocuments
     */
    private function savePartyDocuments(NasFreightsFreightExportBooking $exportBooking, array $partyDocuments): void
    {
        collect($partyDocuments)
            ->map(fn ($partyDocument) => $this->partyDocumentParts((array) $partyDocument))
            ->filter()
            ->unique(fn (array $parts) => json_encode($parts))
            ->values()
            ->each(function (array $parts, int $index) use ($exportBooking) {
                $position = ['party_document_no' => $index + 1, 'sort_order' => $index];

                foreach ($parts as $part => $pair) {
                    if ($part === 'party_invoice') {
                        $exportBooking->partyInvoices()->create($position + ['invoice_no' => $pair['no'], 'invoice_date' => $pair['date']]);

                        continue;
                    }

                    $exportBooking->documents()->create($position + ['doc_type' => $part, 'doc_no' => $pair['no'], 'doc_date' => $pair['date']]);
                }
            });
    }

    /**
     * The parts of one posted Party Document that hold a value, keyed by part.
     *
     * @param  array<string, mixed>  $partyDocument
     * @return array<string, array{no: ?string, date: mixed}>
     */
    private function partyDocumentParts(array $partyDocument): array
    {
        $parts = [];

        foreach (array_keys(NasFreightsFreightExportBooking::PARTY_DOCUMENT_PARTS) as $part) {
            $pair = (array) ($partyDocument[$part] ?? []);
            $number = trim((string) ($pair['no'] ?? ''));
            $number = $number === '' ? null : $number;
            $date = ($pair['date'] ?? null) ?: null;
            $dateAloneIsEnough = $part !== 'party_invoice';

            if ($number !== null || ($date !== null && $dateAloneIsEnough)) {
                $parts[$part] = ['no' => $number, 'date' => $date];
            }
        }

        return $parts;
    }

    private function saveItems(NasFreightsFreightExportBooking $exportBooking, array $items): void
    {

        foreach ($items as $item) {

            if (empty($item['item_type'])) {
                continue;
            }

            $isContainer = $item['item_type'] === 'container';

            $exportBooking->items()->create([
                'item_type'          => $item['item_type'],
                'container_size'     => $isContainer ? ($item['container_size'] ?? null) : null,
                'container_no'       => $isContainer ? ($item['container_no'] ?? null) : null,
                'seal_no'            => $isContainer ? ($item['seal_no'] ?? null) : null,
                'package_type'       => match ($item['item_type']) {
                    'container' => ($item['package_unit'] ?? null) ?: null,
                    'package'   => ($item['package_type'] ?? null) ?: null,
                    default     => null,
                },
                'package_qty'        => $isContainer && is_numeric($item['package_qty'] ?? '') ? max(1, (int) $item['package_qty']) : null,
                'quantity'           => $isContainer ? 1 : max(1, (int) ($item['quantity'] ?? 1)),
                'gross_weight'       => is_numeric($item['gross_weight'] ?? '') ? $item['gross_weight'] : null,
                'chargeable_weight'  => is_numeric($item['chargeable_weight'] ?? '') ? $item['chargeable_weight'] : null,
                'weight_unit'        => $item['weight_unit'] ?? 'KG',
                'volume_cbm'         => is_numeric($item['volume_cbm'] ?? '') ? $item['volume_cbm'] : null,
                'country_of_origin'  => $item['country_of_origin'] ?? null,
                'is_dangerous_goods' => ! empty($item['is_dangerous_goods']),
                'special_handling'   => $item['special_handling'] ?? null,
            ]);
        }

    }

    /**
     * @param  Collection<int, string>  $numbers  partial job id => new number
     */
    private function renamePartials(Collection $numbers): void
    {
        NasFreightsFreightExportBooking::whereKey($numbers->keys()->all())->get()
            ->each(function (NasFreightsFreightExportBooking $partial) use ($numbers) {
                $before = ['export_booking_no' => $partial->export_booking_no];
                $partial->update(['export_booking_no' => $numbers[$partial->id], 'updated_by' => auth()->id()]);

                $this->logActivity($partial, BookingActivityEnum::UPDATE, $this->activityLogService->difference($before, ['export_booking_no' => $partial->export_booking_no]));
            });
    }

    /**
     * The saved document with its rows, for the activity log.
     *
     * @return array<string, mixed>
     */
    private function activitySnapshot(NasFreightsFreightExportBooking $document): array
    {
        $document = $document->fresh();

        return Arr::except($this->activityLogService->values($document), NasFreightsFreightExportBookingDocument::LEGACY_BOOKING_COLUMNS) + [
            'rows' => $this->activityLogService->lines($document->items()->get(), ['item_type' => '', 'container_size' => '', 'container_no' => '', 'package_type' => '', 'quantity' => 'qty', 'gross_weight' => 'weight']),
        ] + $this->partyDocumentSnapshot($document);
    }

    /**
     * One readable line per Party Document, for example
     * `Party Invoice PI-1 (01-09-2026), Export B/L BL-1, S.B. SB-1 (03-09-2026)`.
     *
     * @return array<string, string>
     */
    private function partyDocumentSnapshot(NasFreightsFreightExportBooking $document): array
    {
        $document->load(['partyInvoices', 'documents']);
        $snapshot = [];

        foreach ($document->partyDocuments() as $index => $parts) {
            $snapshot['party_document_'.($index + 1)] = collect($parts)
                ->map(fn (array $pair, string $part) => $pair['no'] === null && $pair['date'] === null
                    ? null
                    : trim(NasFreightsFreightExportBooking::PARTY_DOCUMENT_PARTS[$part].' '.$pair['no'].($pair['date'] ? ' ('.$pair['date']->format('d-m-Y').')' : '')))
                ->filter()
                ->implode(', ');
        }

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function logActivity(NasFreightsFreightExportBooking $document, BookingActivityEnum $event, array $properties): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_EXPORT_BOOKING,
            description: $event->value.': '.$document->export_booking_no,
            subject: $document,
            additionalProperties: $properties,
            event: $event->name,
        );
    }
}
