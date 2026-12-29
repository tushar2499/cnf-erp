<?php

namespace App\Models\NasFreights;

use App\Models\Concerns\HasAuditUsers;
use App\Models\Employee;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class NasFreightsFreightExportBooking extends Model
{
    use HasAuditUsers;

    /**
     * The five parts of a Party Document in screen order: part key => label.
     * The Party Invoice part lives in the party invoice table, the other four in the documents table.
     *
     * @var array<string, string>
     */
    public const PARTY_DOCUMENT_PARTS = [
        'party_invoice'                                        => 'Party Invoice',
        NasFreightsFreightExportBookingDocument::EXPORT_BL     => 'Export B/L',
        NasFreightsFreightExportBookingDocument::HAWB_HBL      => 'HAWB/HBL',
        NasFreightsFreightExportBookingDocument::EXP           => 'EXP',
        NasFreightsFreightExportBookingDocument::SHIPPING_BILL => 'S.B.',
    ];

    protected $table = 'nas_freights_freight_export_bookings';

    protected $fillable = [
        'export_booking_no', 'branch_id',
        'customer_id', 'party_bill_ref_no', 'party_bill_date',
        'salesperson_id', 'overseas_agent_id', 'shipping_carrier_id',
        'booking_date', 'service_type', 'incoterms', 'currency', 'exchange_rate',
        'pol', 'pod', 'place_of_receipt', 'place_of_delivery',
        'commodity_description', 'hs_codes', 'vessel_name', 'voyage_no', 'booking_note_no',
        'transport_doc_type', 'transport_doc_no', 'transport_doc_date',
        'lc_no',
        'etd', 'eta', 'status', 'remarks', 'transport_amount',
    ];

    protected function casts(): array
    {
        return [
            'booking_date'       => 'date',
            'party_bill_date'    => 'date',
            'hs_codes'           => 'array',
            'exchange_rate'      => 'decimal:4',
            'etd'                => 'date',
            'eta'                => 'date',
            'transport_doc_date' => 'date',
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

    public function items(): HasMany
    {
        return $this->hasMany(NasFreightsFreightExportBookingItem::class, 'export_booking_id');
    }

    public function partyInvoices(): HasMany
    {
        return $this->hasMany(NasFreightsFreightExportBookingPartyInvoice::class, 'export_booking_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(NasFreightsFreightExportBookingDocument::class, 'export_booking_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * The saved rows of one document type (Export B/L, HAWB/HBL, EXP or S.B.), in typed order.
     *
     * @return Collection<int, NasFreightsFreightExportBookingDocument>
     */
    public function documentsOfType(string $type): Collection
    {
        return $this->documents->where('doc_type', $type)->values();
    }

    /**
     * The Party Documents of this booking, in order. Each one holds the five parts that belong
     * together: Party Invoice, Export B/L, HAWB/HBL, EXP and S.B. A part with no row is
     * `['no' => null, 'date' => null]`.
     *
     * Rows are grouped by `party_document_no`. A row whose place is already taken (same number,
     * same part) moves to the next number where that part is free, so no row is ever hidden.
     * The result is renumbered 1, 2, 3 without gaps.
     *
     * @return Collection<int, array<string, array{no: ?string, date: ?CarbonInterface}>>
     */
    public function partyDocuments(): Collection
    {
        $slots = [];

        $place = function (string $part, int $number, ?string $no, ?CarbonInterface $date) use (&$slots): void {
            $number = max(1, $number);

            while (isset($slots[$number][$part])) {
                $number++;
            }

            $slots[$number][$part] = ['no' => $no, 'date' => $date];
        };

        foreach ($this->partyInvoices as $invoice) {
            $place('party_invoice', (int) $invoice->party_document_no, $invoice->invoice_no, $invoice->invoice_date);
        }

        foreach ($this->documents as $document) {
            if (array_key_exists($document->doc_type, self::PARTY_DOCUMENT_PARTS)) {
                $place($document->doc_type, (int) $document->party_document_no, $document->doc_no, $document->doc_date);
            }
        }

        ksort($slots);

        return collect(array_values($slots))->map(fn (array $slot) => collect(self::PARTY_DOCUMENT_PARTS)
            ->map(fn (string $label, string $part) => $slot[$part] ?? ['no' => null, 'date' => null])
            ->all());
    }

    /**
     * The numbers of one document type joined with ", " (rows without a number left out, each
     * number once), cut to $limit characters when $limit is above 0.
     */
    public function documentNumbers(string $type, int $limit = 0): string
    {
        $numbers = $this->documentsOfType($type)->pluck('doc_no')->filter()->unique()->implode(', ');

        return $limit > 0 ? mb_substr($numbers, 0, $limit) : $numbers;
    }

    /**
     * The dates of one document type (rows without a date left out), formatted and joined with
     * ", ", each date once.
     */
    public function documentDates(string $type, string $format = 'd.m.Y'): string
    {
        return $this->documentsOfType($type)
            ->filter(fn ($document) => $document->doc_date !== null)
            ->map(fn ($document) => $document->doc_date->format($format))
            ->unique()
            ->implode(', ');
    }

    public function transportItems(): HasMany
    {
        return $this->hasMany(NasFreightsFreightExportBookingTransportItem::class, 'export_booking_id');
    }

    public function bills(): HasMany
    {
        return $this->hasMany(NasFreightsFreightExportBookingBill::class, 'export_booking_id');
    }

    public function expense(): HasOne
    {
        return $this->hasOne(NasFreightsFreightExportBookingExpense::class, 'booking_id');
    }

    public static function generateExportBookingNo(): string
    {
        $serialOffset = 9; // NASEXP(6) + YY(2) + 1-based offset

        $last = static::lockForUpdate()
            ->where('export_booking_no', 'REGEXP', '^NASEXP[0-9]{2}[0-9]+$')
            ->max(DB::raw('CAST(SUBSTRING(export_booking_no, '.$serialOffset.') AS UNSIGNED)'));

        return 'NASEXP'.now()->format('y').str_pad(($last ?? 0) + 1, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Raw ORDER BY for Yajra `orderColumn()`; `$1` is replaced by the requested direction.
     *
     * Sorts by the number after "NASEXP" (spaces ignored), then by full text.
     * Job numbers in any other format get number 0.
     */
    public static function jobNumberOrderSql(): string
    {
        return 'CASE WHEN REPLACE(export_booking_no, \' \', \'\') LIKE \'NASEXP%\''
            .' THEN CAST(SUBSTR(REPLACE(export_booking_no, \' \', \'\'), 7) AS UNSIGNED)'
            .' ELSE 0 END $1, export_booking_no $1';
    }

    public static function statuses(): array
    {
        return ['Draft', 'Confirmed', 'In-Transit', 'Delivered', 'Cancelled'];
    }

    /**
     * The Service Type/Mode values a booking/job can be given. Bookings saved earlier may hold
     * another value (FCL, Handling, Road); it stays valid for that booking only.
     *
     * @return array<int, string>
     */
    public static function serviceTypes(): array
    {
        return ['Air', 'Sea', 'By Road', 'Others'];
    }
}
