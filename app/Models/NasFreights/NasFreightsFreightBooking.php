<?php

namespace App\Models\NasFreights;

use App\Models\Concerns\HasAuditUsers;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class NasFreightsFreightBooking extends Model
{
    use HasAuditUsers;

    /** What a partial job does not take from its parent: the money of the Financial Summary stays with the parent. */
    private const NOT_COPIED_TO_PARTIAL = [
        'freight_booking_no', 'parent_booking_id', 'partial_seq',
        'buy_amount', 'buy_bdt_amount', 'sell_amount', 'sell_bdt_amount',
        'commission_amount', 'commission_exchange_rate', 'commission_bdt_amount', 'do_charge_bdt',
        'created_by', 'updated_by',
    ];

    protected $table = 'nas_freights_freight_bookings';

    protected $fillable = [
        'freight_booking_no', 'branch_id', 'rfq_id', 'rfq_no', 'job_source',
        'customer_id', 'customer_invoice_no', 'customer_invoice_date', 'agent_invoice_no',
        'salesperson_id', 'overseas_agent_id', 'shipping_carrier_id',
        'booking_date', 'service_type', 'cargo_service_type', 'incoterms', 'currency',
        'exchange_rate', 'buy_amount', 'buy_bdt_amount', 'sell_amount', 'sell_bdt_amount',
        'commission_amount', 'commission_exchange_rate', 'commission_bdt_amount', 'do_charge_bdt',
        'pol', 'pod', 'place_of_receipt', 'place_of_delivery',
        'commodity_description', 'country_of_origin', 'hs_codes',
        'vessel_name', 'voyage_no', 'move_type', 'flight_no', 'flight_date',
        'bl_no', 'mbl_mawb_no', 'mbl_mawb_date', 'hbl_hawb_no', 'hbl_hawb_date',
        'consignment_note_no', 'consignment_note_date',
        'lc_no', 'cad_no', 'tt_no', 'lc_tt_cad_no', 'rfq_tender_no', 'igm_no', 'delivery_order_no',
        'etd', 'eta', 'status', 'remarks',
    ];

    protected function casts(): array
    {
        return [
            'booking_date'             => 'date',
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
            'etd'                      => 'date',
            'eta'                      => 'date',
            'parent_booking_id'        => 'integer',
            'partial_seq'              => 'integer',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_booking_id');
    }

    public function partials(): HasMany
    {
        return $this->hasMany(self::class, 'parent_booking_id')->orderBy('partial_seq');
    }

    public function isPartial(): bool
    {
        return $this->parent_booking_id !== null;
    }

    /** The first partial is "{job no}_PJ", the next ones "{job no}_PJ1", "{job no}_PJ2", ... */
    public function partialNo(int $seq): string
    {
        return $this->freight_booking_no.'_PJ'.($seq > 1 ? $seq - 1 : '');
    }

    /** One after the highest place in use, so a number freed in the middle is not given again. */
    public function nextPartialSeq(): int
    {
        return (int) static::where('parent_booking_id', $this->id)->max('partial_seq') + 1;
    }

    public function nextPartialNo(): string
    {
        return $this->partialNo($this->nextPartialSeq());
    }

    /**
     * Copies this job as its next partial job: the job itself, its cargo rows and its LC / TT / CAD / PI / PO
     * numbers. Bills, the expense, money receipts and the Financial Summary amounts stay with this job. Call
     * inside a transaction: the parent row is locked so two users cannot get the same number.
     *
     * @throws \LogicException when this job is already a partial job
     */
    public function createPartial(): self
    {
        $parent = static::lockForUpdate()->findOrFail($this->id);

        if ($parent->isPartial()) {
            throw new \LogicException('A partial job cannot have its own partial jobs.');
        }

        $seq = $parent->nextPartialSeq();

        $partial = $parent->replicate(self::NOT_COPIED_TO_PARTIAL);
        $partial->forceFill([
            'freight_booking_no' => $parent->partialNo($seq),
            'parent_booking_id'  => $parent->id,
            'partial_seq'        => $seq,
            'created_by'         => auth()->id(),
            'updated_by'         => auth()->id(),
        ])->save();

        foreach (['items', 'paymentRefs'] as $relation) {
            $partial->{$relation}()->saveMany($parent->{$relation}()->reorder('id')->get()->map->replicate());
        }

        return $partial;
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

    public function rfq(): BelongsTo
    {
        return $this->belongsTo(NasFreightsRfq::class, 'rfq_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(NasFreightsFreightBookingItem::class, 'freight_booking_id');
    }

    /** What a new import bill row starts its quantity with: the cargo rows' quantities added up, 1 when there are none. */
    public function billQuantity(): int
    {
        return max(1, (int) $this->items->sum('quantity'));
    }

    /**
     * A job can have several bills; all but one of them carry a partial bill prefix.
     */
    public function bills(): HasMany
    {
        return $this->hasMany(NasFreightsFreightImportBookingBill::class, 'freight_booking_id')->orderBy('id');
    }

    /**
     * The job's expense. New entry keeps one per job; older entries may have more.
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(NasFreightsFreightBookingExpense::class, 'booking_id')
            ->where('booking_type', 'import')
            ->orderBy('id');
    }

    /**
     * Adding the job's first expense and changing it are separate permissions.
     */
    public static function expensePermission(bool $hasExpense): string
    {
        return $hasExpense ? 'freight.import-expense.edit' : 'freight.import-expense.create';
    }

    public function otherCosts(): HasMany
    {
        return $this->hasMany(NasFreightsFreightBookingOtherCost::class, 'freight_booking_id')->orderBy('id');
    }

    public function paymentRefs(): HasMany
    {
        return $this->hasMany(NasFreightsPaymentRef::class, 'freight_booking_id')->orderBy('id');
    }

    /** The company buying and selling rate rows, both types together. */
    public function rates(): HasMany
    {
        return $this->hasMany(NasFreightsRfqRate::class, 'freight_booking_id')->orderBy('id');
    }

    /**
     * Profit or loss of the job in BDT and, for a foreign currency booking, in that currency.
     * The costs are the buying rate, the commission, the D/O charges and the other costs.
     * Null until a selling rate is entered.
     *
     * @return array{profit_bdt: float, loss_bdt: float, profit: ?float, loss: ?float}|null
     */
    public function profitAndLoss(): ?array
    {
        if ($this->sell_bdt_amount === null) {
            return null;
        }

        $net = round(
            (float) $this->sell_bdt_amount
                - (float) $this->buy_bdt_amount
                - (float) $this->commission_bdt_amount
                - (float) $this->do_charge_bdt
                - (float) $this->otherCosts->sum('amount_bdt'),
            3,
        );
        $profit = max($net, 0.0);
        $loss = max(-$net, 0.0);
        $rate = $this->currency === 'BDT' ? 0.0 : (float) $this->exchange_rate;

        return [
            'profit_bdt' => $profit,
            'loss_bdt'   => $loss,
            'profit'     => $rate > 0 ? round($profit / $rate, 3) : null,
            'loss'       => $rate > 0 ? round($loss / $rate, 3) : null,
        ];
    }

    public static function generateFreightBookingNo(): string
    {
        $prefix = 'NASIMP'.now()->format('y');

        $last = static::where('freight_booking_no', 'like', $prefix.'%')
            ->lockForUpdate()
            ->max(DB::raw('CAST(SUBSTRING(freight_booking_no, '.(strlen($prefix) + 1).') AS UNSIGNED)'));

        return $prefix.str_pad(($last ?? 0) + 1, 4, '0', STR_PAD_LEFT);
    }

    public static function statuses(): array
    {
        return ['Draft', 'Confirmed', 'In-Transit', 'Delivered', 'Cancelled'];
    }

    /**
     * The values of `service_type`. Each one is a tab on the booking form.
     *
     * @return list<string>
     */
    public static function shipmentModes(): array
    {
        return ['Sea', 'Air', 'Road'];
    }

    /** @return list<string> */
    public static function moveTypes(): array
    {
        return ['CY-CY', 'CFS-CFS'];
    }

    /** @return list<string> */
    public static function incoterms(): array
    {
        return ['EXW', 'FCA', 'FAS', 'FOB', 'CFR', 'CIF', 'CPT', 'CIP', 'DAP', 'DPU', 'DDP'];
    }

    /** @return list<string> */
    public static function currencies(): array
    {
        return ['BDT', 'USD', 'EUR', 'GBP', 'JPY', 'CNY', 'INR', 'SGD', 'AUD', 'AED'];
    }

    /** @return list<string> */
    public static function weightUnits(): array
    {
        return ['KG', 'MT', 'LB'];
    }

    public static function etdLabel(string $mode): string
    {
        return match ($mode) {
            'Sea'   => 'Shipped on Board / ETD',
            'Air'   => 'Flight Departure / ETD',
            default => 'ETD',
        };
    }

    /**
     * The header columns a mode's tab fills in, in screen order, with their labels.
     *
     * @return array<string, string>
     */
    public static function modeFieldLabels(string $mode): array
    {
        return match ($mode) {
            'Sea' => [
                'mbl_mawb_no'         => 'MBL No',
                'mbl_mawb_date'       => 'MBL Date',
                'hbl_hawb_no'         => 'HBL No',
                'hbl_hawb_date'       => 'HBL Date',
                'shipping_carrier_id' => 'Shipping Line / Carrier',
                'vessel_name'         => 'Vessel Name',
                'voyage_no'           => 'Voyage No',
                'move_type'           => 'Type of Move',
            ],
            'Air' => [
                'mbl_mawb_no'         => 'MAWB No',
                'mbl_mawb_date'       => 'MAWB Date',
                'hbl_hawb_no'         => 'HAWB No',
                'hbl_hawb_date'       => 'HAWB Date',
                'shipping_carrier_id' => 'Airline',
                'flight_no'           => 'Flight No',
                'flight_date'         => 'Flight Date',
            ],
            'Road' => [
                'consignment_note_no'   => 'Consignment Note / LR No',
                'consignment_note_date' => 'Consignment Note / LR Date',
                'shipping_carrier_id'   => 'Transporter',
            ],
            // An older booking saved as Handling or Other has no tab.
            default => [],
        };
    }

    /**
     * Every header column that belongs to a tab, whichever the mode.
     *
     * @return list<string>
     */
    public static function allModeFields(): array
    {
        return array_keys(array_merge(...array_map(
            static fn (string $mode) => static::modeFieldLabels($mode),
            static::shipmentModes(),
        )));
    }

    /**
     * The cargo row columns of a mode's tab, in screen order, with their headings.
     * `size` is the container size of a container row and the package type of a package row.
     *
     * @return array<string, string>
     */
    public static function cargoColumns(string $mode): array
    {
        $weights = ['net_weight' => 'Net Weight', 'gross_weight' => 'Gross Weight'];
        $measures = ['weight_unit' => 'Wt Unit', 'volume_cbm' => 'CBM', 'cargo_type' => 'Cargo Type', 'special_handling' => 'Special Handling'];
        $rows = ['item_type' => 'Item Type', 'quantity' => 'Qty', 'size' => 'Container Size / Pkg'];
        $inside = ['package_qty' => 'Pkg Qty', 'package_unit' => 'Pkg Unit'];

        return match ($mode) {
            'Air'   => ['package_type' => 'Package Unit', 'quantity' => 'PKGS / PCS'] + $weights + ['chargeable_weight' => 'Chargeable Weight'] + $measures,
            'Road'  => $rows + ['vehicle_size' => 'Vehicle Size'] + $inside + $weights + $measures,
            default => $rows + $inside + ['container_no' => 'Container No', 'seal_no' => 'Seal No'] + $weights + $measures,
        };
    }

    /**
     * The header fields of the view page: the mode's own, plus any other that holds a value.
     *
     * @return array<string, string>
     */
    public function modeFieldsToShow(): array
    {
        $everyLabel = static::modeFieldLabels('Sea') + static::modeFieldLabels('Road') + static::modeFieldLabels('Air');

        return static::modeFieldLabels($this->service_type)
            + array_filter($everyLabel, fn (string $field) => filled($this->{$field}), ARRAY_FILTER_USE_KEY);
    }

    /**
     * The cargo columns of the view page: the mode's own, plus any other that an older row has a value in.
     *
     * @return array<string, string>
     */
    public function cargoColumnsToShow(): array
    {
        $columns = static::cargoColumns($this->service_type);
        // The view page writes the unit after each weight.
        unset($columns['weight_unit']);
        $others = [
            'item_type'         => ['Item Type', fn ($item) => $item->item_type === 'container'],
            'size'              => ['Container Size', fn ($item) => filled($item->container_size)],
            'package_qty'       => ['Pkg Qty', fn ($item) => filled($item->package_qty)],
            'container_no'      => ['Container No', fn ($item) => filled($item->container_no)],
            'seal_no'           => ['Seal No', fn ($item) => filled($item->seal_no)],
            'vehicle_size'      => ['Vehicle Size', fn ($item) => filled($item->vehicle_size)],
            'chargeable_weight' => ['Chargeable Weight', fn ($item) => filled($item->chargeable_weight)],
        ];

        foreach ($others as $column => [$heading, $hasValue]) {
            if (! isset($columns[$column]) && $this->items->contains($hasValue)) {
                $columns[$column] = $heading;
            }
        }

        return $columns;
    }

    /**
     * The header columns an RFQ and a job share: a job starts with the RFQ's values (plan 058).
     *
     * @return list<string>
     */
    public static function rfqCopiedFields(): array
    {
        return [
            'customer_id', 'salesperson_id', 'overseas_agent_id', 'shipping_carrier_id', 'incoterms',
            'cargo_service_type', 'pol', 'pod', 'place_of_receipt', 'place_of_delivery', 'commodity_description', 'remarks',
            'etd', 'eta', 'rfq_tender_no', 'lc_tt_cad_no', 'customer_invoice_no', 'customer_invoice_date',
            'agent_invoice_no', 'vessel_name', 'voyage_no', 'move_type', 'flight_no', 'flight_date',
            'mbl_mawb_no', 'mbl_mawb_date', 'hbl_hawb_no', 'hbl_hawb_date',
            'consignment_note_no', 'consignment_note_date', 'igm_no', 'delivery_order_no',
            'buy_amount', 'buy_bdt_amount', 'sell_amount', 'sell_bdt_amount',
            'commission_amount', 'commission_exchange_rate', 'commission_bdt_amount', 'do_charge_bdt',
        ];
    }

    /**
     * An RFQ still mixes the load type into its service type.
     *
     * @return array{string, ?string} the shipment mode and the cargo service type
     */
    public static function fromRfqServiceType(?string $serviceType): array
    {
        return match ($serviceType) {
            'FCL', 'LCL'    => ['Sea', $serviceType],
            'Air'           => ['Air', null],
            'Truck', 'Road' => ['Road', null],
            default         => ['Sea', null],
        };
    }
}
