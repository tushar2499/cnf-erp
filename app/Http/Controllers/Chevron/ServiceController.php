<?php

namespace App\Http\Controllers\Chevron;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\ServiceActivityEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chevron\Service\DestroyServiceRequest;
use App\Http\Requests\Chevron\Service\IndexServiceRequest;
use App\Http\Requests\Chevron\Service\StoreServiceRequest;
use App\Http\Requests\Chevron\Service\UpdateServiceRequest;
use App\Models\Chevron\ChevronService;
use App\Services\ActivityLogService;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class ServiceController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexServiceRequest $request)
    {
        if ($request->ajax()) {
            return DataTables::of(ChevronService::query())
                ->addIndexColumn()
                ->addColumn('status_badge', function ($row) {
                    return $row->is_active
                        ? '<span class="badge bg-success">Active</span>'
                        : '<span class="badge bg-danger">Inactive</span>';
                })
                ->addColumn('action', function ($row) use ($request) {
                    $html = '';

                    if ($request->user()->hasPermission('cnf.service.edit')) {
                        $html .= '<button class="btn btn-sm btn-outline-primary btn-edit"
                            data-id="'.$row->id.'"
                            data-name="'.e($row->name).'"
                            data-is_active="'.(int) $row->is_active.'">
                            <i class="fa fa-edit"></i>
                        </button> ';
                    }

                    if ($request->user()->hasPermission('cnf.service.delete')) {
                        $html .= '<button class="btn btn-sm btn-outline-danger btn-delete"
                            data-url="'.route('chevron.settings.services.destroy', $row->id).'"
                            data-name="'.e($row->name).'">
                            <i class="fa fa-trash"></i>
                        </button>';
                    }

                    return $html;
                })
                ->rawColumns(['status_badge', 'action'])
                ->make(true);
        }

        return view('chevron.settings.services.index');
    }

    public function store(StoreServiceRequest $request)
    {
        $service = ChevronService::create([
            'name'       => $request->name,
            'is_active'  => $request->boolean('is_active', true),
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_SERVICE,
            description: ServiceActivityEnum::CREATE->value.': '.$service->name,
            subject: $service,
            additionalProperties: ['attributes' => $this->activityLogService->values($service)],
            event: ServiceActivityEnum::CREATE->name,
        );

        return response()->json(['message' => 'Service created successfully.']);
    }

    public function update(UpdateServiceRequest $request, ChevronService $service)
    {
        $original = $service->getRawOriginal();

        $service->update([
            'name'       => $request->name,
            'is_active'  => $request->boolean('is_active', true),
            'updated_by' => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_SERVICE,
            description: ServiceActivityEnum::UPDATE->value.': '.$service->name,
            subject: $service,
            additionalProperties: $this->activityLogService->changes($service, $original),
            event: ServiceActivityEnum::UPDATE->name,
        );

        return response()->json(['message' => 'Service updated successfully.']);
    }

    public function destroy(DestroyServiceRequest $request, ChevronService $service)
    {
        DB::transaction(function () use ($service) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::CHEVRON_SERVICE,
                description: ServiceActivityEnum::DELETE->value.': '.$service->name,
                subject: $service,
                additionalProperties: ['old' => $this->activityLogService->values($service)],
                event: ServiceActivityEnum::DELETE->name,
            );

            $service->delete();
        });

        return response()->json(['message' => 'Service deleted.']);
    }
}
