{{-- Read-only expense summary for an import booking/job --}}
@php
    $expenses = $freightBooking->expenses;
    $canManage = auth()->user()->hasPermission(\App\Models\NasFreights\NasFreightsFreightBooking::expensePermission($expenses->isNotEmpty()));
@endphp
@if ($canManage || auth()->user()->hasPermission('freight.import-expense.view'))
    @include('nas-freights.freight-booking-expenses._job-summary', [
        'lines' => $expenses->flatMap->items,
        'totalExpense' => (float) $expenses->sum('total_expense_amount'),
        'totalApproved' => (float) $expenses->sum('total_approved_amount'),
        'hasExpense' => $expenses->isNotEmpty(),
        'actionUrl' => $canManage ? route('nas-freights.freight-import-bookings.expense.edit', $freightBooking->id) : null,
    ])
@endif
