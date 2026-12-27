<?php

namespace App\Http\Controllers\Chevron;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\BranchActivityEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chevron\Branch\DestroyBranchRequest;
use App\Http\Requests\Chevron\Branch\IndexBranchRequest;
use App\Http\Requests\Chevron\Branch\StoreBranchRequest;
use App\Http\Requests\Chevron\Branch\UpdateBranchRequest;
use App\Models\Chevron\ChevronBranch;
use App\Models\Chevron\ChevronJobTypeSeries;
use App\Services\ActivityLogService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class BranchController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexBranchRequest $request)
    {

        if ($request->ajax()) {
            return DataTables::of(ChevronBranch::query())
                ->addIndexColumn()
                ->addColumn('status_badge', fn ($row) => $row->is_active
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-danger">Inactive</span>')
                ->addColumn('main_badge', fn ($row) => $row->is_main
                    ? '<span class="badge bg-primary">Main</span>'
                    : '<span class="text-muted">—</span>')
                ->addColumn('action', function ($row) use ($request) {
                    $html = '';

                    if ($request->user()->hasPermission('cnf.branch.edit')) {
                        $html .= '<button class="btn btn-sm btn-outline-primary btn-edit"
                            data-id="'.$row->id.'"
                            data-name="'.e($row->name).'"
                            data-code="'.e($row->code).'"
                            data-address="'.e($row->address).'"
                            data-phone="'.e($row->phone).'"
                            data-is_active="'.(int) $row->is_active.'"
                            data-is_main="'.(int) $row->is_main.'"
                            data-transport_job_prefix="'.e($row->transport_job_prefix).'"
                            data-transport_bill_prefix="'.e($row->transport_bill_prefix).'">
                            <i class="fa fa-edit"></i>
                        </button> ';
                    }

                    if ($request->user()->hasPermission('cnf.branch.delete')) {
                        $html .= '<button class="btn btn-sm btn-outline-danger btn-delete"
                            data-url="'.route('chevron.settings.branches.destroy', $row->id).'"
                            data-name="'.e($row->name).'">
                            <i class="fa fa-trash"></i>
                        </button>';
                    }

                    return $html;
                })
                ->rawColumns(['status_badge', 'main_badge', 'action'])
                ->make(true);
        }

        return view('chevron.settings.branches.index');
    }

    public function store(StoreBranchRequest $request)
    {
        DB::transaction(function () use ($request) {
            $branch = ChevronBranch::create($this->transportPrefixes($request) + [
                'name'       => $request->name,
                'code'       => strtoupper($request->code),
                'address'    => $request->address,
                'phone'      => $request->phone,
                'is_active'  => $request->boolean('is_active', true),
                'is_main'    => $request->boolean('is_main'),
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]);

            $this->activityLogService->log(
                logName: ActivityLogNameEnum::CHEVRON_BRANCH,
                description: BranchActivityEnum::CREATE->value.': '.$branch->name,
                subject: $branch,
                additionalProperties: ['attributes' => $this->activityLogService->values($branch)],
                event: BranchActivityEnum::CREATE->name,
            );

            $this->keepOneMainBranch($branch);
        });

        return response()->json(['message' => 'Branch created successfully.']);
    }

    public function update(UpdateBranchRequest $request, ChevronBranch $branch)
    {
        DB::transaction(function () use ($request, $branch) {
            $original = $branch->getRawOriginal();

            $branch->update($this->transportPrefixes($request) + [
                'name'       => $request->name,
                'code'       => strtoupper($request->code),
                'address'    => $request->address,
                'phone'      => $request->phone,
                'is_active'  => $request->boolean('is_active', true),
                'is_main'    => $request->boolean('is_main'),
                'updated_by' => auth()->id(),
            ]);

            $this->logUpdate($branch, $original);
            $this->keepOneMainBranch($branch);
        });

        return response()->json(['message' => 'Branch updated successfully.']);
    }

    public function destroy(DestroyBranchRequest $request, ChevronBranch $branch)
    {
        DB::transaction(function () use ($branch) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::CHEVRON_BRANCH,
                description: BranchActivityEnum::DELETE->value.': '.$branch->name,
                subject: $branch,
                additionalProperties: ['old' => $this->activityLogService->values($branch)],
                event: BranchActivityEnum::DELETE->name,
            );

            $branch->delete();
        });

        return response()->json(['message' => 'Branch deleted.']);
    }

    /**
     * The posted transport prefixes. A blank one is 20.
     *
     * @return array<string, string>
     */
    private function transportPrefixes(FormRequest $request): array
    {
        return collect($request->validated())
            ->only(['transport_job_prefix', 'transport_bill_prefix'])
            ->map(fn (?string $prefix) => $prefix ?? ChevronJobTypeSeries::TRANSPORT_PREFIX)
            ->all();
    }

    /**
     * Marking a branch as main removes the mark from every other branch. Updated by and the activity log record
     * the change on each of them. Call inside a DB transaction.
     */
    private function keepOneMainBranch(ChevronBranch $branch): void
    {
        if (! $branch->is_main) {
            return;
        }

        ChevronBranch::where('is_main', true)->whereKeyNot($branch->id)->lockForUpdate()->get()
            ->each(function (ChevronBranch $other) {
                $original = $other->getRawOriginal();
                $other->update(['is_main' => false, 'updated_by' => auth()->id()]);
                $this->logUpdate($other, $original);
            });
    }

    /**
     * @param  array<string, mixed>  $original
     */
    private function logUpdate(ChevronBranch $branch, array $original): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_BRANCH,
            description: BranchActivityEnum::UPDATE->value.': '.$branch->name,
            subject: $branch,
            additionalProperties: $this->activityLogService->changes($branch, $original),
            event: BranchActivityEnum::UPDATE->name,
        );
    }
}
