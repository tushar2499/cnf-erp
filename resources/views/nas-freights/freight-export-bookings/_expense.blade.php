{{-- Read-only expense summary for an export booking/job --}}
@if(auth()->user()->hasPermission('freight.export-booking.expense-manage'))
    @include('nas-freights.freight-booking-expenses._job-summary', [
        'lines' => $exportBooking->expense?->items ?? collect(),
        'totalExpense' => (float) $exportBooking->expense?->total_expense_amount,
        'totalApproved' => (float) $exportBooking->expense?->total_approved_amount,
        'hasExpense' => $exportBooking->expense !== null,
        'actionUrl' => ($hideExpenseAction ?? false) ? null : route('nas-freights.freight-export-bookings.expense.edit', $exportBooking->id),
    ])
@endif
