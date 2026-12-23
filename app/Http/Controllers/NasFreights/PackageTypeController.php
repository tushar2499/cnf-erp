<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\PackageTypeActivityEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\NasFreights\PackageType\DestroyPackageTypeRequest;
use App\Http\Requests\NasFreights\PackageType\IndexPackageTypeRequest;
use App\Http\Requests\NasFreights\PackageType\StorePackageTypeRequest;
use App\Http\Requests\NasFreights\PackageType\UpdatePackageTypeRequest;
use App\Models\NasFreights\NasFreightsPackageType;
use App\Services\ActivityLogService;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class PackageTypeController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexPackageTypeRequest $request)
    {
        if ($request->ajax()) {
            return DataTables::of(NasFreightsPackageType::query()->orderBy('sort_order')->orderBy('name'))
                ->addIndexColumn()
                ->addColumn('status_badge', fn ($r) => $r->is_active
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-secondary">Inactive</span>')
                ->addColumn('action', fn ($r) => '<button class="btn btn-sm btn-outline-primary btn-edit"
                        data-id="'.$r->id.'"
                        data-name="'.e($r->name).'"
                        data-description="'.e($r->description).'"
                        data-sort_order="'.$r->sort_order.'"
                        data-is_active="'.(int) $r->is_active.'">
                        <i class="fa fa-edit"></i>
                    </button>
                    <button class="btn btn-sm btn-outline-danger btn-delete"
                        data-url="'.route('nas-freights.settings.package-types.destroy', $r->id).'"
                        data-name="'.e($r->name).'">
                        <i class="fa fa-trash"></i>
                    </button>')
                ->rawColumns(['status_badge', 'action'])
                ->make(true);
        }

        return view('nas-freights.settings.package-types.index');
    }

    public function store(StorePackageTypeRequest $request)
    {
        $packageType = NasFreightsPackageType::create([
            'name'        => $request->name,
            'description' => $request->description,
            'sort_order'  => $request->sort_order ?? 0,
            'is_active'   => $request->boolean('is_active', true),
            'created_by'  => auth()->id(),
            'updated_by'  => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_PACKAGE_TYPE,
            description: PackageTypeActivityEnum::CREATE->value.': '.$packageType->name,
            subject: $packageType,
            additionalProperties: ['attributes' => $this->activityLogService->values($packageType)],
            event: PackageTypeActivityEnum::CREATE->name,
        );

        return response()->json(['message' => 'Package type created.', 'name' => $packageType->name]);
    }

    public function update(UpdatePackageTypeRequest $request, NasFreightsPackageType $packageType)
    {
        $original = $packageType->getRawOriginal();

        $packageType->update([
            'name'        => $request->name,
            'description' => $request->description,
            'sort_order'  => $request->sort_order ?? 0,
            'is_active'   => $request->boolean('is_active', true),
            'updated_by'  => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_PACKAGE_TYPE,
            description: PackageTypeActivityEnum::UPDATE->value.': '.$packageType->name,
            subject: $packageType,
            additionalProperties: $this->activityLogService->changes($packageType, $original),
            event: PackageTypeActivityEnum::UPDATE->name,
        );

        return response()->json(['message' => 'Package type updated.']);
    }

    public function destroy(DestroyPackageTypeRequest $request, NasFreightsPackageType $packageType)
    {
        DB::transaction(function () use ($packageType) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::NAS_FREIGHTS_PACKAGE_TYPE,
                description: PackageTypeActivityEnum::DELETE->value.': '.$packageType->name,
                subject: $packageType,
                additionalProperties: ['old' => $this->activityLogService->values($packageType)],
                event: PackageTypeActivityEnum::DELETE->name,
            );

            $packageType->delete();
        });

        return response()->json(['message' => 'Package type deleted.']);
    }
}
