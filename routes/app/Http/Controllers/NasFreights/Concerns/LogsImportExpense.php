<?php

namespace App\Http\Controllers\NasFreights\Concerns;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\BookingExpenseActivityEnum;
use App\Models\NasFreights\NasFreightsFreightBookingExpense;

/**
 * Activity log of an import job's expense. The using controller has an $activityLogService.
 */
trait LogsImportExpense
{
    /**
     * The saved document with its rows, for the activity log.
     *
     * @return array<string, mixed>
     */
    private function expenseSnapshot(NasFreightsFreightBookingExpense $document): array
    {
        $document = $document->fresh();

        return $this->activityLogService->values($document) + [
            'rows' => $this->activityLogService->lines($document->items()->with('expenseHead')->get(), ['expenseHead.name' => '', 'receiptable' => 'receiptable', 'expense_amount' => 'expense', 'approved_amount' => 'approved']),
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function logExpenseActivity(NasFreightsFreightBookingExpense $document, BookingExpenseActivityEnum $event, array $properties): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_BOOKING_EXPENSE,
            description: $event->value.': '.$document->expense_no,
            subject: $document,
            additionalProperties: $properties,
            event: $event->name,
        );
    }
}
