<?php

namespace App\Enums\NasFreights;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Models\NasFreights\NasFreightsFreightBooking;
use App\Models\NasFreights\NasFreightsFreightExportBooking;
use App\Models\NasFreights\NasFreightsFreightExportBookingBill;
use App\Models\NasFreights\NasFreightsFreightImportBookingBill;
use App\Models\NasFreights\NasFreightsFreightReceipt;

/**
 * What differs between freight export and freight import money receipts (context/plans/068).
 */
enum FreightReceiptDirectionEnum: string
{
    case EXPORT = 'export';
    case IMPORT = 'import';

    public function title(): string
    {
        return $this === self::EXPORT ? 'Export Money Receipt' : 'Import Money Receipt';
    }

    public function permission(string $ability): string
    {
        return "freight.{$this->value}-money-receipt.{$ability}";
    }

    public function routeName(string $name): string
    {
        return "nas-freights.{$this->value}-money-receipts.{$name}";
    }

    public function numberPrefix(): string
    {
        return $this === self::EXPORT ? 'FEMR-' : 'FIMR-';
    }

    /**
     * @return class-string<NasFreightsFreightExportBookingBill|NasFreightsFreightImportBookingBill>
     */
    public function billModel(): string
    {
        return $this === self::EXPORT ? NasFreightsFreightExportBookingBill::class : NasFreightsFreightImportBookingBill::class;
    }

    /**
     * @return class-string<NasFreightsFreightExportBooking|NasFreightsFreightBooking>
     */
    public function bookingModel(): string
    {
        return $this === self::EXPORT ? NasFreightsFreightExportBooking::class : NasFreightsFreightBooking::class;
    }

    /** The bill's relation to its booking/job. */
    public function bookingRelation(): string
    {
        return $this === self::EXPORT ? 'exportBooking' : 'freightBooking';
    }

    /** The bill's key to its booking/job. */
    public function billBookingKey(): string
    {
        return $this === self::EXPORT ? 'export_booking_id' : 'freight_booking_id';
    }

    public function bookingNoColumn(): string
    {
        return $this === self::EXPORT ? 'export_booking_no' : 'freight_booking_no';
    }

    /** The allocation column that holds the bill. */
    public function billColumn(): string
    {
        return "{$this->value}_bill_id";
    }

    /** The allocation column that holds the booking/job. */
    public function bookingColumn(): string
    {
        return "{$this->value}_booking_id";
    }

    /** The allocation relation to the bill. */
    public function allocationBillRelation(): string
    {
        return "{$this->value}Bill";
    }

    public function allocationBookingRelation(): string
    {
        return "{$this->value}Booking";
    }

    /**
     * @return list<string>
     */
    public function partyTypes(): array
    {
        return $this === self::EXPORT
            ? [NasFreightsFreightReceipt::PARTY_CUSTOMER, NasFreightsFreightReceipt::PARTY_AGENT]
            : [NasFreightsFreightReceipt::PARTY_CUSTOMER];
    }

    public function businessType(): CustomerBusinessTypeEnum
    {
        return $this === self::EXPORT ? CustomerBusinessTypeEnum::EXPORT : CustomerBusinessTypeEnum::IMPORT;
    }

    public function logName(): ActivityLogNameEnum
    {
        return $this === self::EXPORT
            ? ActivityLogNameEnum::NAS_FREIGHTS_EXPORT_MONEY_RECEIPT
            : ActivityLogNameEnum::NAS_FREIGHTS_IMPORT_MONEY_RECEIPT;
    }
}
