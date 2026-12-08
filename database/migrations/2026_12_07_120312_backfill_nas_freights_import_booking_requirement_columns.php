<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Moves older import bookings onto the new fields (context/plans/028). The query builder is used,
 * so updated_at does not move. There is no down(): the old mixed values cannot be rebuilt.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->splitServiceTypes();
        $this->moveCountryOfOriginToHeader();
        $this->fillBdtRate();
    }

    /**
     * `service_type` now holds the shipment mode only. MySQL compares 'SEA' and 'Sea' as equal,
     * so the 'SEA' step must not touch cargo_service_type.
     */
    private function splitServiceTypes(): void
    {
        foreach (['FCL', 'LCL'] as $loadType) {
            DB::table('nas_freights_freight_bookings')->where('service_type', $loadType)
                ->update(['cargo_service_type' => $loadType, 'service_type' => 'Sea']);
        }

        DB::table('nas_freights_freight_bookings')->where('service_type', 'SEA')->update(['service_type' => 'Sea']);
        DB::table('nas_freights_freight_bookings')->where('service_type', 'Truck')->update(['service_type' => 'Road']);
    }

    private function moveCountryOfOriginToHeader(): void
    {
        DB::table('nas_freights_freight_booking_items')
            ->whereNotNull('country_of_origin')
            ->orderBy('id')
            ->get(['freight_booking_id', 'country_of_origin'])
            ->groupBy('freight_booking_id')
            ->each(function (Collection $rows, int|string $bookingId): void {
                $countries = $rows->pluck('country_of_origin')->map(fn ($country) => trim((string) $country))->filter()->unique();

                if ($countries->isNotEmpty()) {
                    DB::table('nas_freights_freight_bookings')
                        ->where('id', $bookingId)
                        ->whereNull('country_of_origin')
                        ->update(['country_of_origin' => Str::limit($countries->implode(', '), 255, '')]);
                }
            });
    }

    /**
     * A BDT booking saved without a rate had no BDT amounts.
     */
    private function fillBdtRate(): void
    {
        DB::table('nas_freights_freight_bookings')
            ->where('currency', 'BDT')
            ->whereNull('exchange_rate')
            ->update([
                'exchange_rate'   => 1,
                'buy_bdt_amount'  => DB::raw('buy_amount'),
                'sell_bdt_amount' => DB::raw('sell_amount'),
            ]);
    }
};
