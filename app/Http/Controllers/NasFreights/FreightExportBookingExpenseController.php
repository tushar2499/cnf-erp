<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\BookingExpenseActivityEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\NasFreights\FreightExportBookingExpense\EditFreightExportBookingExpenseRequest;
use App\Http\Requests\NasFreights\FreightExportBookingExpense\UpdateFreightExportBookingExpenseRequest;
use App\Models\NasFreights\NasFreightsEmployee;
use App\Models\NasFreights\NasFreightsExpenseHead;
use App\Models\NasFreights\NasFreightsFreightBookingExpenseItem;
use App\Models\NasFreights\NasFreightsFreightExportBooking;
use App\Models\NasFreights\NasFreightsFreightExportBookingDocument;
use App\Models\NasFreights\NasFreightsFreightExportBookingExpense;
use App\Services\ActivityLogService;
use Illuminate\Support\Facades\DB;

class FreightExportBookingExpenseController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function edit(EditFreightExportBookingExpenseRequest $request, NasFreightsFreightExportBooking $exportBooking)
    {
        $exportBooking->load(['customer', 'salesperson']);

        $expense = NasFreightsFreightExportBookingExpense::with('items')
            ->where('booking_id', $exportBooking->id)
            ->first();

        $expenseHeads = NasFreightsExpenseHead::where('status', 'Active')
            ->orderBy('name')
            ->get(['id', 'name', 'amount']);

        $employees = NasFreightsEmployee::where('branch_id', session('nas_freights_branch_id'))
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        $existingRows = $expense
            ? $expense->items->map(fn ($i) => [
                'expense_head_id' => $i->expense_head_id,
                'receiptable'     => $i->receiptable,
                'expense_amount'  => $i->expense_amount,
                'expense_date'    => $i->expense_date?->format('Y-m-d'),
                'note'            => $i->note,
            ])->values()
            : collect();

        return view('nas-freights.freight-export-bookings.expense', [
            'exportBooking' => $exportBooking,
            'expense'       => $expense,
            'expenseHeads'  => $expenseHeads,
            'employees'     => $employees,
            'existingRows'  => $existingRows,
            'today'         => now()->format('Y-m-d'),
        ]);
    }

    public function update(UpdateFreightExportBookingExpenseRequest $request, NasFreightsFreightExportBooking $exportBooking)
    {
        DB::transaction(function () use ($request, $exportBooking) {
            // No rows arrive when every line was removed.
            $rows = collect($request->input('rows', []));
            $totalExpense = $rows->sum('expense_amount');

            $expense = NasFreightsFreightExportBookingExpense::firstOrNew([
                'booking_id' => $exportBooking->id,
            ]);

            $before = $expense->exists ? $this->activitySnapshot($expense) : null;

            $expense->fill([
                'expense_no'            => $expense->expense_no ?? NasFreightsFreightExportBookingExpense::generateExpenseNo(),
                'booking_type'          => 'export',
                'booking_id'            => $exportBooking->id,
                'booking_no'            => $exportBooking->export_booking_no,
                'invoice_no'            => $exportBooking->documentNumbers(NasFreightsFreightExportBookingDocument::SHIPPING_BILL, 100),
                'bl_no'                 => $exportBooking->documentNumbers(NasFreightsFreightExportBookingDocument::EXPORT_BL, 100),
                'employee_id'           => $request->employee_id ?: null,
                'branch_id'             => session('nas_freights_branch_id'),
                'date'                  => $request->date,
                'total_expense_amount'  => $totalExpense,
                // There is no approval step yet: what was spent is what is approved.
                'total_approved_amount' => $totalExpense,
                'remarks'               => $request->remarks,
                'status'                => $totalExpense > 0 ? 'Approved' : 'Draft',
                'entry_by'              => auth()->id(),
                'updated_by'            => auth()->id(),
            ]);

            // Not ??=: an older row without a creator must not get the editor as creator.
            if (! $expense->exists) {
                $expense->created_by = auth()->id();
            }

            $expense->save();
            // Rows or lists may be all that changed: the shown "last updated" date must still move.
            $expense->touch();

            $expense->items()->delete();

            foreach ($rows as $row) {
                NasFreightsFreightBookingExpenseItem::create([
                    'freight_booking_expense_id' => $expense->id,
                    'expense_head_id'            => $row['expense_head_id'],
                    'receiptable'                => $row['receiptable'] ?? 'No',
                    'expense_amount'             => $row['expense_amount'] ?? 0,
                    'approved_amount'            => $row['expense_amount'] ?? 0,
                    'expense_date'               => $row['expense_date'] ?? null,
                    'note'                       => $row['note'] ?? null,
                ]);
            }

            $before === null
                ? $this->logActivity($expense, BookingExpenseActivityEnum::CREATE, ['attributes' => $this->activitySnapshot($expense)])
                : $this->logActivity($expense, BookingExpenseActivityEnum::UPDATE, $this->activityLogService->difference($before, $this->activitySnapshot($expense)));
        });

        return response()->json([
            'message'  => 'Expense saved for '.$exportBooking->export_booking_no.'.',
            'redirect' => route('nas-freights.freight-export-bookings.show', $exportBooking),
        ]);
    }

    /**
     * The saved document with its rows, for the activity log.
     *
     * @return array<string, mixed>
     */
    private function activitySnapshot(NasFreightsFreightExportBookingExpense $document): array
    {
        $document = $document->fresh();

        return $this->activityLogService->values($document) + [
            'rows' => $this->activityLogService->lines($document->items()->with('expenseHead')->get(), ['expenseHead.name' => '', 'receiptable' => 'receiptable', 'expense_amount' => 'expense', 'approved_amount' => 'approved']),
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function logActivity(NasFreightsFreightExportBookingExpense $document, BookingExpenseActivityEnum $event, array $properties): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_EXPORT_BOOKING_EXPENSE,
            description: $event->value.': '.$document->expense_no,
            subject: $document,
            additionalProperties: $properties,
            event: $event->name,
        );
    }
}
