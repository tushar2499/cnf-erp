<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\CargoServiceTypeActivityEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\NasFreights\CargoServiceType\StoreCargoServiceTypeRequest;
use App\Models\NasFreights\NasFreightsCargoServiceType;
use App\Services\ActivityLogService;

class CargoServiceTypeController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function store(StoreCargoServiceTypeRequest $request)
    {
        $cargoServiceType = NasFreightsCargoServiceType::create([
            'name'       => $request->name,
            'sort_order' => NasFreightsCargoServiceType::max('sort_order') + 1,
            'is_active'  => true,
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_CARGO_SERVICE_TYPE,
            description: CargoServiceTypeActivityEnum::CREATE->value.': '.$cargoServiceType->name,
            subject: $cargoServiceType,
            additionalProperties: ['attributes' => $this->activityLogService->values($cargoServiceType)],
            event: CargoServiceTypeActivityEnum::CREATE->name,
        );

        return response()->json(['message' => 'Cargo service type created.', 'name' => $cargoServiceType->name]);
    }
}
