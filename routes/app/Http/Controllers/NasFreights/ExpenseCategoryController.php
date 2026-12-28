<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\ExpenseCategoryActivityEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\NasFreights\ExpenseCategory\DestroyExpenseCategoryRequest;
use App\Http\Requests\NasFreights\ExpenseCategory\IndexExpenseCategoryRequest;
use App\Http\Requests\NasFreights\ExpenseCategory\StoreExpenseCategoryRequest;
use App\Http\Requests\NasFreights\ExpenseCategory\UpdateExpenseCategoryRequest;
use App\Models\NasFreights\NasFreightsExpenseCategory;
use App\Services\ActivityLogService;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class ExpenseCategoryController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexExpenseCategoryRequest $request)
    {
        if ($request->ajax()) {
            return DataTables::of(NasFreightsExpenseCategory::query()->latest())
                ->addIndexColumn()
                ->addColumn('status_badge', fn ($r) => $r->is_active
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-danger">Inactive</span>')
                ->addColumn('action', function ($r) use ($request) {
                    $html = '';

                    if ($request->user()->hasPermission('freight.expense-category.edit')) {
                        $html .= '<button class="btn btn-sm btn-outline-primary btn-edit"
                            data-id="'.$r->id.'"
                            data-name="'.e($r->name).'"
                            data-description="'.e($r->description).'"
                            data-is_active="'.(int) $r->is_active.'">
                            <i class="fa fa-edit"></i>
                        </button> ';
                    }

                    if ($request->user()->hasPermission('freight.expense-category.delete')) {
                        $html .= '<button class="btn btn-sm btn-outline-danger btn-delete"
                            data-url="'.route('nas-freights.settings.expense-categories.destroy', $r->id).'"
                            data-name="'.e($r->name).'">
                            <i class="fa fa-trash"></i>
                        </button>';
                    }

                    return $html;
                })
                ->rawColumns(['status_badge', 'action'])
                ->make(true);
        }

        return view('nas-freights.settings.expense-categories.index');
    }

    public function store(StoreExpenseCategoryRequest $request)
    {
        $expenseCategory = NasFreightsExpenseCategory::create([
            'name'        => $request->name,
            'description' => $request->description,
            'is_active'   => $request->boolean('is_active', true),
            'created_by'  => auth()->id(),
            'updated_by'  => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_EXPENSE_CATEGORY,
            description: ExpenseCategoryActivityEnum::CREATE->value.': '.$expenseCategory->name,
            subject: $expenseCategory,
            additionalProperties: ['attributes' => $this->activityLogService->values($expenseCategory)],
            event: ExpenseCategoryActivityEnum::CREATE->name,
        );

        return response()->json(['message' => 'Expense category created successfully.']);
    }

    public function update(UpdateExpenseCategoryRequest $request, NasFreightsExpenseCategory $expenseCategory)
    {
        $original = $expenseCategory->getRawOriginal();

        $expenseCategory->update([
            'name'        => $request->name,
            'description' => $request->description,
            'is_active'   => $request->boolean('is_active', true),
            'updated_by'  => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_EXPENSE_CATEGORY,
            description: ExpenseCategoryActivityEnum::UPDATE->value.': '.$expenseCategory->name,
            subject: $expenseCategory,
            additionalProperties: $this->activityLogService->changes($expenseCategory, $original),
            event: ExpenseCategoryActivityEnum::UPDATE->name,
        );

        return response()->json(['message' => 'Expense category updated successfully.']);
    }

    public function destroy(DestroyExpenseCategoryRequest $request, NasFreightsExpenseCategory $expenseCategory)
    {
        DB::transaction(function () use ($expenseCategory) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::NAS_FREIGHTS_EXPENSE_CATEGORY,
                description: ExpenseCategoryActivityEnum::DELETE->value.': '.$expenseCategory->name,
                subject: $expenseCategory,
                additionalProperties: ['old' => $this->activityLogService->values($expenseCategory)],
                event: ExpenseCategoryActivityEnum::DELETE->name,
            );

            $expenseCategory->delete();
        });

        return response()->json(['message' => 'Expense category deleted.']);
    }
}
