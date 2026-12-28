<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\ShippingCarrierActivityEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\NasFreights\ShippingCarrier\DestroyShippingCarrierRequest;
use App\Http\Requests\NasFreights\ShippingCarrier\IndexShippingCarrierRequest;
use App\Http\Requests\NasFreights\ShippingCarrier\StoreShippingCarrierRequest;
use App\Http\Requests\NasFreights\ShippingCarrier\UpdateShippingCarrierRequest;
use App\Models\NasFreights\NasFreightsShippingCarrier;
use App\Services\ActivityLogService;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class ShippingCarrierController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexShippingCarrierRequest $request)
    {
        if ($request->ajax()) {
            return DataTables::of(NasFreightsShippingCarrier::query()->orderBy('name'))
                ->addIndexColumn()
                ->addColumn('status_badge', fn ($r) => $r->is_active
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-secondary">Inactive</span>')
                ->addColumn('action', fn ($r) => '
                    <button class="btn btn-sm btn-outline-primary btn-edit"
                        data-id="'.$r->id.'"
                        data-carrier_code="'.e($r->carrier_code).'"
                        data-name="'.e($r->name).'"
                        data-scac_code="'.e($r->scac_code).'"
                        data-is_active="'.(int) $r->is_active.'">
                        <i class="fa fa-edit"></i>
                    </button>
                    <button class="btn btn-sm btn-outline-danger btn-delete"
                        data-url="'.route('nas-freights.settings.shipping-carriers.destroy', $r->id).'"
                        data-name="'.e($r->name).'">
                        <i class="fa fa-trash"></i>
                    </button>')
                ->rawColumns(['status_badge', 'action'])
                ->make(true);
        }

        return view('nas-freights.settings.shipping-carriers.index');
    }

    public function store(StoreShippingCarrierRequest $request)
    {
        $shippingCarrier = NasFreightsShippingCarrier::create([
            'carrier_code' => NasFreightsShippingCarrier::generateCode(),
            'name'         => $request->name,
            'scac_code'    => $request->scac_code ? strtoupper($request->scac_code) : null,
            'is_active'    => $request->boolean('is_active', true),
            'created_by'   => auth()->id(),
            'updated_by'   => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_SHIPPING_CARRIER,
            description: ShippingCarrierActivityEnum::CREATE->value.': '.$shippingCarrier->name,
            subject: $shippingCarrier,
            additionalProperties: ['attributes' => $this->activityLogService->values($shippingCarrier)],
            event: ShippingCarrierActivityEnum::CREATE->name,
        );

        return response()->json([
            'message' => 'Shipping carrier created.',
            'id'      => $shippingCarrier->id,
            'text'    => $shippingCarrier->carrier_code.' — '.$shippingCarrier->name
                .($shippingCarrier->scac_code ? ' ('.$shippingCarrier->scac_code.')' : ''),
        ]);
    }

    public function update(UpdateShippingCarrierRequest $request, NasFreightsShippingCarrier $shippingCarrier)
    {
        $original = $shippingCarrier->getRawOriginal();

        $shippingCarrier->update([
            'name'       => $request->name,
            'scac_code'  => $request->scac_code ? strtoupper($request->scac_code) : null,
            'is_active'  => $request->boolean('is_active', true),
            'updated_by' => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_SHIPPING_CARRIER,
            description: ShippingCarrierActivityEnum::UPDATE->value.': '.$shippingCarrier->name,
            subject: $shippingCarrier,
            additionalProperties: $this->activityLogService->changes($shippingCarrier, $original),
            event: ShippingCarrierActivityEnum::UPDATE->name,
        );

        return response()->json(['message' => 'Shipping carrier updated.']);
    }

    public function destroy(DestroyShippingCarrierRequest $request, NasFreightsShippingCarrier $shippingCarrier)
    {
        DB::transaction(function () use ($shippingCarrier) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::NAS_FREIGHTS_SHIPPING_CARRIER,
                description: ShippingCarrierActivityEnum::DELETE->value.': '.$shippingCarrier->name,
                subject: $shippingCarrier,
                additionalProperties: ['old' => $this->activityLogService->values($shippingCarrier)],
                event: ShippingCarrierActivityEnum::DELETE->name,
            );

            $shippingCarrier->delete();
        });

        return response()->json(['message' => 'Shipping carrier deleted.']);
    }
}
