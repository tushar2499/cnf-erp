<?php

namespace App\Http\Controllers\Chevron;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\PortActivityEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chevron\Port\DestroyPortRequest;
use App\Http\Requests\Chevron\Port\IndexPortRequest;
use App\Http\Requests\Chevron\Port\StorePortRequest;
use App\Http\Requests\Chevron\Port\UpdatePortRequest;
use App\Models\Chevron\ChevronPort;
use App\Services\ActivityLogService;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class PortController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexPortRequest $request)
    {

        $branchId = session('active_branch_id');

        if ($request->ajax()) {
            return DataTables::of(ChevronPort::where('branch_id', $branchId))
                ->addIndexColumn()
                ->addColumn('status_badge', fn ($row) => $row->is_active
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-danger">Inactive</span>')
                ->addColumn('action', function ($row) use ($request) {
                    $html = '';

                    if ($request->user()->hasPermission('cnf.port.edit')) {
                        $html .= '<button class="btn btn-sm btn-outline-primary btn-edit"
                            data-id="'.$row->id.'"
                            data-name="'.e($row->name).'"
                            data-code="'.e($row->code).'"
                            data-prefix="'.e($row->prefix).'"
                            data-is_active="'.(int) $row->is_active.'">
                            <i class="fa fa-edit"></i>
                        </button> ';
                    }

                    if ($request->user()->hasPermission('cnf.port.delete')) {
                        $html .= '<button class="btn btn-sm btn-outline-danger btn-delete"
                            data-url="'.route('chevron.settings.ports.destroy', $row->id).'"
                            data-name="'.e($row->name).'">
                            <i class="fa fa-trash"></i>
                        </button>';
                    }

                    return $html;
                })
                ->rawColumns(['status_badge', 'action'])
                ->make(true);
        }

        return view('chevron.settings.ports.index');
    }

    public function store(StorePortRequest $request)
    {
        $port = ChevronPort::create([
            'branch_id'  => session('active_branch_id'),
            'name'       => $request->name,
            'code'       => strtoupper($request->code),
            'prefix'     => $request->prefix,
            'is_active'  => $request->boolean('is_active', true),
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_PORT,
            description: PortActivityEnum::CREATE->value.': '.$port->name,
            subject: $port,
            additionalProperties: ['attributes' => $this->activityLogService->values($port)],
            event: PortActivityEnum::CREATE->name,
        );

        return response()->json(['message' => 'Port created successfully.']);
    }

    public function update(UpdatePortRequest $request, ChevronPort $port)
    {
        $original = $port->getRawOriginal();

        $port->update([
            'name'       => $request->name,
            'code'       => strtoupper($request->code),
            'prefix'     => $request->prefix,
            'is_active'  => $request->boolean('is_active', true),
            'updated_by' => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_PORT,
            description: PortActivityEnum::UPDATE->value.': '.$port->name,
            subject: $port,
            additionalProperties: $this->activityLogService->changes($port, $original),
            event: PortActivityEnum::UPDATE->name,
        );

        return response()->json(['message' => 'Port updated successfully.']);
    }

    public function destroy(DestroyPortRequest $request, ChevronPort $port)
    {
        DB::transaction(function () use ($port) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::CHEVRON_PORT,
                description: PortActivityEnum::DELETE->value.': '.$port->name,
                subject: $port,
                additionalProperties: ['old' => $this->activityLogService->values($port)],
                event: PortActivityEnum::DELETE->name,
            );

            $port->delete();
        });

        return response()->json(['message' => 'Port deleted.']);
    }
}
