<?php

namespace App\Models\NasFreights;

use App\Models\Concerns\HasAuditUsers;
use App\Models\Employee;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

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

    /** A year's NF_EX series starts at the number after this one. */
    private const SERIAL_BASE = 800000;

    /** The end of a partial job's number: "_PJ", "_PJ1", ... or the older "-PJ1". */
    private const PARTIAL_SUFFIX = '[_-]PJ(\d*)';

    /** What a partial job does not take from its parent. The transport amount belongs to the transport rows. */
    private const NOT_COPIED_TO_PARTIAL = [
        'export_booking_no', 'parent_booking_id', 'partial_seq', 'transport_amount', 'created_by', 'updated_by',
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
            'parent_booking_id'  => 'integer',
            'partial_seq'        => 'integer',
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

    /**
     * Linked to a parent job, or numbered like a partial job without that link (old records).
     */
    public function isPartial(): bool
    {
        return $this->parent_booking_id !== null
            || preg_match('/'.self::PARTIAL_SUFFIX.'$/i', (string) $this->export_booking_no) === 1;
    }

    /**
     * The ids of the parent job and all its linked partial jobs.
     *
     * @return array<int, int>
     */
    public function familyIds(): array
    {
        $rootId = $this->parent_booking_id ?? $this->id;

        return static::where('id', $rootId)->orWhere('parent_booking_id', $rootId)->pluck('id')->all();
    }

    /** The first partial is "{job no}_PJ", the next ones "{job no}_PJ1", "{job no}_PJ2", ... */
    public function partialNo(int $seq): string
    {
        return $this->export_booking_no.'_PJ'.($seq > 1 ? $seq - 1 : '');
    }

    /**
     * One after the highest place in use: of the linked partials, and of any job numbered after this
     * one, so an old unlinked number is never given twice.
     */
    public function nextPartialSeq(): int
    {
        $highest = (int) static::where('parent_booking_id', $this->id)->max('partial_seq');
        $pattern = '/^'.preg_quote((string) $this->export_booking_no, '/').self::PARTIAL_SUFFIX.'$/i';

        foreach (static::where('export_booking_no', 'like', $this->export_booking_no.'%')->pluck('export_booking_no') as $number) {
            if (preg_match($pattern, $number, $match) === 1) {
                $highest = max($highest, $match[1] === '' ? 1 : ((int) $match[1]) + 1);
            }
        }

        return $highest + 1;
    }

    public function nextPartialNo(): string
    {
        return $this->partialNo($this->nextPartialSeq());
    }

    /**
     * Copies this job as its next partial job: the job itself, its containers and packages, and its Party
     * Documents. Bills, the expense, transport rows and money receipts stay with this job. Call inside a
     * transaction: the parent row is locked so two users cannot get the same number.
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
            'export_booking_no' => $parent->partialNo($seq),
            'parent_booking_id' => $parent->id,
            'partial_seq'       => $seq,
            'created_by'        => auth()->id(),
            'updated_by'        => auth()->id(),
        ])->save();

        foreach (['items', 'partyInvoices', 'documents'] as $relation) {
            $partial->{$relation}()->saveMany($parent->{$relation}()->reorder('id')->get()->map->replicate());
        }

        return $partial;
    }

    /**
     * The numbers the partial jobs take when this job's number becomes $newNo: the linked ones and those
     * numbered after the old number, each keeping its own end.
     *
     * @return Collection<int, string> booking id => new number
     */
    public function partialRenames(string $newNo): Collection
    {
        $pattern = '/^'.preg_quote((string) $this->export_booking_no, '/').self::PARTIAL_SUFFIX.'$/i';

        return static::whereKeyNot($this->id)
            ->where(fn (Builder $query) => $query->where('parent_booking_id', $this->id)
                ->orWhere('export_booking_no', 'like', $this->export_booking_no.'%'))
            ->get(['id', 'parent_booking_id', 'partial_seq', 'export_booking_no'])
            ->filter(fn (self $other) => $other->parent_booking_id === $this->id || preg_match($pattern, $other->export_booking_no) === 1)
            ->mapWithKeys(fn (self $partial) => [$partial->id => $newNo.$partial->partialSuffix()]);
    }

    /** The "_PJ" end of a partial job, or the one its place under the parent gives. */
    private function partialSuffix(): string
    {
        if (preg_match('/'.self::PARTIAL_SUFFIX.'$/i', (string) $this->export_booking_no, $found) === 1) {
            return $found[0];
        }

        return '_PJ'.($this->partial_seq > 1 ? $this->partial_seq - 1 : '');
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

    /**
     * The next Booking/Job No of a branch, NF_EX{code}-{year}-{serial}: one series per branch per
     * year. A suffix such as "_PJ1" is ignored, and the branch's numbers in the older NASEXP{yy}
     * series count as already used.
     *
     * Pass $lock inside the saving transaction, so two saves cannot get the same number.
     */
    public static function generateExportBookingNo(int $branchId, bool $lock = false): string
    {
        $branch = NasFreightsBranch::find($branchId);
        $code = $branch?->export_job_code ?: $branch?->code ?: 'XX';
        $year = now()->format('Y');
        $prefix = "NF_EX{$code}-{$year}-";

        $used = static::highestSerial(static::query(), $prefix, $lock);
        $usedBefore = static::highestSerial(static::where('branch_id', $branchId), 'NASEXP'.substr($year, -2), $lock);

        return $prefix.(max($used, self::SERIAL_BASE + $usedBefore) + 1);
    }

    /**
     * The highest serial written right after $prefix in the numbers of $query; 0 when there is none.
     */
    private static function highestSerial(Builder $query, string $prefix, bool $lock): int
    {
        return (int) $query->where('export_booking_no', 'like', $prefix.'%')
            ->when($lock, fn (Builder $q) => $q->lockForUpdate())
            ->pluck('export_booking_no')
            ->map(fn (string $no) => preg_match('/^'.preg_quote($prefix, '/').'(\d+)/i', $no, $match) ? (int) $match[1] : 0)
            ->max();
    }

    /**
     * Raw ORDER BY for Yajra `orderColumn()`; `$1` is replaced by the requested direction.
     *
     * NF_EX numbers rank above NASEXP ones, which rank above any other format. NF_EX sorts by year
     * and serial (the branch code is skipped), NASEXP by the number after "NASEXP" (spaces ignored).
     */
    public static function jobNumberOrderSql(): string
    {
        $isNew = "export_booking_no LIKE 'NF_EX%-%'";
        $isOld = "REPLACE(export_booking_no, ' ', '') LIKE 'NASEXP%'";

        return "CASE WHEN {$isNew} THEN 2 WHEN {$isOld} THEN 1 ELSE 0 END \$1, "
            ."CASE WHEN {$isNew} THEN SUBSTR(export_booking_no, INSTR(export_booking_no, '-') + 1) ELSE '' END \$1, "
            ."CASE WHEN {$isOld} THEN CAST(SUBSTR(REPLACE(export_booking_no, ' ', ''), 7) AS UNSIGNED) ELSE 0 END \$1, "
            .'export_booking_no $1';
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
