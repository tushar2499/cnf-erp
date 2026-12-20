<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\RfqActivityEnum;
use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\NasFreights\Rfq\ConvertRfqRequest;
use App\Http\Requests\NasFreights\Rfq\CreateRfqRequest;
use App\Http\Requests\NasFreights\Rfq\DestroyRfqRequest;
use App\Http\Requests\NasFreights\Rfq\EditRfqRequest;
use App\Http\Requests\NasFreights\Rfq\IndexRfqRequest;
use App\Http\Requests\NasFreights\Rfq\ShowRfqRequest;
use App\Http\Requests\NasFreights\Rfq\StoreRfqRequest;
use App\Http\Requests\NasFreights\Rfq\UpdateRfqRequest;
use App\Http\Requests\NasFreights\Rfq\UpdateStatusRfqRequest;
use App\Models\Employee;
use App\Models\NasFreights\NasFreightsContainerType;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\NasFreights\NasFreightsFreightBooking;
use App\Models\NasFreights\NasFreightsFreightBookingItem;
use App\Models\NasFreights\NasFreightsOverseasAgent;
use App\Models\NasFreights\NasFreightsPackageType;
use App\Models\NasFreights\NasFreightsRfq;
use App\Models\NasFreights\NasFreightsRfqItem;
use App\Models\NasFreights\NasFreightsShippingCarrier;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class RfqController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    private function formData(): array
    {
        return [
            'types'             => NasFreightsRfq::types(),
            'serviceTypes'      => NasFreightsRfq::serviceTypes(),
            'statuses'          => NasFreightsRfq::statuses(),
            'incoterms'         => NasFreightsRfq::incoterms(),
            'currencies'        => NasFreightsRfq::currencies(),
            'lostReasons'       => NasFreightsRfq::lostReasons(),
            'containerSizes'    => NasFreightsContainerType::active()->pluck('name'),
            'packageTypes'      => NasFreightsPackageType::active()->pluck('name'),
            'weightUnits'       => NasFreightsRfqItem::weightUnits(),
            'today'             => now()->format('Y-m-d'),
            'defaultValidUntil' => now()->addDays(30)->format('Y-m-d'),
        ];
    }

    public function index(IndexRfqRequest $request)
    {
        if ($request->ajax()) {
            $fromDate = $request->input('from_date');
            $toDate = $request->input('to_date');

            $query = NasFreightsRfq::with(['customer'])
                ->where('branch_id', session('nas_freights_branch_id'))
                ->when($request->status_filter, fn ($q, $s) => $q->where('status', $s))
                ->when($fromDate, fn ($q) => $q->whereDate('rfq_date', '>=', $fromDate))
                ->when($toDate, fn ($q) => $q->whereDate('rfq_date', '<=', $toDate))
                ->latest();

            return DataTables::of($query)
                ->addIndexColumn()
                ->editColumn('rfq_date', fn ($r) => $r->rfq_date?->format('d M Y') ?? '—')
                ->editColumn('valid_until', fn ($r) => $r->valid_until?->format('d M Y') ?? '—')
                ->addColumn('customer_name', fn ($r) => $r->customer?->name ?? '—')
                ->addColumn('type_badge', fn ($r) => $r->type === 'import'
                    ? '<span class="badge bg-info text-dark">Import</span>'
                    : '<span class="badge bg-warning text-dark">Export</span>')
                ->addColumn('route', fn ($r) => ($r->pol ?? '—').' → '.($r->pod ?? '—'))
                ->addColumn('status_badge', fn ($r) => match ($r->status) {
                    'Pending' => '<span class="badge bg-warning text-dark">Pending</span>',
                    'Win'     => '<span class="badge bg-success">Win</span>',
                    'Lose'    => '<span class="badge bg-danger">Lose</span>',
                    default   => '<span class="badge bg-secondary">Draft</span>',
                })
                ->addColumn('action', fn ($r) => '
                    <a href="'.route('nas-freights.rfqs.show', $r->id).'" class="btn btn-sm btn-outline-info py-0 px-1" title="View"><i class="fa fa-eye"></i></a>
                    <a href="'.route('nas-freights.rfqs.edit', $r->id).'" class="btn btn-sm btn-outline-primary py-0 px-1" title="Edit"><i class="fa fa-edit"></i></a>
                    <button class="btn btn-sm btn-outline-danger py-0 px-1 btn-delete"
                        data-url="'.route('nas-freights.rfqs.destroy', $r->id).'"
                        data-name="'.e($r->rfq_no).'"><i class="fa fa-trash"></i></button>')
                ->filterColumn('customer_name', fn ($q, $k) => $q->whereHas('customer', fn ($s) => $s->where('name', 'like', "%{$k}%")))
                ->rawColumns(['type_badge', 'status_badge', 'action'])
                ->make(true);
        }

        return view('nas-freights.rfqs.index');
    }

    public function create(CreateRfqRequest $request)
    {
        return view('nas-freights.rfqs.create', array_merge($this->formData(), [
            'rfq'           => null,
            'existingItems' => [],
        ]));
    }

    public function store(StoreRfqRequest $request)
    {

        DB::transaction(function () use ($request) {
            $rfq = NasFreightsRfq::create(array_merge($this->prepareData($request), [
                'rfq_no'     => NasFreightsRfq::generateRfqNo(),
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]));
            $this->saveItems($rfq, $request->input('items', []));

            $this->logActivity($rfq, RfqActivityEnum::CREATE, ['attributes' => $this->activitySnapshot($rfq)]);
        });

        return redirect()->route('nas-freights.rfqs.index')
            ->with('success', 'RFQ created successfully.');
    }

    public function show(ShowRfqRequest $request, NasFreightsRfq $rfq)
    {
        $rfq->load(['customer', 'salesperson', 'convertedFreightBooking', 'items', 'overseasAgent', 'shippingCarrier']);

        return view('nas-freights.rfqs.show', [
            'rfq'         => $rfq,
            'lostReasons' => NasFreightsRfq::lostReasons(),
        ]);
    }

    public function edit(EditRfqRequest $request, NasFreightsRfq $rfq)
    {
        $rfq->load(['items', 'overseasAgent', 'shippingCarrier']);
        $existingItems = $rfq->items->map(fn ($i) => [
            'item_type'          => $i->item_type,
            'container_size'     => $i->container_size,
            'package_type'       => $i->package_type,
            'hs_code'            => $i->hs_code,
            'commodity'          => $i->commodity,
            'quantity'           => $i->quantity,
            'gross_weight'       => $i->gross_weight,
            'weight_unit'        => $i->weight_unit,
            'volume_cbm'         => $i->volume_cbm,
            'country_of_origin'  => $i->country_of_origin,
            'is_dangerous_goods' => $i->is_dangerous_goods ? '1' : '0',
            'special_handling'   => $i->special_handling,
        ])->values();

        return view('nas-freights.rfqs.create', array_merge($this->formData(), [
            'rfq'           => $rfq,
            'existingItems' => $existingItems,
        ]));
    }

    public function update(UpdateRfqRequest $request, NasFreightsRfq $rfq)
    {

        DB::transaction(function () use ($request, $rfq) {
            $before = $this->activitySnapshot($rfq);

            $rfq->update($this->prepareData($request) + ['updated_by' => auth()->id()]);
            // Rows or lists may be all that changed: the shown "last updated" date must still move.
            $rfq->touch();
            $rfq->items()->delete();
            $this->saveItems($rfq, $request->input('items', []));

            $this->logActivity($rfq, RfqActivityEnum::UPDATE, $this->activityLogService->difference($before, $this->activitySnapshot($rfq)));
        });

        return redirect()->route('nas-freights.rfqs.index')
            ->with('success', 'RFQ '.$rfq->rfq_no.' updated successfully.');
    }

    public function updateStatus(UpdateStatusRfqRequest $request, NasFreightsRfq $rfq)
    {

        $original = $rfq->getRawOriginal();

        $rfq->update([
            'status'      => $request->status,
            'lost_reason' => $request->status === 'Lose' ? $request->lost_reason : null,
            'updated_by'  => auth()->id(),
        ]);

        $this->logActivity($rfq, RfqActivityEnum::STATUS_CHANGE, $this->activityLogService->changes($rfq, $original));

        return back()->with('success', 'Status updated to '.$request->status.'.');
    }

    public function convertToFreightBooking(ConvertRfqRequest $request, NasFreightsRfq $rfq)
    {
        if ($rfq->status !== 'Win') {
            return back()->with('error', 'Only Win RFQs can be converted to a freight import booking.');
        }

        if ($rfq->type !== 'import') {
            return back()->with('error', 'Only import RFQs can be converted to a freight import booking. Use export conversion for export RFQs.');
        }

        if ($rfq->converted_freight_booking_id) {
            return redirect()->route('nas-freights.freight-import-bookings.show', $rfq->converted_freight_booking_id)
                ->with('info', 'This RFQ was already converted to '.$rfq->convertedFreightBooking?->freight_booking_no.'.');
        }

        $rfq->load(['customer', 'salesperson', 'items']);

        [$shipmentMode, $cargoServiceType] = NasFreightsFreightBooking::fromRfqServiceType($rfq->service_type);
        $countries = $rfq->items->pluck('country_of_origin')
            ->map(fn ($country) => trim((string) $country))
            ->filter()
            ->unique()
            ->implode(', ');

        $freightBooking = DB::transaction(function () use ($rfq, $shipmentMode, $cargoServiceType, $countries) {
            $freightBooking = NasFreightsFreightBooking::create([
                'freight_booking_no'    => NasFreightsFreightBooking::generateFreightBookingNo(),
                'branch_id'             => $rfq->branch_id,
                'rfq_id'                => $rfq->id,
                'rfq_no'                => $rfq->rfq_no,
                'customer_id'           => $rfq->customer_id,
                'salesperson_id'        => $rfq->salesperson_id,
                'overseas_agent_id'     => $rfq->overseas_agent_id,
                'shipping_carrier_id'   => $rfq->shipping_carrier_id,
                'booking_date'          => now()->toDateString(),
                'service_type'          => $shipmentMode,
                'cargo_service_type'    => $cargoServiceType,
                'incoterms'             => $rfq->incoterms,
                'currency'              => $rfq->currency ?: 'BDT',
                'exchange_rate'         => ($rfq->currency ?: 'BDT') === 'BDT' ? 1 : null,
                'country_of_origin'     => Str::limit($countries, 255, '') ?: null,
                'pol'                   => $rfq->pol,
                'pod'                   => $rfq->pod,
                'place_of_receipt'      => $rfq->place_of_receipt,
                'place_of_delivery'     => $rfq->place_of_delivery,
                'commodity_description' => $rfq->commodity_description,
                'hs_codes'              => $rfq->items->pluck('hs_code')
                    ->map(fn ($code) => trim((string) $code))
                    ->filter()
                    ->unique()
                    ->values()
                    ->all() ?: null,
                'remarks'               => $rfq->remarks,
                'status'                => 'Draft',
                'created_by'            => auth()->id(),
                'updated_by'            => auth()->id(),
            ]);

            foreach ($rfq->items as $item) {
                // Air cargo is always packages, but an RFQ row starts as a container.
                $itemType = $shipmentMode === 'Air' ? 'package' : $item->item_type;

                NasFreightsFreightBookingItem::create([
                    'freight_booking_id' => $freightBooking->id,
                    'item_type'          => $itemType,
                    'container_size'     => $itemType === 'container' ? $item->container_size : null,
                    'package_type'       => $item->package_type,
                    'quantity'           => $item->quantity,
                    'gross_weight'       => $item->gross_weight,
                    'weight_unit'        => $item->weight_unit,
                    'volume_cbm'         => $item->volume_cbm,
                    'is_dangerous_goods' => $item->is_dangerous_goods,
                    'special_handling'   => $item->special_handling,
                ]);
            }

            $rfq->update(['converted_freight_booking_id' => $freightBooking->id, 'updated_by' => auth()->id()]);

            $this->logActivity($rfq, RfqActivityEnum::CONVERT, ['attributes' => ['freight_booking' => $freightBooking->freight_booking_no]]);

            return $freightBooking;
        });

        return redirect()->route('nas-freights.freight-import-bookings.show', $freightBooking->id)
            ->with('success', 'Freight Import Booking/Job '.$freightBooking->freight_booking_no.' created from RFQ '.$rfq->rfq_no.'.');
    }

    public function destroy(DestroyRfqRequest $request, NasFreightsRfq $rfq)
    {
        DB::transaction(function () use ($rfq) {
            $this->logActivity($rfq, RfqActivityEnum::DELETE, ['old' => $this->activitySnapshot($rfq)]);

            $rfq->delete();
        });

        return response()->json(['message' => 'RFQ '.$rfq->rfq_no.' deleted.']);
    }

    public function searchOverseasAgents(Request $request)
    {
        $q = $request->get('q', '');
        $results = NasFreightsOverseasAgent::where('is_active', true)
            ->where(fn ($query) => $query->where('name', 'like', '%'.$q.'%')
                ->orWhere('agent_code', 'like', '%'.$q.'%')
                ->orWhere('country', 'like', '%'.$q.'%'))
            ->limit(20)
            ->get(['id', 'agent_code', 'name', 'country', 'city'])
            ->map(fn ($a) => [
                'id'   => $a->id,
                'text' => $a->agent_code.' — '.$a->name.' ('.$a->country.')',
            ]);

        return response()->json($results);
    }

    public function searchShippingCarriers(Request $request)
    {
        $q = $request->get('q', '');
        $results = NasFreightsShippingCarrier::where('is_active', true)
            ->where(fn ($query) => $query->where('name', 'like', '%'.$q.'%')
                ->orWhere('carrier_code', 'like', '%'.$q.'%')
                ->orWhere('scac_code', 'like', '%'.$q.'%'))
            ->limit(20)
            ->get(['id', 'carrier_code', 'name', 'scac_code'])
            ->map(fn ($c) => [
                'id'   => $c->id,
                'text' => $c->carrier_code.' — '.$c->name.($c->scac_code ? ' ('.$c->scac_code.')' : ''),
            ]);

        return response()->json($results);
    }

    public function searchCustomers(Request $request)
    {
        $q = $request->get('q', '');
        // The picker follows the Type field of the RFQ form.
        $type = $request->get('type') === 'export' ? CustomerBusinessTypeEnum::EXPORT : CustomerBusinessTypeEnum::IMPORT;
        $results = NasFreightsCustomer::forBusiness($type)
            ->where(fn ($query) => $query->where('name', 'like', '%'.$q.'%')->orWhere('customer_id', 'like', '%'.$q.'%'))
            ->limit(20)
            ->select(['id', 'name', 'customer_id', 'address'])
            ->get()
            ->map(fn ($c) => [
                'id'      => $c->id,
                'text'    => $c->customer_id.' — '.$c->name,
                'name'    => $c->name,
                'address' => $c->address,
            ]);

        return response()->json($results);
    }

    public function searchEmployees(Request $request)
    {
        $q = $request->get('q', '');
        $results = Employee::where('name', 'like', '%'.$q.'%')
            ->where('is_active', true)
            ->limit(20)
            ->select(['id', 'name', 'code'])
            ->get()
            ->map(fn ($e) => ['id' => $e->id, 'text' => $e->name]);

        return response()->json($results);
    }

    private function prepareData(Request $request): array
    {
        $status = $request->status ?: 'Draft';

        return [
            'branch_id'             => session('nas_freights_branch_id'),
            'customer_id'           => $request->customer_id ?: null,
            'rfq_date'              => $request->rfq_date,
            'valid_until'           => $request->valid_until ?: null,
            'type'                  => $request->type,
            'service_type'          => $request->service_type ?: 'FCL',
            'incoterms'             => $request->incoterms ?: null,
            'currency'              => $request->currency ?: 'BDT',
            'pol'                   => $request->pol ?: null,
            'pod'                   => $request->pod ?: null,
            'place_of_receipt'      => $request->place_of_receipt ?: null,
            'place_of_delivery'     => $request->place_of_delivery ?: null,
            'commodity_description' => $request->commodity_description ?: null,
            'remarks'               => $request->remarks ?: null,
            'salesperson_id'        => $request->salesperson_id ?: null,
            'overseas_agent_id'     => $request->overseas_agent_id ?: null,
            'shipping_carrier_id'   => $request->shipping_carrier_id ?: null,
            'status'                => $status,
            'lost_reason'           => $status === 'Lose' ? ($request->lost_reason ?: null) : null,
        ];
    }

    private function saveItems(NasFreightsRfq $rfq, array $items): void
    {
        foreach ($items as $item) {
            if (empty($item['item_type'])) {
                continue;
            }

            $rfq->items()->create([
                'item_type'          => $item['item_type'],
                'container_size'     => $item['item_type'] === 'container' ? ($item['container_size'] ?? null) : null,
                'package_type'       => $item['item_type'] === 'package' ? ($item['package_type'] ?? null) : null,
                'hs_code'            => $item['hs_code'] ?? null,
                'commodity'          => $item['commodity'] ?? null,
                'quantity'           => max(1, (int) ($item['quantity'] ?? 1)),
                'gross_weight'       => is_numeric($item['gross_weight'] ?? '') ? $item['gross_weight'] : null,
                'weight_unit'        => $item['weight_unit'] ?? 'KG',
                'volume_cbm'         => is_numeric($item['volume_cbm'] ?? '') ? $item['volume_cbm'] : null,
                'country_of_origin'  => $item['country_of_origin'] ?? null,
                'is_dangerous_goods' => ! empty($item['is_dangerous_goods']),
                'special_handling'   => $item['special_handling'] ?? null,
            ]);
        }
    }

    /**
     * The saved document with its rows, for the activity log.
     *
     * @return array<string, mixed>
     */
    private function activitySnapshot(NasFreightsRfq $document): array
    {
        $document = $document->fresh();

        return $this->activityLogService->values($document) + [
            'rows' => $this->activityLogService->lines($document->items()->get(), ['item_type' => '', 'container_size' => '', 'package_type' => '', 'commodity' => '', 'quantity' => 'qty', 'gross_weight' => 'weight']),
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function logActivity(NasFreightsRfq $document, RfqActivityEnum $event, array $properties): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_RFQ,
            description: $event->value.': '.$document->rfq_no,
            subject: $document,
            additionalProperties: $properties,
            event: $event->name,
        );
    }
}
