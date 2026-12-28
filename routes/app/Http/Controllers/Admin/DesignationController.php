<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\DesignationActivityEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Designation\DestroyDesignationRequest;
use App\Http\Requests\Admin\Designation\IndexDesignationRequest;
use App\Http\Requests\Admin\Designation\StoreDesignationRequest;
use App\Http\Requests\Admin\Designation\UpdateDesignationRequest;
use App\Models\Designation;
use App\Services\ActivityLogService;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class DesignationController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexDesignationRequest $request)
    {
        if ($request->ajax()) {
            $query = Designation::query()->select('designations.*');

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('status_badge', fn ($row) => $row->is_active
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-danger">Inactive</span>')
                ->filterColumn('status_badge', function ($query, $keyword) {
                    $keyword = strtolower(trim($keyword));
                    if (str_contains($keyword, 'active') && ! str_contains($keyword, 'inactive')) {
                        $query->where('is_active', true);
                    } elseif (str_contains($keyword, 'inactive')) {
                        $query->where('is_active', false);
                    }
                })
                ->addColumn('action', fn ($row) => '
                    <button class="btn btn-sm btn-outline-secondary btn-edit me-1"
                        data-id="'.$row->id.'"
                        data-name="'.e($row->name).'"
                        data-is_active="'.(int) $row->is_active.'"
                        title="Edit" aria-label="Edit '.e($row->name).'">
                        <i class="fa fa-edit"></i>
                    </button>
                    <button class="btn btn-sm btn-outline-danger btn-delete"
                        data-url="'.route('admin.designations.destroy', $row->id).'"
                        data-name="'.e($row->name).'"
                        title="Delete" aria-label="Delete '.e($row->name).'">
                        <i class="fa fa-trash"></i>
                    </button>')
                ->rawColumns(['status_badge', 'action'])
                ->make(true);
        }

        return view('admin.designations.index');
    }

    public function store(StoreDesignationRequest $request)
    {
        $validated = $request->validated();

        $designation = Designation::create([
            'name'       => $validated['name'],
            'is_active'  => $request->boolean('is_active', true),
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::DESIGNATION,
            description: DesignationActivityEnum::CREATE->value.': '.$designation->name,
            subject: $designation,
            additionalProperties: ['attributes' => $this->activityLogService->values($designation)],
            event: DesignationActivityEnum::CREATE->name,
        );

        return response()->json(['message' => 'Designation created successfully.']);
    }

    public function update(UpdateDesignationRequest $request, Designation $designation)
    {
        $validated = $request->validated();

        $original = $designation->getRawOriginal();

        $designation->update([
            'name'       => $validated['name'],
            'is_active'  => $request->boolean('is_active', true),
            'updated_by' => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::DESIGNATION,
            description: DesignationActivityEnum::UPDATE->value.': '.$designation->name,
            subject: $designation,
            additionalProperties: $this->activityLogService->changes($designation, $original),
            event: DesignationActivityEnum::UPDATE->name,
        );

        return response()->json(['message' => 'Designation updated successfully.']);
    }

    public function destroy(DestroyDesignationRequest $request, Designation $designation)
    {
        DB::transaction(function () use ($designation) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::DESIGNATION,
                description: DesignationActivityEnum::DELETE->value.': '.$designation->name,
                subject: $designation,
                additionalProperties: ['old' => $this->activityLogService->values($designation)],
                event: DesignationActivityEnum::DELETE->name,
            );

            $designation->delete();
        });

        return response()->json(['message' => 'Designation deleted.']);
    }
}
