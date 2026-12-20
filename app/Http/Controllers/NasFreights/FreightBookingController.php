<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\BookingActivityEnum;
use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\NasFreights\FreightImportBooking\CreateFreightImportBookingRequest;
use App\Http\Requests\NasFreights\FreightImportBooking\DestroyFreightImportBookingRequest;
use App\Http\Requests\NasFreights\FreightImportBooking\EditFreightImportBookingRequest;
use App\Http\Requests\NasFreights\FreightImportBooking\IndexFreightImportBookingRequest;
use App\Http\Requests\NasFreights\FreightImportBooking\ShowFreightImportBookingRequest;
use App\Http\Requests\NasFreights\FreightImportBooking\StoreFreightImportBookingRequest;
use App\Http\Requests\NasFreights\FreightImportBooking\UpdateFreightImportBookingRequest;
use App\Models\Employee;
use App\Models\NasFreights\NasFreightsContainerType;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\NasFreights\NasFreightsFreightBooking;
use App\Models\NasFreights\NasFreightsOverseasAgent;
use App\Models\NasFreights\NasFreightsPackageType;
use App\Models\NasFreights\NasFreightsShippingCarrier;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class FreightBookingController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    /**
     * Everything the create and edit form shows. After a validation error the submitted values
     * win over the saved ones, so nothing typed is lost.
     *
     * @return array<string, mixed>
     */
    private function formData(?NasFreightsFreightBooking $freightBooking): array
    {
        $submitted = session()->hasOldInput();
        $selected = fn (string $field): mixed => $submitted ? old($field) : $freightBooking?->{$field};
        $find = fn (string $model, mixed $id) => is_numeric($id) ? $model::find($id) : null;
        $mode = old('service_type', $freightBooking?->service_type);
        $activeMode = in_array($mode, NasFreightsFreightBooking::shipmentModes(), true) ? $mode : 'Sea';
        $modes = collect(NasFreightsFreightBooking::shipmentModes());

        return [
            'freightBooking'      => $freightBooking,
            'activeMode'          => $activeMode,
            // Saved as Handling or Other, which have no tab: its values are offered on every tab.
            'isRetiredMode'       => $freightBooking !== null && ! $modes->contains($freightBooking->service_type),
            'etdLabels'           => $modes->mapWithKeys(fn (string $m) => [$m => NasFreightsFreightBooking::etdLabel($m)]),
            'cargoServiceTypes'   => NasFreightsFreightBooking::cargoServiceTypes(),
            'customerGroups'      => NasFreightsCustomer::customerGroups(),
            'moveTypes'           => NasFreightsFreightBooking::moveTypes(),
            'statuses'            => NasFreightsFreightBooking::statuses(),
            'incoterms'           => NasFreightsFreightBooking::incoterms(),
            'currencies'          => NasFreightsFreightBooking::currencies(),
            'weightUnits'         => NasFreightsFreightBooking::weightUnits(),
            'containerSizes'      => NasFreightsContainerType::active()->pluck('name'),
            'packageTypes'        => NasFreightsPackageType::active()->pluck('name'),
            'today'               => now()->format('Y-m-d'),
            'selectedCustomer'    => $find(NasFreightsCustomer::class, $selected('customer_id')),
            'selectedSalesperson' => $find(Employee::class, $selected('salesperson_id')),
            'selectedAgent'       => $find(NasFreightsOverseasAgent::class, $selected('overseas_agent_id')),
            'selectedCarrier'     => $find(NasFreightsShippingCarrier::class, $selected('shipping_carrier_id')),
            'formHsCodes'         => array_values((array) old('hs_codes', $freightBooking?->hs_codes ?? [])),
            'formRows'            => $submitted ? array_values((array) old('items', [])) : $this->itemRows($freightBooking),
            'formOtherCosts'      => $submitted
                ? array_values((array) old('other_costs', []))
                : ($freightBooking?->otherCosts->map->only(['description', 'amount_bdt'])->all() ?? []),
        ];
    }

    /**
     * The saved cargo rows under the form's input names.
     *
     * @return list<array<string, mixed>>
     */
    private function itemRows(?NasFreightsFreightBooking $freightBooking): array
    {
        if (! $freightBooking) {
            return [];
        }

        $isAir = $freightBooking->service_type === 'Air';

        return $freightBooking->items->map(fn ($i) => [
            'item_type'          => $i->item_type,
            'container_size'     => $i->container_size,
            'vehicle_size'       => $i->vehicle_size,
            'container_no'       => $i->container_no,
            'seal_no'            => $i->seal_no,
            'package_type'       => $isAir || $i->item_type === 'package' ? $i->package_type : null,
            'package_qty'        => $i->item_type === 'container' ? $i->package_qty : null,
            'package_unit'       => $i->item_type === 'container' ? $i->package_type : null,
            'quantity'           => $i->quantity,
            'net_weight'         => $i->net_weight,
            'gross_weight'       => $i->gross_weight,
            'chargeable_weight'  => $i->chargeable_weight,
            'weight_unit'        => $i->weight_unit,
            'volume_cbm'         => $i->volume_cbm,
            'is_dangerous_goods' => $i->is_dangerous_goods ? '1' : '0',
            'special_handling'   => $i->special_handling,
        ])->values()->all();
    }

    public function index(IndexFreightImportBookingRequest $request)
    {
        if ($request->ajax()) {
            $fromDate = $request->input('from_date');
            $toDate = $request->input('to_date');

            $query = NasFreightsFreightBooking::with(['customer', 'shippingCarrier'])
                ->where('branch_id', session('nas_freights_branch_id'))
                ->when($request->status_filter, fn ($q, $s) => $q->where('status', $s))
                ->when($fromDate, fn ($q) => $q->whereDate('booking_date', '>=', $fromDate))
                ->when($toDate, fn ($q) => $q->whereDate('booking_date', '<=', $toDate))
                ->latest();

            return DataTables::of($query)
                ->addIndexColumn()
                ->editColumn('booking_date', fn ($r) => $r->booking_date?->format('d M Y') ?? '—')
                ->editColumn('service_type', fn ($r) => implode(' · ', array_filter([$r->service_type, $r->cargo_service_type])))
                ->addColumn('customer_name', fn ($r) => $r->customer?->name ?? '—')
                ->addColumn('igm_no', fn ($r) => $r->igm_no ?? '—')
                ->addColumn('route', fn ($r) => ($r->pol ?? '—').' → '.($r->pod ?? '—'))
                ->addColumn('carrier', fn ($r) => $r->shippingCarrier?->name ?? '—')
                ->addColumn('status_badge', fn ($r) => match ($r->status) {
                    'Confirmed'   => '<span class="badge bg-success">Confirmed</span>',
                    'In-Transit'  => '<span class="badge bg-info text-dark">In-Transit</span>',
                    'Delivered'   => '<span class="badge bg-primary">Delivered</span>',
                    'Cancelled'   => '<span class="badge bg-danger">Cancelled</span>',
                    default       => '<span class="badge bg-secondary">Draft</span>',
                })
                ->addColumn('action', fn ($r) => '
                    <a href="'.route('nas-freights.freight-import-bookings.show', $r->id).'" class="btn btn-sm btn-outline-info py-0 px-1" title="View"><i class="fa fa-eye"></i></a>
                    <a href="'.route('nas-freights.freight-import-bookings.edit', $r->id).'" class="btn btn-sm btn-outline-primary py-0 px-1" title="Edit"><i class="fa fa-edit"></i></a>
                    <button class="btn btn-sm btn-outline-danger py-0 px-1 btn-delete"
                        data-url="'.route('nas-freights.freight-import-bookings.destroy', $r->id).'"
                        data-name="'.e($r->freight_booking_no).'"><i class="fa fa-trash"></i></button>')
                ->filterColumn('customer_name', fn ($q, $k) => $q->whereHas('customer', fn ($s) => $s->where('name', 'like', "%{$k}%")))
                ->filterColumn('service_type', fn ($q, $k) => $q->where(fn ($s) => $s->where('service_type', 'like', "%{$k}%")->orWhere('cargo_service_type', 'like', "%{$k}%")))
                ->filterColumn('igm_no', fn ($q, $k) => $q->where('igm_no', 'like', "%{$k}%"))
                ->rawColumns(['status_badge', 'action'])
                ->make(true);
        }

        return view('nas-freights.freight-import-bookings.index');
    }

    public function create(CreateFreightImportBookingRequest $request)
    {
        return view('nas-freights.freight-import-bookings.create', $this->formData(null));
    }

    public function store(StoreFreightImportBookingRequest $request)
    {
        $input = $request->validated();

        DB::transaction(function () use ($input) {
            $freightBooking = NasFreightsFreightBooking::create(array_merge($this->prepareData($input), [
                'freight_booking_no' => NasFreightsFreightBooking::generateFreightBookingNo(),
                'branch_id'          => session('nas_freights_branch_id'),
                'created_by'         => auth()->id(),
                'updated_by'         => auth()->id(),
            ]));
            $this->saveItems($freightBooking, $input['items'] ?? []);
            $this->saveOtherCosts($freightBooking, $input['other_costs'] ?? []);

            $this->logActivity($freightBooking, BookingActivityEnum::CREATE, ['attributes' => $this->activitySnapshot($freightBooking)]);
        });

        return redirect()->route('nas-freights.freight-import-bookings.index')
            ->with('success', 'Freight Import Booking/Job created successfully.');
    }

    public function show(ShowFreightImportBookingRequest $request, NasFreightsFreightBooking $freightBooking)
    {
        $this->ensureInActiveBranch($freightBooking);

        $freightBooking->load(['customer', 'salesperson', 'overseasAgent', 'shippingCarrier', 'rfq', 'items', 'otherCosts']);

        return view('nas-freights.freight-import-bookings.show', compact('freightBooking'));
    }

    public function edit(EditFreightImportBookingRequest $request, NasFreightsFreightBooking $freightBooking)
    {
        $this->ensureInActiveBranch($freightBooking);

        $freightBooking->load(['items', 'otherCosts']);

        return view('nas-freights.freight-import-bookings.create', $this->formData($freightBooking));
    }

    public function update(UpdateFreightImportBookingRequest $request, NasFreightsFreightBooking $freightBooking)
    {
        $this->ensureInActiveBranch($freightBooking);

        $input = $request->validated();

        DB::transaction(function () use ($input, $freightBooking) {
            $before = $this->activitySnapshot($freightBooking);

            $freightBooking->update($this->prepareData($input, $freightBooking) + ['updated_by' => auth()->id()]);
            // Rows or lists may be all that changed: the shown "last updated" date must still move.
            $freightBooking->touch();
            $freightBooking->items()->delete();
            $this->saveItems($freightBooking, $input['items'] ?? []);
            $freightBooking->otherCosts()->delete();
            $this->saveOtherCosts($freightBooking, $input['other_costs'] ?? []);

            $this->logActivity($freightBooking, BookingActivityEnum::UPDATE, $this->activityLogService->difference($before, $this->activitySnapshot($freightBooking)));
        });

        return back()->with('success', 'Freight Import Booking/Job '.$freightBooking->freight_booking_no.' updated.');
    }

    public function destroy(DestroyFreightImportBookingRequest $request, NasFreightsFreightBooking $freightBooking)
    {
        $this->ensureInActiveBranch($freightBooking);

        DB::transaction(function () use ($freightBooking) {
            $this->logActivity($freightBooking, BookingActivityEnum::DELETE, ['old' => $this->activitySnapshot($freightBooking)]);

            $freightBooking->delete();
        });

        return response()->json(['message' => 'Freight Import Booking/Job '.$freightBooking->freight_booking_no.' deleted.']);
    }

    public function searchCustomers(Request $request)
    {
        $q = $request->get('q', '');

        return response()->json(
            NasFreightsCustomer::forBusiness(CustomerBusinessTypeEnum::IMPORT)
                ->where(fn ($query) => $query->where('name', 'like', '%'.$q.'%')->orWhere('customer_id', 'like', '%'.$q.'%'))
                ->limit(20)
                ->select(['id', 'name', 'customer_id', 'address'])
                ->get()
                ->map(fn ($c) => ['id' => $c->id, 'text' => $c->customer_id.' — '.$c->name, 'name' => $c->name, 'address' => $c->address])
        );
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

    private function ensureInActiveBranch(NasFreightsFreightBooking $freightBooking): void
    {
        abort_unless((int) $freightBooking->branch_id === (int) session('nas_freights_branch_id'), 404);
    }

    /**
     * The booking columns from the validated form. A tab's header columns are written for the
     * chosen mode only: the others are left as stored, and cleared when the mode changes.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function prepareData(array $input, ?NasFreightsFreightBooking $existing = null): array
    {
        $mode = $input['service_type'];

        $data = [
            'customer_id'  => $input['customer_id'],
            'booking_date' => $input['booking_date'],
            'service_type' => $mode,
            'status'       => ($input['status'] ?? null) ?: 'Draft',
            'hs_codes'     => $this->normalizeHsCodes($input['hs_codes'] ?? []),
        ];

        $commonFields = [
            'cargo_service_type', 'salesperson_id', 'overseas_agent_id', 'incoterms', 'pol', 'pod', 'etd', 'eta',
            'rfq_tender_no', 'lc_no', 'tt_no', 'cad_no', 'customer_invoice_no', 'customer_invoice_date',
            'agent_invoice_no', 'country_of_origin', 'commodity_description', 'remarks',
        ];

        foreach ($commonFields as $field) {
            $data[$field] = $input[$field] ?? null;
        }

        $modeFields = NasFreightsFreightBooking::modeFieldLabels($mode);
        // A booking saved as Handling or Other keeps what it holds when it is given a real mode.
        $modeChanged = ! $existing || ($existing->service_type !== $mode
            && in_array($existing->service_type, NasFreightsFreightBooking::shipmentModes(), true));

        foreach (NasFreightsFreightBooking::allModeFields() as $field) {
            if (isset($modeFields[$field])) {
                $data[$field] = $input[$field] ?? null;
            } elseif ($modeChanged) {
                $data[$field] = null;
            }
        }

        return $data + $this->financialData($input);
    }

    /**
     * Every BDT value is worked out here; what the page shows while typing is only a preview.
     * A BDT booking has rate 1.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function financialData(array $input): array
    {
        $currency = ($input['currency'] ?? null) ?: 'BDT';
        $isLocal = $currency === 'BDT';
        $rate = $isLocal ? 1 : ($input['exchange_rate'] ?? null);
        $buy = $input['buy_amount'] ?? null;
        $sell = $input['sell_amount'] ?? null;
        $commission = $input['commission_amount'] ?? null;
        $commissionRate = match (true) {
            $commission === null => null,
            $isLocal             => 1,
            default              => $input['commission_exchange_rate'] ?? $rate,
        };
        $toBdt = fn (mixed $amount, mixed $amountRate): ?float => $amount === null || $amountRate === null
            ? null
            : round((float) $amount * (float) $amountRate, 2);

        return [
            'currency'                 => $currency,
            'exchange_rate'            => $rate,
            'buy_amount'               => $buy,
            'buy_bdt_amount'           => $toBdt($buy, $rate),
            'sell_amount'              => $sell,
            'sell_bdt_amount'          => $toBdt($sell, $rate),
            'commission_amount'        => $commission,
            'commission_exchange_rate' => $commissionRate,
            'commission_bdt_amount'    => $toBdt($commission, $commissionRate),
            'do_charge_bdt'            => $input['do_charge_bdt'] ?? null,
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
     * A row keeps only what its mode's tab shows. Air cargo is always packages.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function saveItems(NasFreightsFreightBooking $freightBooking, array $items): void
    {
        $columns = NasFreightsFreightBooking::cargoColumns($freightBooking->service_type);
        $isAir = $freightBooking->service_type === 'Air';

        foreach ($items as $item) {
            if (empty($item['item_type'])) {
                continue;
            }

            $itemType = $isAir ? 'package' : $item['item_type'];
            $isContainer = $itemType === 'container';
            $number = fn (string $field): mixed => is_numeric($item[$field] ?? null) ? $item[$field] : null;
            $shown = fn (string $column, mixed $value): mixed => isset($columns[$column]) ? $value : null;

            $freightBooking->items()->create([
                'item_type'          => $itemType,
                'quantity'           => max(1, (int) ($item['quantity'] ?? 1)),
                'container_size'     => $isContainer ? ($item['container_size'] ?? null) : null,
                'package_type'       => ($isContainer ? ($item['package_unit'] ?? null) : ($item['package_type'] ?? null)) ?: null,
                'package_qty'        => $isContainer && is_numeric($item['package_qty'] ?? null) ? max(1, (int) $item['package_qty']) : null,
                'container_no'       => $isContainer ? $shown('container_no', $item['container_no'] ?? null) : null,
                'seal_no'            => $isContainer ? $shown('seal_no', $item['seal_no'] ?? null) : null,
                'vehicle_size'       => $shown('vehicle_size', $item['vehicle_size'] ?? null),
                'net_weight'         => $number('net_weight'),
                'gross_weight'       => $number('gross_weight'),
                'chargeable_weight'  => $shown('chargeable_weight', $number('chargeable_weight')),
                'weight_unit'        => ($item['weight_unit'] ?? null) ?: 'KG',
                'volume_cbm'         => $number('volume_cbm'),
                'is_dangerous_goods' => ! empty($item['is_dangerous_goods']),
                'special_handling'   => $item['special_handling'] ?? null,
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $costs
     */
    private function saveOtherCosts(NasFreightsFreightBooking $freightBooking, array $costs): void
    {
        foreach ($costs as $cost) {
            if (isset($cost['description'], $cost['amount_bdt'])) {
                $freightBooking->otherCosts()->create([
                    'description' => $cost['description'],
                    'amount_bdt'  => $cost['amount_bdt'],
                ]);
            }
        }
    }

    /**
     * The saved document with its rows, for the activity log.
     *
     * @return array<string, mixed>
     */
    private function activitySnapshot(NasFreightsFreightBooking $document): array
    {
        $document = $document->fresh();

        return $this->activityLogService->values($document)
            + ['rows' => $this->activityLogService->lines($document->items()->get(), [
                'item_type'    => '', 'container_size' => '', 'container_no' => '', 'seal_no' => 'seal', 'vehicle_size' => 'vehicle',
                'package_type' => '', 'quantity' => 'qty', 'net_weight' => 'net', 'gross_weight' => 'weight',
            ])]
            + array_filter(['other_costs' => $this->activityLogService->lines($document->otherCosts()->get(), ['description' => '', 'amount_bdt' => ''])]);
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function logActivity(NasFreightsFreightBooking $document, BookingActivityEnum $event, array $properties): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_IMPORT_BOOKING,
            description: $event->value.': '.$document->freight_booking_no,
            subject: $document,
            additionalProperties: $properties,
            event: $event->name,
        );
    }
}
