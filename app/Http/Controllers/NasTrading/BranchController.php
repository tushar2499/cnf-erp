<?php

namespace App\Http\Controllers\NasTrading;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\BranchActivityEnum;
use App\Http\Controllers\Controller;
use App\Models\NasTrading\NasTradingBranch;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class BranchController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(Request $request)
    {
        if ($request->ajax()) {
            return DataTables::of(NasTradingBranch::query())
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
                        data-is_active="'.(int) $r->is_active.'">
                        <i class="fa fa-edit"></i>
                    </button>
                    <button class="btn btn-sm btn-outline-danger btn-delete"
                        data-url="'.route('nas-trading.settings.branches.destroy', $r->id).'"
                        data-name="'.e($r->name).'">
                        <i class="fa fa-trash"></i>
                    </button>')
                ->rawColumns(['status_badge', 'action'])
                ->make(true);
        }

        return view('nas-trading.settings.branches.index');
    }

    public function store(Request $request)
    {
        $request->validate(['name' => 'required|string|max:255']);
        $branch = NasTradingBranch::create([
            'name'       => $request->name,
            'code'       => $request->code ? strtoupper($request->code) : null,
            'address'    => $request->address,
            'phone'      => $request->phone,
            'is_active'  => $request->boolean('is_active', true),
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_TRADING_BRANCH,
            description: BranchActivityEnum::CREATE->value.': '.$branch->name,
            subject: $branch,
            additionalProperties: ['attributes' => $this->activityLogService->values($branch)],
            event: BranchActivityEnum::CREATE->name,
        );

        return response()->json(['message' => 'Branch created successfully.']);
    }

    public function update(Request $request, NasTradingBranch $branch)
    {
        $request->validate(['name' => 'required|string|max:255']);
        $original = $branch->getRawOriginal();

        $branch->update([
            'name'       => $request->name,
            'code'       => $request->code ? strtoupper($request->code) : null,
            'address'    => $request->address,
            'phone'      => $request->phone,
            'is_active'  => $request->boolean('is_active', true),
            'updated_by' => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_TRADING_BRANCH,
            description: BranchActivityEnum::UPDATE->value.': '.$branch->name,
            subject: $branch,
            additionalProperties: $this->activityLogService->changes($branch, $original),
            event: BranchActivityEnum::UPDATE->name,
        );

        return response()->json(['message' => 'Branch updated successfully.']);
    }

    public function destroy(NasTradingBranch $branch)
    {
        DB::transaction(function () use ($branch) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::NAS_TRADING_BRANCH,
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
