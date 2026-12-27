<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\BranchActivityEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\NasFreights\Branch\DestroyBranchRequest;
use App\Http\Requests\NasFreights\Branch\IndexBranchRequest;
use App\Http\Requests\NasFreights\Branch\StoreBranchRequest;
use App\Http\Requests\NasFreights\Branch\UpdateBranchRequest;
use App\Models\NasFreights\NasFreightsBranch;
use App\Services\ActivityLogService;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class BranchController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexBranchRequest $request)
    {
        if ($request->ajax()) {
            return DataTables::of(NasFreightsBranch::query())
                ->addIndexColumn()
                ->addColumn('status_badge', fn ($r) => $r->is_active
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-danger">Inactive</span>')
                ->addColumn('action', fn ($r) => '<button class="btn btn-sm btn-outline-primary btn-edit"
                        data-id="'.$r->id.'"
                        data-name="'.e($r->name).'"
                        data-code="'.e($r->code).'"
                        data-address="'.e($r->address).'"
                        data-phone="'.e($r->phone).'"
                        data-sea_license_no="'.e($r->sea_license_no).'"
                        data-air_license_no="'.e($r->air_license_no).'"
                        data-road_license_no="'.e($r->road_license_no).'"
                        data-is_active="'.(int) $r->is_active.'">
                        <i class="fa fa-edit"></i>
                    </button>
                    <button class="btn btn-sm btn-outline-danger btn-delete"
                        data-url="'.route('nas-freights.settings.branches.destroy', $r->id).'"
                        data-name="'.e($r->name).'">
                        <i class="fa fa-trash"></i>
                    </button>')
                ->rawColumns(['status_badge', 'action'])
                ->make(true);
        }

        return view('nas-freights.settings.branches.index');
    }

    public function store(StoreBranchRequest $request)
    {
        $branch = NasFreightsBranch::create([
            'name'            => $request->name,
            'code'            => $request->code ? strtoupper($request->code) : null,
            'address'         => $request->address,
            'phone'           => $request->phone,
            'sea_license_no'  => $request->sea_license_no,
            'air_license_no'  => $request->air_license_no,
            'road_license_no' => $request->road_license_no,
            'is_active'       => $request->boolean('is_active', true),
            'created_by'      => auth()->id(),
            'updated_by'      => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_BRANCH,
            description: BranchActivityEnum::CREATE->value.': '.$branch->name,
            subject: $branch,
            additionalProperties: ['attributes' => $this->activityLogService->values($branch)],
            event: BranchActivityEnum::CREATE->name,
        );

        return response()->json(['message' => 'Branch created successfully.']);
    }

    public function update(UpdateBranchRequest $request, NasFreightsBranch $branch)
    {
        $original = $branch->getRawOriginal();

        $branch->update([
            'name'            => $request->name,
            'code'            => $request->code ? strtoupper($request->code) : null,
            'address'         => $request->address,
            'phone'           => $request->phone,
            'sea_license_no'  => $request->sea_license_no,
            'air_license_no'  => $request->air_license_no,
            'road_license_no' => $request->road_license_no,
            'is_active'       => $request->boolean('is_active', true),
            'updated_by'      => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_BRANCH,
            description: BranchActivityEnum::UPDATE->value.': '.$branch->name,
            subject: $branch,
            additionalProperties: $this->activityLogService->changes($branch, $original),
            event: BranchActivityEnum::UPDATE->name,
        );

        return response()->json(['message' => 'Branch updated successfully.']);
    }

    public function destroy(DestroyBranchRequest $request, NasFreightsBranch $branch)
    {
        DB::transaction(function () use ($branch) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::NAS_FREIGHTS_BRANCH,
                description: BranchActivityEnum::DELETE->value.': '.$branch->name,
                subject: $branch,
                additionalProperties: ['old' => $this->activityLogService->values($branch)],
                event: BranchActivityEnum::DELETE->name,
            );

            $branch->delete();
        });

        return response()->json(['message' => 'Branch deleted.']);
    }
}
