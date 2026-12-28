<?php

namespace App\Http\Controllers\NasFreights\Concerns;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\BillActivityEnum;
use App\Models\NasFreights\NasFreightsFreightImportBookingBill;

/**
 * Activity log of an import job's bill. The using controller has an $activityLogService.
 */
trait LogsImportBookingBill
{
    /**
     * The saved document with its rows, for the activity log.
     *
     * @return array<string, mixed>
     */
    private function billSnapshot(NasFreightsFreightImportBookingBill $document): array
    {
        $document = $document->fresh();

        return $this->activityLogService->values($document) + [
            'rows' => $this->activityLogService->lines($document->items()->get(), ['name' => '', 'quantity' => 'qty', 'rate' => 'rate', 'amount' => 'amount', 'amount_bdt' => 'bdt', 'note' => 'note']),
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function logBillActivity(NasFreightsFreightImportBookingBill $document, BillActivityEnum $event, array $properties): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_IMPORT_BOOKING_BILL,
            description: $event->value.': '.$document->bill_no,
            subject: $document,
            additionalProperties: $properties,
            event: $event->name,
        );
    }
}
