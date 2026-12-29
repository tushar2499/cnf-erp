<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\RfqActivityEnum;
use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Http\Controllers\Controller;
use App\Http\Controllers\NasFreights\Concerns\HandlesShipmentForm;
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
use App\Models\NasFreights\NasFreightsOverseasAgent;
use App\Models\NasFreights\NasFreightsPackageType;
use App\Models\NasFreights\NasFreightsRfq;
use App\Models\NasFreights\NasFreightsRfqItem;
use App\Models\NasFreights\NasFreightsRfqRate;
use App\Models\NasFreights\NasFreightsShippingCarrier;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class RfqController extends Controller
{
    use HandlesShipmentForm;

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

    /**
     * The import RFQ form: the RFQ's own header plus the shipment form it shares with a job.
     *
     * @return array<string, mixed>
     */
    private function importFormData(?NasFreightsRfq $rfq): array
    {
        $rates = fn (string $type, string $field): array => session()->hasOldInput()
            ? array_values((array) old($field, []))
            : ($rfq?->rates->where('type', $type)->whereNotNull('company_name')->values()->map->only(['company_name', 'amount'])->all() ?? []);
        $quoteAmount = session()->hasOldInput()
            ? old('quote_amount')
            : $rfq?->rates->where('type', NasFreightsRfqRate::QUOTE)->whereNull('company_name')->first()?->amount;

        return $this->shipmentFormData($rfq) + [
            'rfq'               => $rfq,
            'formBuyRates'      => $rates(NasFreightsRfqRate::BUY, 'buy_rates'),
            'formQuoteRates'    => $rates(NasFreightsRfqRate::QUOTE, 'quote_rates'),
            'formQuoteAmount'   => $quoteAmount,
            'lostReasons'       => NasFreightsRfq::lostReasons(),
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

            $canEdit = $request->user()->hasPermission('freight.rfq.edit');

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
                    '.($canEdit ? $this->statusButton($r) : '').'
                    <button class="btn btn-sm btn-outline-danger py-0 px-1 btn-delete"
                        data-url="'.route('nas-freights.rfqs.destroy', $r->id).'"
                        data-name="'.e($r->rfq_no).'"><i class="fa fa-trash"></i></button>')
                ->filterColumn('customer_name', fn ($q, $k) => $q->whereHas('customer', fn ($s) => $s->where('name', 'like', "%{$k}%")))
                ->rawColumns(['type_badge', 'status_badge', 'action'])
                ->make(true);
        }

        return view('nas-freights.rfqs.index', ['lostReasons' => NasFreightsRfq::lostReasons()]);
    }

    /**
     * The button of a list row that opens the status popup.
     */
    private function statusButton(NasFreightsRfq $rfq): string
    {
        return '<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1 mx-1 btn-status"
            data-url="'.route('nas-freights.rfqs.status-info', $rfq->id).'"
            data-update-url="'.route('nas-freights.rfqs.update-status', $rfq->id).'" data-name="'.e($rfq->rfq_no).'"
            title="Change status" aria-label="Change status of '.e($rfq->rfq_no).'">
            <i class="fa fa-exchange-alt me-1" aria-hidden="true"></i>Status</button>';
    }

    /**
     * The record shown inside the status popup.
     */
    public function statusInfo(EditRfqRequest $request, NasFreightsRfq $rfq)
    {
        $rfq->load(['customer', 'salesperson', 'items', 'otherCosts', 'rates', 'paymentRefs', 'overseasAgent', 'shippingCarrier', 'freightBookings']);

        return view('nas-freights.rfqs._status-info', ['rfq' => $rfq]);
    }

    /**
     * The RFQ number on the form is for view only: the save makes its own, so it moves on
     * when another RFQ is saved first.
     */
    public function create(CreateRfqRequest $request)
    {
        return view('nas-freights.rfqs.create-import', $this->importFormData(null) + ['nextRfqNo' => NasFreightsRfq::generateRfqNo()]);
    }

    public function store(StoreRfqRequest $request)
    {
        $rfq = DB::transaction(function () use ($request) {
            $rfq = NasFreightsRfq::create(array_merge($this->prepareData($request), [
                'rfq_no'     => NasFreightsRfq::generateRfqNo(),
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]));
            $this->saveRows($rfq, $request);

            $this->logActivity($rfq, RfqActivityEnum::CREATE, ['attributes' => $this->activitySnapshot($rfq)]);

            return $rfq;
        });

        return redirect()->route('nas-freights.rfqs.index')
            ->with('success', 'RFQ '.$rfq->rfq_no.' created successfully.');
    }

    public function show(ShowRfqRequest $request, NasFreightsRfq $rfq)
    {
        $rfq->load(['customer', 'salesperson', 'items', 'otherCosts', 'rates', 'overseasAgent', 'shippingCarrier', 'freightBookings']);

        return view('nas-freights.rfqs.show', [
            'rfq'         => $rfq,
            'lostReasons' => NasFreightsRfq::lostReasons(),
        ]);
    }

    public function edit(EditRfqRequest $request, NasFreightsRfq $rfq)
    {
        $rfq->load(['items', 'otherCosts', 'rates', 'overseasAgent', 'shippingCarrier', 'freightBookings']);

        if ($rfq->type === 'import') {
            return view('nas-freights.rfqs.create-import', $this->importFormData($rfq));
        }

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

            $rfq->update($this->prepareData($request, $rfq) + ['updated_by' => auth()->id()]);
            // Rows or lists may be all that changed: the shown "last updated" date must still move.
            $rfq->touch();
            $rfq->items()->delete();
            $rfq->otherCosts()->delete();
            $rfq->paymentRefs()->delete();
            $rfq->rates()->delete();
            $this->saveRows($rfq, $request);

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

        $message = 'Status updated to '.$request->status.'.';

        return $request->expectsJson()
            ? response()->json(['message' => $rfq->rfq_no.': '.$message])
            : back()->with('success', $message);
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

    /**
     * The RFQ columns from the form. An import RFQ also saves the shipment form; an export RFQ
     * keeps its short form. The type of a saved RFQ never changes.
     *
     * @return array<string, mixed>
     */
    private function prepareData(Request $request, ?NasFreightsRfq $existing = null): array
    {
        $status = $request->status ?: 'Draft';
        $type = $existing?->type ?? $request->type;

        $core = [
            'branch_id'   => session('nas_freights_branch_id'),
            'customer_id' => $request->customer_id ?: null,
            'rfq_date'    => $request->rfq_date,
            'valid_until' => $request->valid_until ?: null,
            'type'        => $type,
            'status'      => $status,
            'lost_reason' => $status === 'Lose' ? ($request->lost_reason ?: null) : null,
        ];

        if ($type === 'import') {
            return $core + $this->importHeaderData($request->validated(), $existing);
        }

        return $core + [
            'service_type'          => $request->service_type ?: 'FCL',
            'incoterms'             => $request->incoterms ?: null,
            'currency'              => $request->currency ?: 'BDT',
            'pol'                   => $request->pol ?: null,
            'pod'                   => $request->pod ?: null,
            'commodity_description' => $request->commodity_description ?: null,
            'remarks'               => $request->remarks ?: null,
            'salesperson_id'        => $request->salesperson_id ?: null,
            'overseas_agent_id'     => $request->overseas_agent_id ?: null,
            'shipping_carrier_id'   => $request->shipping_carrier_id ?: null,
        ];
    }

    /**
     * The shipment columns of an import RFQ. Its form has no invoice, origin or mode header
     * inputs, so those saved values are left alone. A changed mode still clears the old mode's.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function importHeaderData(array $input, ?NasFreightsRfq $existing): array
    {
        $data = Arr::except(
            $this->shipmentHeaderData($input, $existing),
            ['customer_invoice_no', 'customer_invoice_date', 'agent_invoice_no', 'country_of_origin'],
        );

        if ($existing && $existing->service_type !== $input['service_type']) {
            return array_merge($data, array_fill_keys(NasFreightsFreightBooking::allModeFields(), null));
        }

        return Arr::except($data, NasFreightsFreightBooking::allModeFields());
    }

    /**
     * The cargo rows and other costs of the saved RFQ: the shipment form's for an import RFQ,
     * the short list for an export RFQ.
     */
    private function saveRows(NasFreightsRfq $rfq, Request $request): void
    {
        if ($rfq->type === 'import') {
            $input = $request->validated();
            $this->saveShipmentItems($rfq, $input['items'] ?? []);
            $this->saveOtherCosts($rfq, $input['other_costs'] ?? []);
            $this->savePaymentRefs($rfq, $input['payment_refs'] ?? []);
            $this->saveRates($rfq, NasFreightsRfqRate::BUY, $input['buy_rates'] ?? []);
            $this->saveRates($rfq, NasFreightsRfqRate::QUOTE, $input['quote_rates'] ?? []);
            // The single Quote Rate: a row without a company.
            $this->saveRates($rfq, NasFreightsRfqRate::QUOTE, [['amount' => $input['quote_amount'] ?? null]]);

            return;
        }

        $this->saveExportItems($rfq, $request->input('items', []));
    }

    /**
     * A row without an amount is a blank row and is not kept.
     *
     * @param  array<int, array<string, mixed>>  $rates
     */
    private function saveRates(NasFreightsRfq $rfq, string $type, array $rates): void
    {
        foreach ($rates as $rate) {
            if (isset($rate['amount'])) {
                $rfq->rates()->create([
                    'type'         => $type,
                    'company_name' => $rate['company_name'] ?? null,
                    'amount'       => $rate['amount'],
                ]);
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function saveExportItems(NasFreightsRfq $rfq, array $items): void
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

    private function activitySnapshot(NasFreightsRfq $document): array
    {
        $document = $document->fresh();

        return $this->activityLogService->values($document) + [
            'rows' => $this->activityLogService->lines($document->items()->get(), ['item_type' => '', 'container_size' => '', 'package_type' => '', 'commodity' => '', 'quantity' => 'qty', 'gross_weight' => 'weight']),
        ] + array_filter([
            'other_costs' => $this->activityLogService->lines($document->otherCosts()->get(), ['description' => '', 'amount_bdt' => '']),
            'rates'       => $this->activityLogService->lines($document->rates()->get(), ['type' => '', 'company_name' => '', 'amount' => '']),
        ]);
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
