<?php

namespace App\Http\Controllers\Chevron;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\JobTypeActivityEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chevron\JobType\DestroyJobTypeRequest;
use App\Http\Requests\Chevron\JobType\IndexJobTypeRequest;
use App\Http\Requests\Chevron\JobType\StoreJobTypeRequest;
use App\Http\Requests\Chevron\JobType\UpdateJobTypeRequest;
use App\Models\Chevron\ChevronBranch;
use App\Models\Chevron\ChevronJobType;
use App\Models\Chevron\ChevronJobTypeSeries;
use App\Services\ActivityLogService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class JobTypeController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexJobTypeRequest $request)
    {

        if ($request->ajax()) {
            return DataTables::of(ChevronJobType::query()->with('series.branch'))
                ->addIndexColumn()
                ->addColumn('status_badge', fn ($row) => $row->is_active
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-danger">Inactive</span>')
                ->addColumn('prefixes', fn ($row) => $row->prefixSummary())
                ->addColumn('action', function ($row) use ($request) {
                    $html = '';

                    if ($request->user()->hasPermission('cnf.job-type.edit')) {
                        $html .= '<button class="btn btn-sm btn-outline-primary btn-edit"
                            data-id="'.$row->id.'"
                            data-name="'.e($row->name).'"
                            data-code="'.e($row->code).'"
                            data-is_active="'.(int) $row->is_active.'"
                            data-series="'.e($row->series->keyBy('branch_id')->map->only(['job_prefix', 'bill_prefix'])->toJson()).'">
                            <i class="fa fa-edit"></i>
                        </button> ';
                    }

                    if ($request->user()->hasPermission('cnf.job-type.delete')) {
                        $html .= '<button class="btn btn-sm btn-outline-danger btn-delete"
                            data-url="'.route('chevron.settings.job-types.destroy', $row->id).'"
                            data-name="'.e($row->name).'">
                            <i class="fa fa-trash"></i>
                        </button>';
                    }

                    return $html;
                })
                ->rawColumns(['status_badge', 'action'])
                ->make(true);
        }

        return view('chevron.settings.job-types.index', [
            'branches' => ChevronBranch::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(StoreJobTypeRequest $request)
    {
        DB::transaction(function () use ($request) {
            $jobType = ChevronJobType::create([
                'name'       => $request->name,
                'code'       => strtoupper($request->code),
                'is_active'  => $request->boolean('is_active', true),
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]);
            $this->saveSeries($jobType, $request);

            $this->activityLogService->log(
                logName: ActivityLogNameEnum::CHEVRON_JOB_TYPE,
                description: JobTypeActivityEnum::CREATE->value.': '.$jobType->name,
                subject: $jobType,
                additionalProperties: ['attributes' => $this->activityLogService->values($jobType) + array_filter(['prefixes' => $jobType->prefixSummary()])],
                event: JobTypeActivityEnum::CREATE->name,
            );
        });

        return response()->json(['message' => 'Job type created successfully.']);
    }

    public function update(UpdateJobTypeRequest $request, ChevronJobType $jobType)
    {
        DB::transaction(function () use ($request, $jobType) {
            $original = $jobType->getRawOriginal();
            $prefixes = $jobType->prefixSummary();

            $jobType->update([
                'name'       => $request->name,
                'code'       => strtoupper($request->code),
                'is_active'  => $request->boolean('is_active', true),
                'updated_by' => auth()->id(),
            ]);
            $this->saveSeries($jobType, $request);

            $this->activityLogService->log(
                logName: ActivityLogNameEnum::CHEVRON_JOB_TYPE,
                description: JobTypeActivityEnum::UPDATE->value.': '.$jobType->name,
                subject: $jobType,
                additionalProperties: array_merge_recursive(
                    $this->activityLogService->changes($jobType, $original),
                    $this->activityLogService->difference(['prefixes' => $prefixes], ['prefixes' => $jobType->prefixSummary()]),
                ),
                event: JobTypeActivityEnum::UPDATE->name,
            );
        });

        return response()->json(['message' => 'Job type updated successfully.']);
    }

    public function destroy(DestroyJobTypeRequest $request, ChevronJobType $jobType)
    {
        DB::transaction(function () use ($jobType) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::CHEVRON_JOB_TYPE,
                description: JobTypeActivityEnum::DELETE->value.': '.$jobType->name,
                subject: $jobType,
                additionalProperties: ['old' => $this->activityLogService->values($jobType)],
                event: JobTypeActivityEnum::DELETE->name,
            );

            $jobType->delete();
        });

        return response()->json(['message' => 'Job type deleted.']);
    }

    /**
     * One rule for each posted branch. A blank prefix is 00. A request without the table changes nothing.
     */
    private function saveSeries(ChevronJobType $jobType, FormRequest $request): void
    {
        foreach ($request->validated('series', []) as $branchId => $prefixes) {
            $jobType->series()->firstOrNew(['branch_id' => (int) $branchId])->saveWithAudit([
                'job_prefix'  => $prefixes['job_prefix'] ?? ChevronJobTypeSeries::DEFAULT_PREFIX,
                'bill_prefix' => $prefixes['bill_prefix'] ?? ChevronJobTypeSeries::DEFAULT_PREFIX,
            ]);
        }

        $jobType->unsetRelation('series');
    }
}
