<?php

namespace App\Http\Controllers\NasTrading;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\ImporterActivityEnum;
use App\Http\Controllers\Controller;
use App\Models\NasTrading\NasTradingImporter;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class ImporterController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(Request $request)
    {
        if ($request->ajax()) {
            return DataTables::of(NasTradingImporter::query())
                ->addIndexColumn()
                ->addColumn('status_badge', fn ($r) => $r->status === 'Active'
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-danger">Inactive</span>')
                ->addColumn('action', fn ($r) => '<button class="btn btn-sm btn-outline-primary btn-edit" data-id="'.$r->id.'"><i class="fa fa-edit"></i></button> '.
                    '<button class="btn btn-sm btn-outline-danger btn-delete" data-url="'.route('nas-trading.importers.destroy', $r->id).'" data-name="'.e($r->name).'"><i class="fa fa-trash"></i></button>')
                ->rawColumns(['status_badge', 'action'])
                ->make(true);
        }

        return view('nas-trading.importers.index');
    }

    public function show(NasTradingImporter $importer)
    {
        return response()->json($importer);
    }

    public function store(Request $request)
    {
        $request->validate(['name' => 'required|string|max:255']);
        $importer = NasTradingImporter::create($request->only('name', 'bin_no', 'address', 'status') + ['created_by' => auth()->id(), 'updated_by' => auth()->id()]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_TRADING_IMPORTER,
            description: ImporterActivityEnum::CREATE->value.': '.$importer->name,
            subject: $importer,
            additionalProperties: ['attributes' => $this->activityLogService->values($importer)],
            event: ImporterActivityEnum::CREATE->name,
        );

        return response()->json($importer);
    }

    public function update(Request $request, NasTradingImporter $importer)
    {
        $request->validate(['name' => 'required|string|max:255']);
        $original = $importer->getRawOriginal();

        $importer->update($request->only('name', 'bin_no', 'address', 'status') + ['updated_by' => auth()->id()]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_TRADING_IMPORTER,
            description: ImporterActivityEnum::UPDATE->value.': '.$importer->name,
            subject: $importer,
            additionalProperties: $this->activityLogService->changes($importer, $original),
            event: ImporterActivityEnum::UPDATE->name,
        );

        return response()->json(['message' => 'Importer updated successfully.']);
    }

    public function destroy(NasTradingImporter $importer)
    {
        DB::transaction(function () use ($importer) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::NAS_TRADING_IMPORTER,
                description: ImporterActivityEnum::DELETE->value.': '.$importer->name,
                subject: $importer,
                additionalProperties: ['old' => $this->activityLogService->values($importer)],
                event: ImporterActivityEnum::DELETE->name,
            );

            $importer->delete();
        });

        return response()->json(['message' => 'Importer deleted.']);
    }
}
