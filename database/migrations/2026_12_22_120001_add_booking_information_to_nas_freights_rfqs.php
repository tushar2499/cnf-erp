<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An import RFQ holds everything a booking job holds (plan 058). A job is made from it and
 * starts with these values. Container and seal numbers are rows of the cargo list.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $headerColumns = [
        'cargo_service_type', 'etd', 'eta', 'rfq_tender_no', 'lc_tt_cad_no', 'customer_invoice_no',
        'customer_invoice_date', 'agent_invoice_no', 'country_of_origin', 'hs_codes', 'vessel_name',
        'voyage_no', 'move_type', 'flight_no', 'flight_date', 'bl_no', 'mbl_mawb_no', 'mbl_mawb_date',
        'hbl_hawb_no', 'hbl_hawb_date', 'consignment_note_no', 'consignment_note_date', 'igm_no',
        'delivery_order_no', 'exchange_rate', 'buy_amount', 'buy_bdt_amount', 'sell_amount',
        'sell_bdt_amount', 'commission_amount', 'commission_exchange_rate', 'commission_bdt_amount',
        'do_charge_bdt',
    ];

    /** @var list<string> */
    private array $itemColumns = [
        'net_weight', 'chargeable_weight', 'package_qty', 'vehicle_size', 'container_no', 'seal_no',
    ];

    public function up(): void
    {
        // `service_type` was an enum of FCL, LCL, Air, Truck. It must now also hold Sea and Road.
        Schema::table('nas_freights_rfqs', function (Blueprint $table) {
            $table->string('service_type', 20)->default('FCL')->change();
        });

        // Each step is skipped when a failed earlier run already did it, so the migration can run again.
        if (! Schema::hasColumn('nas_freights_rfqs', 'do_charge_bdt')) {
            $this->addHeaderColumns();
        }

        if (! Schema::hasColumn('nas_freights_rfq_items', 'seal_no')) {
            $this->addItemColumns();
        }

        if (! Schema::hasTable('nas_freights_rfq_other_costs')) {
            $this->createOtherCostsTable();
        }

        $this->backfillImportRfqs();
    }

    private function addHeaderColumns(): void
    {
        Schema::table('nas_freights_rfqs', function (Blueprint $table) {
            $table->string('cargo_service_type')->nullable();
            $table->date('etd')->nullable();
            $table->date('eta')->nullable();
            $table->string('rfq_tender_no')->nullable();
            $table->string('lc_tt_cad_no')->nullable();
            $table->string('customer_invoice_no')->nullable();
            $table->date('customer_invoice_date')->nullable();
            $table->string('agent_invoice_no')->nullable();
            $table->string('country_of_origin')->nullable();
            $table->json('hs_codes')->nullable();
            $table->string('vessel_name')->nullable();
            $table->string('voyage_no')->nullable();
            $table->string('move_type')->nullable();
            $table->string('flight_no')->nullable();
            $table->date('flight_date')->nullable();
            $table->string('bl_no')->nullable();
            $table->string('mbl_mawb_no')->nullable();
            $table->date('mbl_mawb_date')->nullable();
            $table->string('hbl_hawb_no')->nullable();
            $table->date('hbl_hawb_date')->nullable();
            $table->string('consignment_note_no')->nullable();
            $table->date('consignment_note_date')->nullable();
            $table->string('igm_no')->nullable();
            $table->string('delivery_order_no')->nullable();
            $table->decimal('exchange_rate', 15, 6)->nullable();
            $table->decimal('buy_amount', 16, 3)->nullable();
            $table->decimal('buy_bdt_amount', 16, 3)->nullable();
            $table->decimal('sell_amount', 16, 3)->nullable();
            $table->decimal('sell_bdt_amount', 16, 3)->nullable();
            $table->decimal('commission_amount', 16, 3)->nullable();
            $table->decimal('commission_exchange_rate', 15, 6)->nullable();
            $table->decimal('commission_bdt_amount', 16, 3)->nullable();
            $table->decimal('do_charge_bdt', 16, 3)->nullable();
        });
    }

    private function addItemColumns(): void
    {
        Schema::table('nas_freights_rfq_items', function (Blueprint $table) {
            $table->decimal('net_weight', 10, 3)->nullable();
            $table->decimal('chargeable_weight', 10, 3)->nullable();
            $table->unsignedInteger('package_qty')->nullable();
            $table->string('vehicle_size', 100)->nullable();
            $table->string('container_no')->nullable();
            $table->string('seal_no')->nullable();
        });
    }

    private function createOtherCostsTable(): void
    {
        Schema::create('nas_freights_rfq_other_costs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('rfq_id');
            $table->string('description');
            $table->decimal('amount_bdt', 16, 3);
            $table->timestamps();

            $table->foreign('rfq_id', 'nf_rfq_other_costs_rfq_fk')
                ->references('id')->on('nas_freights_rfqs')->cascadeOnDelete();
        });
    }

    /**
     * An import RFQ now stores the shipment mode (Sea, Air, Road) in `service_type` and the load
     * type in `cargo_service_type`, as a job does. Header HS codes and country come from the rows.
     * Safe to run again: only an RFQ still holding an old value is changed.
     */
    private function backfillImportRfqs(): void
    {
        foreach (['FCL', 'LCL'] as $load) {
            DB::table('nas_freights_rfqs')->where('type', 'import')->where('service_type', $load)
                ->update(['service_type' => 'Sea', 'cargo_service_type' => $load]);
        }
        DB::table('nas_freights_rfqs')->where('type', 'import')->where('service_type', 'Truck')
            ->update(['service_type' => 'Road']);

        DB::table('nas_freights_rfqs')->where('type', 'import')->eachById(function ($rfq) {
            $items = DB::table('nas_freights_rfq_items')->where('rfq_id', $rfq->id)->get();
            $clean = fn ($values) => $values->map(fn ($v) => trim((string) $v))->filter()->unique()->values();
            $update = [];

            if ($rfq->hs_codes === null && $clean($items->pluck('hs_code'))->isNotEmpty()) {
                $update['hs_codes'] = json_encode($clean($items->pluck('hs_code'))->all());
            }
            if (blank($rfq->country_of_origin) && $clean($items->pluck('country_of_origin'))->isNotEmpty()) {
                $update['country_of_origin'] = mb_substr($clean($items->pluck('country_of_origin'))->implode(', '), 0, 255);
            }
            if (blank($rfq->commodity_description) && $clean($items->pluck('commodity'))->isNotEmpty()) {
                $update['commodity_description'] = $clean($items->pluck('commodity'))->implode(', ');
            }

            if ($update) {
                DB::table('nas_freights_rfqs')->where('id', $rfq->id)->update($update);
            }
        });
    }

    public function down(): void
    {
        DB::table('nas_freights_rfqs')->where('service_type', 'Sea')
            ->update(['service_type' => DB::raw("COALESCE(cargo_service_type, 'FCL')")]);
        DB::table('nas_freights_rfqs')->where('service_type', 'Road')->update(['service_type' => 'Truck']);

        Schema::dropIfExists('nas_freights_rfq_other_costs');

        Schema::table('nas_freights_rfq_items', function (Blueprint $table) {
            $table->dropColumn($this->itemColumns);
        });

        Schema::table('nas_freights_rfqs', function (Blueprint $table) {
            $table->dropColumn($this->headerColumns);
        });

        DB::table('nas_freights_rfqs')->whereNotIn('service_type', ['FCL', 'LCL', 'Air', 'Truck'])->update(['service_type' => 'FCL']);
        Schema::table('nas_freights_rfqs', function (Blueprint $table) {
            $table->enum('service_type', ['FCL', 'LCL', 'Air', 'Truck'])->default('FCL')->change();
        });
    }
};
