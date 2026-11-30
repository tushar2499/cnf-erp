<?php

namespace App\Http\Controllers\NasTrading;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\ExpenseHeadActivityEnum;
use App\Http\Controllers\Controller;
use App\Models\NasTrading\NasTradingExpenseHead;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class ExpenseHeadController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(Request $request)
    {
        if ($request->ajax()) {
            return DataTables::of(NasTradingExpenseHead::query())
                ->addIndexColumn()
                ->addColumn('status_badge', fn ($r) => $r->status === 'Active'
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-danger">Inactive</span>')
                ->addColumn('action', fn ($r) => '<button class="btn btn-sm btn-outline-primary btn-edit" data-id="'.$r->id.'"><i class="fa fa-edit"></i></button> '.
                    '<button class="btn btn-sm btn-outline-danger btn-delete" data-url="'.route('nas-trading.expense-heads.destroy', $r->id).'" data-name="'.e($r->name).'"><i class="fa fa-trash"></i></button>')
                ->rawColumns(['status_badge', 'action'])
                ->make(true);
        }

        return view('nas-trading.expense-heads.index');
    }

    public function show(NasTradingExpenseHead $expenseHead)
    {
        return response()->json($expenseHead);
    }

    public function store(Request $request)
    {
        $request->validate(['name' => 'required|string|max:255', 'category' => 'required']);
        $expenseHead = NasTradingExpenseHead::create($request->only('name', 'category', 'status') + ['created_by' => auth()->id(), 'updated_by' => auth()->id()]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_TRADING_EXPENSE_HEAD,
            description: ExpenseHeadActivityEnum::CREATE->value.': '.$expenseHead->name,
            subject: $expenseHead,
            additionalProperties: ['attributes' => $this->activityLogService->values($expenseHead)],
            event: ExpenseHeadActivityEnum::CREATE->name,
        );

        return response()->json(['message' => 'Expense Head created successfully.']);
    }

    public function update(Request $request, NasTradingExpenseHead $expenseHead)
    {
        $request->validate(['name' => 'required|string|max:255', 'category' => 'required']);
        $original = $expenseHead->getRawOriginal();

        $expenseHead->update($request->only('name', 'category', 'status') + ['updated_by' => auth()->id()]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_TRADING_EXPENSE_HEAD,
            description: ExpenseHeadActivityEnum::UPDATE->value.': '.$expenseHead->name,
            subject: $expenseHead,
            additionalProperties: $this->activityLogService->changes($expenseHead, $original),
            event: ExpenseHeadActivityEnum::UPDATE->name,
        );

        return response()->json(['message' => 'Expense Head updated successfully.']);
    }

    public function destroy(NasTradingExpenseHead $expenseHead)
    {
        DB::transaction(function () use ($expenseHead) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::NAS_TRADING_EXPENSE_HEAD,
                description: ExpenseHeadActivityEnum::DELETE->value.': '.$expenseHead->name,
                subject: $expenseHead,
                additionalProperties: ['old' => $this->activityLogService->values($expenseHead)],
                event: ExpenseHeadActivityEnum::DELETE->name,
            );

            $expenseHead->delete();
        });

        return response()->json(['message' => 'Expense Head deleted.']);
    }
}
