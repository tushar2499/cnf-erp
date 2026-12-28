<?php

namespace App\Http\Controllers\NasTrading;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\LcExpenseActivityEnum;
use App\Http\Controllers\Controller;
use App\Models\NasTrading\NasTradingExpenseHead;
use App\Models\NasTrading\NasTradingLcExpense;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LcExpenseController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function store(Request $request)
    {
        $request->validate([
            'lc_id'        => 'required|exists:nas_trading_lcs,id',
            'amount'       => 'required|numeric|min:0',
            'posting_type' => 'required',
        ]);

        $expenseHead = null;
        if ($request->expense_head_id) {
            $expenseHead = NasTradingExpenseHead::find($request->expense_head_id);
        }

        $expense = NasTradingLcExpense::create([
            'lc_id'             => $request->lc_id,
            'expense_head_id'   => $request->expense_head_id,
            'expense_head_name' => $expenseHead?->name ?? $request->expense_head_name,
            'expense_date'      => $request->expense_date ?: now()->toDateString(),
            'amount'            => $request->amount,
            'posting_type'      => $request->posting_type,
            'posting_sub_type'  => $request->posting_sub_type ?: null,
            'reference'         => $request->reference,
            'note'              => $request->note,
            'entry_by'          => auth()->id(),
            'created_by'        => auth()->id(),
            'updated_by'        => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_TRADING_LC_EXPENSE,
            description: LcExpenseActivityEnum::CREATE->value.': '.$expense->expense_head_name,
            subject: $expense,
            additionalProperties: ['attributes' => $this->activityLogService->values($expense) + ['lc' => $expense->lc?->lc_no_system]],
            event: LcExpenseActivityEnum::CREATE->name,
        );

        return response()->json(['message' => 'Expense added successfully.', 'expense' => $expense->load('expenseHead')]);
    }

    public function update(Request $request, NasTradingLcExpense $lcExpense)
    {
        $request->validate(['amount' => 'required|numeric|min:0', 'posting_type' => 'required']);

        $expenseHead = null;
        if ($request->expense_head_id) {
            $expenseHead = NasTradingExpenseHead::find($request->expense_head_id);
        }

        $original = $lcExpense->getRawOriginal();

        $lcExpense->update([
            'expense_head_id'   => $request->expense_head_id,
            'expense_head_name' => $expenseHead?->name ?? $request->expense_head_name,
            'expense_date'      => $request->expense_date ?: $lcExpense->expense_date,
            'amount'            => $request->amount,
            'posting_type'      => $request->posting_type,
            'posting_sub_type'  => $request->posting_sub_type ?: null,
            'reference'         => $request->reference,
            'note'              => $request->note,
            'updated_by'        => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_TRADING_LC_EXPENSE,
            description: LcExpenseActivityEnum::UPDATE->value.': '.$lcExpense->expense_head_name,
            subject: $lcExpense,
            additionalProperties: $this->activityLogService->changes($lcExpense, $original),
            event: LcExpenseActivityEnum::UPDATE->name,
        );

        return response()->json(['message' => 'Expense updated successfully.']);
    }

    public function destroy(NasTradingLcExpense $lcExpense)
    {
        DB::transaction(function () use ($lcExpense) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::NAS_TRADING_LC_EXPENSE,
                description: LcExpenseActivityEnum::DELETE->value.': '.$lcExpense->expense_head_name,
                subject: $lcExpense,
                additionalProperties: ['old' => $this->activityLogService->values($lcExpense) + ['lc' => $lcExpense->lc?->lc_no_system]],
                event: LcExpenseActivityEnum::DELETE->name,
            );

            $lcExpense->delete();
        });

        return response()->json(['message' => 'Expense deleted.']);
    }
}
