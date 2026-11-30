<?php

namespace App\Http\Controllers\NasTrading;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\BankActivityEnum;
use App\Http\Controllers\Controller;
use App\Models\NasTrading\NasTradingBank;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class BankController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(Request $request)
    {
        if ($request->ajax()) {
            return DataTables::of(NasTradingBank::query())
                ->addIndexColumn()
                ->addColumn('status_badge', fn ($r) => $r->status === 'Active'
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-danger">Inactive</span>')
                ->addColumn('action', fn ($r) => '<button class="btn btn-sm btn-outline-primary btn-edit" data-id="'.$r->id.'"><i class="fa fa-edit"></i></button> '.
                    '<button class="btn btn-sm btn-outline-danger btn-delete" data-url="'.route('nas-trading.banks.destroy', $r->id).'" data-name="'.e($r->name).'"><i class="fa fa-trash"></i></button>')
                ->rawColumns(['status_badge', 'action'])
                ->make(true);
        }

        return view('nas-trading.banks.index');
    }

    public function show(NasTradingBank $bank)
    {
        return response()->json($bank);
    }

    public function store(Request $request)
    {
        $request->validate(['name' => 'required|string|max:255']);
        $bank = NasTradingBank::create($request->only('name', 'branch', 'swift_code', 'account_no', 'status') + ['created_by' => auth()->id(), 'updated_by' => auth()->id()]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_TRADING_BANK,
            description: BankActivityEnum::CREATE->value.': '.$bank->name,
            subject: $bank,
            additionalProperties: ['attributes' => $this->activityLogService->values($bank)],
            event: BankActivityEnum::CREATE->name,
        );

        return response()->json(['message' => 'Bank created successfully.']);
    }

    public function update(Request $request, NasTradingBank $bank)
    {
        $request->validate(['name' => 'required|string|max:255']);
        $original = $bank->getRawOriginal();

        $bank->update($request->only('name', 'branch', 'swift_code', 'account_no', 'status') + ['updated_by' => auth()->id()]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_TRADING_BANK,
            description: BankActivityEnum::UPDATE->value.': '.$bank->name,
            subject: $bank,
            additionalProperties: $this->activityLogService->changes($bank, $original),
            event: BankActivityEnum::UPDATE->name,
        );

        return response()->json(['message' => 'Bank updated successfully.']);
    }

    public function destroy(NasTradingBank $bank)
    {
        DB::transaction(function () use ($bank) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::NAS_TRADING_BANK,
                description: BankActivityEnum::DELETE->value.': '.$bank->name,
                subject: $bank,
                additionalProperties: ['old' => $this->activityLogService->values($bank)],
                event: BankActivityEnum::DELETE->name,
            );

            $bank->delete();
        });

        return response()->json(['message' => 'Bank deleted.']);
    }
}
