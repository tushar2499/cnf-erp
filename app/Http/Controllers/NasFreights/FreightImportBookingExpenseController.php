<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\Activity\BookingExpenseActivityEnum;
use App\Http\Controllers\Controller;
use App\Http\Controllers\NasFreights\Concerns\LogsImportExpense;
use App\Http\Requests\NasFreights\FreightImportBookingExpense\EditFreightImportBookingExpenseRequest;
use App\Http\Requests\NasFreights\FreightImportBookingExpense\UpdateFreightImportBookingExpenseRequest;
use App\Models\NasFreights\NasFreightsEmployee;
use App\Models\NasFreights\NasFreightsExpenseHead;
use App\Models\NasFreights\NasFreightsFreightBooking;
use App\Models\NasFreights\NasFreightsFreightBookingExpense;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The expense of an import booking/job, entered from the job as export expense is.
 */
class FreightImportBookingExpenseController extends Controller
{
    use LogsImportExpense;

    public function __construct(private ActivityLogService $activityLogService) {}

    public function edit(EditFreightImportBookingExpenseRequest $request, NasFreightsFreightBooking $freightBooking)
    {
        $this->ensureInActiveBranch($freightBooking);

        $freightBooking->load(['customer', 'salesperson', 'expenses.items']);

        $expense = $this->jobExpense($freightBooking, $request);
        $items = $expense?->items ?? collect();

        // A head or employee already on the expense stays selectable after being switched off.
        $expenseHeads = NasFreightsExpenseHead::where('status', 'Active')
            ->orWhereIn('id', $items->pluck('expense_head_id'))
            ->orderBy('name')
            ->get(['id', 'name', 'amount']);

        $employees = NasFreightsEmployee::where(fn ($q) => $q->where('branch_id', session('nas_freights_branch_id'))->where('is_active', true))
            ->orWhere('id', $expense?->employee_id)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        return view('nas-freights.freight-import-bookings.expense', [
            'freightBooking' => $freightBooking,
            'expense'        => $expense,
            'otherExpenses'  => $freightBooking->expenses->where('id', '!=', $expense?->id),
            'expenseHeads'   => $expenseHeads,
            'employees'      => $employees,
            'existingRows'   => $items->map(fn ($i) => [
                'expense_head_id' => $i->expense_head_id,
                'receiptable'     => $i->receiptable,
                'expense_amount'  => $i->expense_amount,
                'approved_amount' => $i->approved_amount,
                'expense_date'    => $i->expense_date?->format('Y-m-d'),
                'note'            => $i->note,
            ])->values(),
            'today' => now()->format('Y-m-d'),
        ]);
    }

    public function update(UpdateFreightImportBookingExpenseRequest $request, NasFreightsFreightBooking $freightBooking)
    {
        $this->ensureInActiveBranch($freightBooking);

        $input = $request->validated();

        DB::transaction(function () use ($request, $input, $freightBooking) {
            // Two saves at once must not give one job two expenses.
            NasFreightsFreightBooking::whereKey($freightBooking->id)->lockForUpdate()->first();

            $expense = $this->jobExpense($freightBooking, $request) ?? new NasFreightsFreightBookingExpense;
            $before = $expense->exists ? $this->expenseSnapshot($expense) : null;

            $rows = collect($input['rows']);
            $totalApproved = $rows->sum(fn ($row) => (float) ($row['approved_amount'] ?? 0));
            $blNo = $freightBooking->bl_no ?: $freightBooking->mbl_mawb_no;

            $expense->fill([
                'expense_no'            => $expense->expense_no ?? NasFreightsFreightBookingExpense::generateExpenseNo(),
                'booking_type'          => 'import',
                'booking_id'            => $freightBooking->id,
                'booking_no'            => $freightBooking->freight_booking_no,
                'invoice_no'            => $expense->invoice_no ?: $freightBooking->customer_invoice_no,
                'bl_no'                 => $blNo ? Str::limit($blNo, 100, '') : null,
                'employee_id'           => $input['employee_id'] ?? null,
                'branch_id'             => $freightBooking->branch_id,
                'date'                  => $input['date'],
                'total_expense_amount'  => $rows->sum('expense_amount'),
                'total_approved_amount' => $totalApproved,
                'remarks'               => $input['remarks'] ?? null,
                'status'                => $totalApproved > 0 ? 'Approved' : 'Draft',
                'entry_by'              => auth()->id(),
                'updated_by'            => auth()->id(),
            ]);

            // Not ??=: an older row without a creator must not get the editor as creator.
            if (! $expense->exists) {
                $expense->created_by = auth()->id();
            }

            $expense->save();
            // Lines may be all that changed: the shown "last updated" date must still move.
            $expense->touch();

            $expense->items()->delete();
            $expense->items()->createMany($rows->map(fn ($row) => [
                'expense_head_id' => $row['expense_head_id'],
                'receiptable'     => $row['receiptable'] ?? 'No',
                'expense_amount'  => $row['expense_amount'],
                'approved_amount' => $row['approved_amount'] ?? 0,
                'expense_date'    => $row['expense_date'] ?? null,
                'note'            => $row['note'] ?? null,
            ])->values()->all());

            $before === null
                ? $this->logExpenseActivity($expense, BookingExpenseActivityEnum::CREATE, ['attributes' => $this->expenseSnapshot($expense)])
                : $this->logExpenseActivity($expense, BookingExpenseActivityEnum::UPDATE, $this->activityLogService->difference($before, $this->expenseSnapshot($expense)));
        });

        return response()->json([
            'message'  => 'Expense saved for '.$freightBooking->freight_booking_no.'.',
            'redirect' => route('nas-freights.freight-import-bookings.show', $freightBooking),
        ]);
    }

    /**
     * ?expense= picks one of a job's older extra records; without it, the first.
     */
    private function jobExpense(NasFreightsFreightBooking $freightBooking, Request $request): ?NasFreightsFreightBookingExpense
    {
        return $request->integer('expense')
            ? $freightBooking->expenses()->findOrFail($request->integer('expense'))
            : $freightBooking->expenses()->first();
    }

    private function ensureInActiveBranch(NasFreightsFreightBooking $freightBooking): void
    {
        abort_unless((int) $freightBooking->branch_id === (int) session('nas_freights_branch_id'), 404);
    }
}
