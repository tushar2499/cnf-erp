<?php

namespace App\Models\NasFreights;

use App\Models\Concerns\HasAuditUsers;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NasFreightsRfq extends Model
{
    use HasAuditUsers;

    protected $table = 'nas_freights_rfqs';

    protected $fillable = [
        'rfq_no', 'branch_id', 'customer_id', 'rfq_date', 'valid_until',
        'type', 'service_type', 'incoterms', 'currency',
        'pol', 'pod', 'place_of_receipt', 'place_of_delivery',
        'commodity_description', 'remarks',
        'status', 'lost_reason', 'converted_booking_id', 'converted_freight_booking_id',
        'salesperson_id', 'overseas_agent_id', 'shipping_carrier_id',
        // Booking information of an import RFQ: a job is made from it (plan 058).
        'cargo_service_type', 'etd', 'eta', 'rfq_tender_no', 'lc_tt_cad_no',
        'customer_invoice_no', 'customer_invoice_date', 'agent_invoice_no', 'country_of_origin', 'hs_codes',
        'vessel_name', 'voyage_no', 'move_type', 'flight_no', 'flight_date', 'bl_no',
        'mbl_mawb_no', 'mbl_mawb_date', 'hbl_hawb_no', 'hbl_hawb_date',
        'consignment_note_no', 'consignment_note_date', 'igm_no', 'delivery_order_no',
        'exchange_rate', 'buy_amount', 'buy_bdt_amount', 'sell_amount', 'sell_bdt_amount',
        'commission_amount', 'commission_exchange_rate', 'commission_bdt_amount', 'do_charge_bdt',
    ];

    protected function casts(): array
    {
        return [
            'rfq_date'                 => 'date',
            'valid_until'              => 'date',
            'etd'                      => 'date',
            'eta'                      => 'date',
            'customer_invoice_date'    => 'date',
            'flight_date'              => 'date',
            'mbl_mawb_date'            => 'date',
            'hbl_hawb_date'            => 'date',
            'consignment_note_date'    => 'date',
            'hs_codes'                 => 'array',
            'exchange_rate'            => 'decimal:6',
            'buy_amount'               => 'decimal:3',
            'buy_bdt_amount'           => 'decimal:3',
            'sell_amount'              => 'decimal:3',
            'sell_bdt_amount'          => 'decimal:3',
            'commission_amount'        => 'decimal:3',
            'commission_exchange_rate' => 'decimal:6',
            'commission_bdt_amount'    => 'decimal:3',
            'do_charge_bdt'            => 'decimal:3',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(NasFreightsCustomer::class, 'customer_id');
    }

    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'salesperson_id');
    }

    public function overseasAgent(): BelongsTo
    {
        return $this->belongsTo(NasFreightsOverseasAgent::class, 'overseas_agent_id');
    }

    public function shippingCarrier(): BelongsTo
    {
        return $this->belongsTo(NasFreightsShippingCarrier::class, 'shipping_carrier_id');
    }

    public function convertedBooking(): BelongsTo
    {
        return $this->belongsTo(NasFreightsBooking::class, 'converted_booking_id');
    }

    public function convertedFreightBooking(): BelongsTo
    {
        return $this->belongsTo(NasFreightsFreightBooking::class, 'converted_freight_booking_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(NasFreightsRfqItem::class, 'rfq_id');
    }

    public function otherCosts(): HasMany
    {
        return $this->hasMany(NasFreightsRfqOtherCost::class, 'rfq_id')->orderBy('id');
    }

    public function paymentRefs(): HasMany
    {
        return $this->hasMany(NasFreightsPaymentRef::class, 'rfq_id')->orderBy('id');
    }

    /**
     * The buying and quote rates of an import RFQ, both types together.
     */
    public function rates(): HasMany
    {
        return $this->hasMany(NasFreightsRfqRate::class, 'rfq_id')->orderBy('id');
    }

    /**
     * Every booking job made from this RFQ. An RFQ may have many.
     */
    public function freightBookings(): HasMany
    {
        return $this->hasMany(NasFreightsFreightBooking::class, 'rfq_id')->orderBy('id');
    }

    /**
     * The RFQs a saved booking job of a branch may be linked to: Win and import (plan 141).
     */
    public function scopeWinImport(Builder $query, int $branchId): void
    {
        $query->where('status', 'Win')->where('type', 'import')->where('branch_id', $branchId);
    }

    /**
     * A booking job that is not saved yet, filled from this RFQ: the create job page shows it and
     * its save starts from it. Later changes to the RFQ never reach a job already made.
     */
    public function draftBookingJob(): NasFreightsFreightBooking
    {
        $this->loadMissing(['items', 'otherCosts', 'paymentRefs']);

        // An RFQ saved before plan 058 may still hold FCL or LCL as its service type.
        [$legacyMode, $legacyCargoType] = NasFreightsFreightBooking::fromRfqServiceType($this->service_type);
        $mode = in_array($this->service_type, NasFreightsFreightBooking::shipmentModes(), true) ? $this->service_type : $legacyMode;
        $distinct = fn (string $column) => $this->items->pluck($column)
            ->map(fn ($value) => trim((string) $value))->filter()->unique()->values();

        $job = new NasFreightsFreightBooking(array_merge(
            $this->only(NasFreightsFreightBooking::rfqCopiedFields()),
            [
                'branch_id'          => $this->branch_id,
                'rfq_id'             => $this->id,
                'rfq_no'             => $this->rfq_no,
                'job_source'         => 'rfq',
                'booking_date'       => now()->toDateString(),
                'service_type'       => $mode,
                'cargo_service_type' => $this->cargo_service_type ?: $legacyCargoType,
                'currency'           => $this->currency ?: 'BDT',
                'exchange_rate'      => $this->exchange_rate ?? (($this->currency ?: 'BDT') === 'BDT' ? 1 : null),
                'country_of_origin'  => $this->country_of_origin ?: (Str::limit($distinct('country_of_origin')->implode(', '), 255, '') ?: null),
                'hs_codes'           => $this->hs_codes ?: ($distinct('hs_code')->all() ?: null),
                'status'             => 'Draft',
            ],
        ));

        $job->setRelation('items', $this->items->map(function (NasFreightsRfqItem $item) use ($mode) {
            // Air cargo is always packages, but an old RFQ row starts as a container.
            $type = $mode === 'Air' ? 'package' : $item->item_type;

            return new NasFreightsFreightBookingItem(array_merge(
                $item->only(['package_type', 'package_qty', 'vehicle_size', 'container_no', 'seal_no', 'quantity',
                    'net_weight', 'gross_weight', 'chargeable_weight', 'weight_unit', 'volume_cbm',
                    'is_dangerous_goods', 'special_handling']),
                ['item_type' => $type, 'container_size' => $type === 'container' ? $item->container_size : null],
            ));
        }));
        $job->setRelation('otherCosts', $this->otherCosts->map(
            fn (NasFreightsRfqOtherCost $cost) => new NasFreightsFreightBookingOtherCost($cost->only(['description', 'amount_bdt']))
        ));
        $job->setRelation('paymentRefs', $this->paymentRefs->map(
            fn (NasFreightsPaymentRef $ref) => new NasFreightsPaymentRef($ref->only(['type', 'ref_no']))
        ));

        return $job;
    }

    /**
     * RFQ + 2-digit year + serial, e.g. RFQ260001. The serial restarts every year.
     */
    public static function generateRfqNo(): string
    {
        $prefix = 'RFQ'.now()->format('y');

        $last = static::where('rfq_no', 'like', $prefix.'%')
            ->lockForUpdate()
            ->max(DB::raw('CAST(SUBSTRING(rfq_no, 6) AS UNSIGNED)'));

        return $prefix.str_pad(($last ?? 0) + 1, 4, '0', STR_PAD_LEFT);
    }

    public static function types(): array
    {
        return ['import' => 'Import', 'export' => 'Export'];
    }

    public static function serviceTypes(): array
    {
        return ['FCL', 'LCL', 'Air', 'Truck', 'Road'];
    }

    public static function statuses(): array
    {
        return ['Draft', 'Pending', 'Win', 'Lose'];
    }

    public static function incoterms(): array
    {
        return ['EXW', 'FCA', 'FAS', 'FOB', 'CFR', 'CIF', 'CPT', 'CIP', 'DAP', 'DPU', 'DDP'];
    }

    public static function lostReasons(): array
    {
        return ['Price', 'Transit Time', 'Relationship', 'Competitor', 'Other'];
    }

    public static function currencies(): array
    {
        return ['BDT', 'USD', 'EUR', 'GBP', 'JPY', 'CNY', 'INR', 'SGD', 'AUD', 'AED'];
    }
}
