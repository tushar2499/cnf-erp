<?php

namespace App\Models\Chevron;

use App\Models\Concerns\HasAuditUsers;
use App\Services\Chevron\BillHeaderFields;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ChevronJob extends Model
{
    use HasAuditUsers;

    public const CATEGORY_REGULAR = 'regular';

    public const CATEGORY_TRANSPORT = 'transport';

    /** Job number series per category: CF_IMCTG-2026-100001 for a regular job, TR_IMCTG-2026-200001 for a transport job. */
    private const SERIES = [
        self::CATEGORY_REGULAR   => 'CF',
        self::CATEGORY_TRANSPORT => 'TR',
    ];

    /** Remark of a job registered from an old bill file (context/plans/046). The job import fills such a job in. */
    public const REGISTERED_FROM_BILL = 'Registered from old bill file';

    /**
     * Line relations of the job form (context/plans/049), each with the job columns it splits into lines and
     * the decimal places the database keeps. A job column always holds the total of its lines.
     */
    public const LINE_SCALES = [
        'packings'         => ['pack_quantity' => 3, 'gross_weight' => 3, 'net_weight' => 3, 'chargeable_weight' => 3],
        'assessableValues' => ['assessable_value' => 2],
    ];

    protected $fillable = [
        'job_no', 'branch_id', 'service_id', 'job_type_id', 'job_category', 'port_id', 'country_of_origin', 'job_date',
        'customer_id', 'party_name', 'party_address',
        'supplier_id',
        'item_id', 'goods_name', 'pack_quantity', 'pack_unit',
        'copy_doc_received_date', 'original_doc_received_date', 'eta_date',
        'hbi_hawb_no', 'hbi_hawb_date',
        'gross_weight', 'gross_weight_unit', 'net_weight', 'chargeable_weight',
        'be_no', 'be_date', 'lc_no', 'lc_date', 'lca_no', 'lca_date', 'po_no', 'mate_code',
        'bl_no', 'bl_date', 'mbl_mawb_no', 'mbl_mawb_date', 'invoice_no', 'invoice_date',
        'lading_no', 'lading_date', 'flight_no', 'flight_date',
        'vessel_name', 'boyge_no', 'vessel_etb_agent', 'al_no', 'sailed_no',
        'arrived_date', 'common_lading_date', 'w_rent_due_date',
        'berthing', 'berthing_date', 'shed_no', 'yard_no',
        'rot_no', 'bl_weight_measurement', 'jetty_sarker_name', 'contact_no', 'unit_no',
        'port_bill_amount', 'port_bill_date', 'labour_bill_amount', 'labour_bill_date',
        'etb_date', 'shipping_charge', 'transport_name', 'transport_no', 'delivery_date', 'remarks',
        'consignee_name', 'consignee_address', 'agent_name', 'agent_address',
        'container_no', 'commodity', 'no_of_container', 'pol', 'destination', 'etd_date',
        'received_amount', 'due_amount', 'assessable_value',
        'currency_type', 'currency_rate', 'assessable_value_bdt',
        'be_efr_no',
        'pickup_charge_1', 'pickup_charge_2',
        'cnf_charge_1', 'cnf_charge_2',
        'stuffing_charge_1', 'stuffing_charge_2',
        'carrier_bill_1', 'carrier_bill_2',
        'mbl_free_1', 'mbl_free_2',
        'hbl_charge_1', 'hbl_charge_2',
        'ps_to_agent_1', 'ps_to_agent_2',
        'ps_to_b_co_1', 'ps_to_b_co_2',
        'noc_charge_1', 'noc_charge_2',
        'other_charge_1', 'other_charge_2',
        'invoice_value_1', 'invoice_value_2',
        'duty_rate', 'duty_amount',
        'ait_rate', 'ait_amount',
        'sup_tax_rate', 'sup_tax_amount',
        'vat_rate', 'vat_amount',
        'rd_rate', 'rd_amount',
        'atv_rate', 'atv_amount',
        'df_vat_rate', 'df_vat_amount',
        'other_rate', 'other_amount',
        'total_payable_1', 'total_payable_2',
        'comm_discount_pct', 'comm_discount_1', 'comm_discount_2',
        'net_payable_1', 'net_payable_2',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'job_date'                   => 'date',
            'copy_doc_received_date'     => 'date',
            'original_doc_received_date' => 'date',
            'eta_date'                   => 'date',
            'hbi_hawb_date'              => 'date',
            'be_date'                    => 'date',
            'lc_date'                    => 'date',
            'lca_date'                   => 'date',
            'bl_date'                    => 'date',
            'mbl_mawb_date'              => 'date',
            'invoice_date'               => 'date',
            'lading_date'                => 'date',
            'flight_date'                => 'date',
            'arrived_date'               => 'date',
            'common_lading_date'         => 'date',
            'w_rent_due_date'            => 'date',
            'berthing_date'              => 'date',
            'port_bill_date'             => 'date',
            'labour_bill_date'           => 'date',
            'etb_date'                   => 'date',
            'delivery_date'              => 'date',
            'etd_date'                   => 'date',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(ChevronBranch::class, 'branch_id');
    }

    public function service()
    {
        return $this->belongsTo(ChevronService::class, 'service_id');
    }

    public function jobType()
    {
        return $this->belongsTo(ChevronJobType::class, 'job_type_id');
    }

    public function port()
    {
        return $this->belongsTo(ChevronPort::class, 'port_id');
    }

    public function customer()
    {
        return $this->belongsTo(ChevronCustomer::class, 'customer_id');
    }

    public function item()
    {
        return $this->belongsTo(ChevronItem::class, 'item_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(ChevronSupplier::class, 'supplier_id');
    }

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_job_id');
    }

    public function partials()
    {
        return $this->hasMany(self::class, 'parent_job_id')->orderBy('partial_seq');
    }

    public function packings(): HasMany
    {
        return $this->hasMany(ChevronJobPacking::class, 'job_id')->orderBy('id');
    }

    public function assessableValues(): HasMany
    {
        return $this->hasMany(ChevronJobAssessableValue::class, 'job_id')->orderBy('id');
    }

    public function cargoLines(): HasMany
    {
        return $this->hasMany(ChevronJobCargoLine::class, 'job_id')->orderBy('id');
    }

    /**
     * The cargo lines the job form shows (context/plans/091): the saved ones, else one container line made of
     * the two job columns.
     *
     * @return Collection<int, ChevronJobCargoLine>
     */
    public function formCargoLines(): Collection
    {
        $saved = $this->cargoLines()->get();

        return $saved->isNotEmpty() ? $saved->toBase() : collect([$this->cargoLines()->make([
            'load_type'    => ChevronJobCargoLine::CONTAINER,
            'quantity'     => $this->wholeContainerCount(),
            'container_no' => $this->container_no,
        ])]);
    }

    /**
     * The containers that a charge per container counts (context/plans/093): the quantities of the job's container
     * lines, else the container count column when it is a whole number. Null when the job does not say. A partial job
     * is read from its own lines and count only: a part shipment may hold fewer containers than its parent.
     */
    public function containerCount(): ?int
    {
        $quantities = $this->cargoLines->where('load_type', ChevronJobCargoLine::CONTAINER)->pluck('quantity')->filter();

        return $quantities->isNotEmpty() ? (int) $quantities->sum() : $this->wholeContainerCount();
    }

    /**
     * The job's containers by size and kind, such as ['40 Feet DRY' => 5], from its container lines. The size is the
     * number the type name starts with, and RF or HR in the name is a reefer. Empty when a line with a quantity has
     * no type that says the size, so a part of the containers is never shown as all of them.
     *
     * @return array<string, int>
     */
    public function containerSizes(): array
    {
        $sizes = [];

        foreach ($this->cargoLines->where('load_type', ChevronJobCargoLine::CONTAINER) as $line) {
            if (! $line->quantity) {
                continue;
            }

            $type = (string) $line->cargoType?->name;

            if (preg_match('/^\s*(\d+)/', $type, $size) !== 1) {
                return [];
            }

            $label = $size[1].' Feet '.(preg_match('/RF|HR/i', $type) ? 'REEFER' : 'DRY');
            $sizes[$label] = ($sizes[$label] ?? 0) + $line->quantity;
        }

        return $sizes;
    }

    /**
     * The job's containers by size in feet, such as [20 => 2, 40 => 1], dry and reefer together (context/plans/106):
     * from its container lines, else from the load note of its own Pack Unit ("PLTS-1X20/1X40,FCL."). Empty when
     * neither says the sizes, and when the note's total is not the container count the job states.
     *
     * @return array<int, int>
     */
    public function containersBySize(): array
    {
        $this->loadMissing('cargoLines.cargoType');
        $sizes = [];

        foreach ($this->containerSizes() as $label => $count) {
            $sizes[(int) $label] = ($sizes[(int) $label] ?? 0) + $count;
        }

        if ($sizes === []) {
            // The saved unit: a print may show a part job with its parent's unit, and the containers are not shared.
            preg_match_all('/(\d+)\s*X\s*(20|40|45)(?!\d)/i', (string) $this->getRawOriginal('pack_unit'), $notes, PREG_SET_ORDER);

            foreach ($notes as [, $count, $size]) {
                $sizes[(int) $size] = ($sizes[(int) $size] ?? 0) + (int) $count;
            }

            $stated = $this->containerCount() ?? $this->textContainerCount();

            if ($stated !== null && (string) $stated !== (string) array_sum($sizes)) {
                return [];
            }
        }

        ksort($sizes);

        return $sizes;
    }

    /**
     * The billing case the job's cargo points to (context/plans/093): FCL for containers, LCL for LCL lines only.
     */
    public function loadCase(): ?string
    {
        if ($this->containerCount() !== null) {
            return 'FCL';
        }

        return $this->cargoLines->contains('load_type', ChevronJobCargoLine::LCL) ? 'LCL' : null;
    }

    private function wholeContainerCount(): ?int
    {
        return preg_match('/^[1-9]\d{0,8}$/', (string) $this->no_of_container) ? (int) $this->no_of_container : null;
    }

    /**
     * A container count typed as text before cargo lines existed (2x40), else null.
     */
    public function textContainerCount(): ?string
    {
        $count = (string) $this->no_of_container;

        return $count === '' || ctype_digit($count) ? null : $count;
    }

    /**
     * The two job columns the cargo lines add up to. LCL lines add to neither. A text count stays until a
     * container quantity replaces it.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array{no_of_container: ?string, container_no: ?string}
     */
    public function cargoTotals(array $lines): array
    {
        $containers = collect($lines)->where('load_type', ChevronJobCargoLine::CONTAINER);
        $quantities = $containers->pluck('quantity')->filter();

        return [
            'no_of_container' => $quantities->isEmpty() ? $this->textContainerCount() : (string) $quantities->sum(),
            'container_no'    => $containers->pluck('container_no')->filter()->implode(', ') ?: null,
        ];
    }

    /**
     * The total of the filled values, or null when none is filled.
     *
     * @param  array<int, mixed>  $values
     */
    public static function totalOf(array $values, int $scale): ?float
    {
        $filled = array_filter($values, fn (mixed $value) => $value !== null && $value !== '');

        return $filled === [] ? null : round(array_sum(array_map(floatval(...), $filled)), $scale);
    }

    /**
     * The lines the job form shows: the saved ones while they add up to the job columns, else one line made
     * of the columns. So a job without lines (imported, or saved before lines existed) and a total changed
     * outside the form both show what the job holds.
     *
     * @param  'packings'|'assessableValues'  $relation
     * @return Collection<int, Model>
     */
    public function formLines(string $relation): Collection
    {
        $scales = self::LINE_SCALES[$relation];
        $saved = $this->{$relation}()->get();

        return $saved->isNotEmpty() && $this->linesAddUp($saved, $scales)
            ? $saved->toBase()
            : collect([$this->{$relation}()->make($this->only(array_keys($scales)))]);
    }

    /**
     * Keep the saved lines adding up to the job columns. Whatever writes only the columns (the job imports, a
     * form without lines) calls this after saving: lines that no longer add up become one line made of the
     * columns, or none when the columns are empty.
     */
    public function syncLinesWithTotals(): void
    {
        foreach (self::LINE_SCALES as $relation => $scales) {
            if ($this->linesAddUp($this->{$relation}()->get(), $scales)) {
                continue;
            }

            $line = array_filter($this->only(array_keys($scales)), fn (mixed $value) => $value !== null && $value !== '');
            $this->replaceLines([$relation => $line === [] ? [] : [$line]]);
        }
    }

    /**
     * @param  Collection<int, Model>  $lines
     * @param  array<string, int>  $scales
     */
    private function linesAddUp(Collection $lines, array $scales): bool
    {
        return collect($scales)->every(
            fn (int $scale, string $column) => self::totalOf($lines->pluck($column)->all(), $scale) === self::totalOf([$this->getAttribute($column)], $scale)
        );
    }

    /**
     * Replace the saved lines. A relation that is not given keeps its lines.
     *
     * @param  array<string, list<array<string, mixed>>>  $lines  keyed by relation name
     */
    public function replaceLines(array $lines): void
    {
        foreach ($lines as $relation => $rows) {
            $this->{$relation}()->delete();
            $this->{$relation}()->createMany($rows);
        }
    }

    public function isPartial(): bool
    {
        return $this->parent_job_id !== null;
    }

    /**
     * Keeps what an uploaded paper bill says about this job in the job's blank fields (context/plans/131). A filled field
     * is never changed, a text of only zeros and dashes says nothing, and a partial job does not repeat its main job's
     * value.
     *
     * @param  array<string, ?string>  $values  texts and dates (Y-m-d) by job column
     */
    public function fillBlanksFromBill(array $values): void
    {
        $shown = BillHeaderFields::jobWithParentValues($this);
        $filled = [];

        foreach ($values as $column => $value) {
            $value = mb_substr(trim((string) $value), 0, 255);
            $current = $shown->{$column} instanceof CarbonInterface ? $shown->{$column}->format('Y-m-d') : trim((string) $shown->{$column});

            if (blank($this->{$column}) && preg_match('/[^0\s.\-]/u', $value) === 1 && mb_strtoupper($current) !== mb_strtoupper($value)) {
                $filled[$column] = $value;
            }
        }

        $this->saveWithAudit($filled);
    }

    /**
     * Only the job's own branch may delete it, also when the active branch is the main branch. Editing it,
     * changing its number and making a partial of it follow isOpenToBranch.
     */
    public function belongsToBranch(int $branchId): bool
    {
        return (int) $this->branch_id === $branchId;
    }

    /**
     * Jobs a branch may see, and put a job expense or a bill on: its own, or every job for the main branch.
     */
    public function scopeOpenToBranch(Builder $query, int $branchId): void
    {
        if (! ChevronBranch::isMain($branchId)) {
            $query->where('branch_id', $branchId);
        }
    }

    /**
     * The same rule as scopeOpenToBranch, for one job.
     */
    public function isOpenToBranch(int $branchId): bool
    {
        return $this->belongsToBranch($branchId) || ChevronBranch::isMain($branchId);
    }

    /**
     * A partial job, linked to its parent or numbered "_PJ" like the imported ones without that link. Its number
     * cannot be changed by itself: it follows the parent's (context/plans/072).
     */
    public function followsParentNumber(): bool
    {
        return $this->isPartial() || preg_match('/_PJ\d*$/i', (string) $this->job_no) === 1;
    }

    /**
     * First partial is "{job_no}_PJ", the next ones are "{job_no}_PJ1", "{job_no}_PJ2", ...
     */
    public function partialJobNo(int $seq): string
    {
        return $this->job_no.'_PJ'.($seq > 1 ? $seq - 1 : '');
    }

    /**
     * Sequence of the next partial job. Looks at the linked partials and also at any job number that
     * already uses this job's "_PJ" pattern (imported partials may have no parent link), so the next
     * number always continues after the highest one in use.
     */
    public function nextPartialSeq(): int
    {
        $highest = (int) static::where('parent_job_id', $this->id)->max('partial_seq');
        $pattern = '/^'.preg_quote($this->job_no, '/').'_PJ(\d*)$/';

        $usedJobNos = static::where('job_no', 'like', $this->job_no.'_PJ%')->pluck('job_no');

        foreach ($usedJobNos as $usedJobNo) {
            if (preg_match($pattern, $usedJobNo, $match)) {
                $highest = max($highest, $match[1] === '' ? 1 : ((int) $match[1]) + 1);
            }
        }

        $seq = $highest + 1;
        $old = ChevronJobNumberChange::reserved($this->job_no.'_PJ');

        while (isset($old[ChevronJobNumberChange::key($this->partialJobNo($seq))]) || static::where('job_no', $this->partialJobNo($seq))->exists()) {
            $seq++;
        }

        return $seq;
    }

    public function nextPartialJobNo(): string
    {
        return $this->partialJobNo($this->nextPartialSeq());
    }

    /**
     * Clone this job as its next partial job. The job row and its lines are copied (no bills, no expenses).
     * Call inside a DB transaction.
     *
     * @throws \LogicException when this job is already a partial job
     */
    public function createPartialJob(): self
    {
        $parent = static::lockForUpdate()->findOrFail($this->id);

        if ($parent->isPartial()) {
            throw new \LogicException('A partial job cannot have its own partial jobs.');
        }

        $seq = $parent->nextPartialSeq();

        $partial = $parent->replicate(['job_no', 'parent_job_id', 'partial_seq', 'created_by', 'updated_by']);
        $partial->forceFill([
            'job_no'        => $parent->partialJobNo($seq),
            'parent_job_id' => $parent->id,
            'partial_seq'   => $seq,
            'created_by'    => auth()->id(),
            'updated_by'    => auth()->id(),
        ]);
        $partial->save();

        foreach (self::LINE_SCALES as $relation => $scales) {
            $partial->{$relation}()->createMany($parent->{$relation}()->get()->map->only(array_keys($scales))->all());
        }
        $partial->syncLinesWithTotals();
        $partial->cargoLines()->createMany($parent->cargoLines()->get()->map->only(ChevronJobCargoLine::COLUMNS)->all());

        return $partial;
    }

    /**
     * @return list<string>
     */
    public static function categories(): array
    {
        return [self::CATEGORY_REGULAR, self::CATEGORY_TRANSPORT];
    }

    /**
     * A TR_ job number is a transport job. Anything else is a regular job.
     */
    public static function categoryForJobNo(string $jobNo): string
    {
        return str_starts_with(strtoupper(trim($jobNo)), self::SERIES[self::CATEGORY_TRANSPORT].'_')
            ? self::CATEGORY_TRANSPORT
            : self::CATEGORY_REGULAR;
    }

    public function isTransport(): bool
    {
        return $this->job_category === self::CATEGORY_TRANSPORT;
    }

    /**
     * The job type whose prefix rule the job follows: its own, else the one of the IM or EX part of its number.
     */
    public function seriesJobTypeId(): ?int
    {
        if ($this->job_type_id) {
            return (int) $this->job_type_id;
        }

        if (preg_match('/^(?:CF|TR)_(IM|EX)/i', trim((string) $this->job_no), $part) !== 1) {
            return null;
        }

        $id = ChevronJobType::where('code', strtoupper($part[1]))->value('id');

        return $id ? (int) $id : null;
    }

    /**
     * The prefix of the bill serial of this job: the branch's transport prefix for a transport job, else the rule of its job type and branch.
     */
    public function billSeriesPrefix(): string
    {
        return $this->isTransport()
            ? ChevronBranch::transportPrefix((int) $this->branch_id, 'bill_prefix')
            : ChevronJobTypeSeries::prefixFor($this->seriesJobTypeId(), (int) $this->branch_id, 'bill_prefix');
    }

    /**
     * billSeriesPrefix() of many jobs, reading each rule once.
     *
     * @param  list<int>  $jobIds
     * @return array<int, string>
     */
    public static function billSeriesPrefixesOf(array $jobIds): array
    {
        $known = [];
        $prefixes = [];
        foreach (static::whereIn('id', $jobIds)->get(['id', 'job_no', 'job_category', 'job_type_id', 'branch_id']) as $job) {
            $rule = implode('|', [$job->job_category, $job->job_type_id, $job->branch_id, $job->job_type_id ? '' : substr(trim((string) $job->job_no), 0, 5)]);
            $prefixes[(int) $job->id] = $known[$rule] ??= $job->billSeriesPrefix();
        }

        return $prefixes;
    }

    /**
     * "CF_{IM|EX}{branch}-{year}-{serial}" for a regular job, "TR_{IM|EX}{branch}-{year}-{serial}" for a transport job.
     * The IM or EX part is the Job Type. The serial is a 2-digit prefix and a running number (context/plans/070): the
     * prefix of the job type and branch, or the transport prefix of the branch. Call inside a DB transaction.
     */
    public static function generateJobNo(int $jobTypeId, int $branchId, string $category = self::CATEGORY_REGULAR): string
    {
        $jobType = ChevronJobType::find($jobTypeId);
        $branch = ChevronBranch::find($branchId);

        $series = self::SERIES[$category] ?? self::SERIES[self::CATEGORY_REGULAR];
        $typeCode = $jobType?->code ?? 'XX';
        $branchCode = $branch?->code ?? 'XX';
        $year = now()->year;
        $stem = "{$series}_{$typeCode}{$branchCode}-{$year}-";
        $prefix = $category === self::CATEGORY_TRANSPORT
            ? ChevronBranch::transportPrefix($branchId, 'job_prefix')
            : ChevronJobTypeSeries::prefixFor($jobTypeId, $branchId, 'job_prefix');
        $number = fn (int $running): string => $stem.ChevronJobTypeSeries::serial($prefix, $running);

        // A partial number such as 100170_PJ counts as its parent's 100170.
        $running = 1 + (int) static::lockForUpdate()
            ->whereNull('parent_job_id')
            ->where('job_no', 'like', $series.'\\_'.$typeCode.$branchCode.'-'.$year.'-'.$prefix.'%')
            ->pluck('job_no')
            ->map(fn (string $jobNo): int => ChevronJobTypeSeries::running(Str::before(substr($jobNo, strlen($stem)), '_'), $prefix) ?? 0)
            ->max();

        // A replaced number is not given out again by itself (context/plans/072).
        $old = ChevronJobNumberChange::reserved($stem);

        while (isset($old[ChevronJobNumberChange::key($number($running))])) {
            $running++;
        }

        return $number($running);
    }

    public static function currencies(): array
    {
        return ['USD', 'EUR', 'GBP', 'JPY', 'CNY', 'INR', 'SGD', 'AUD', 'CAD', 'CHF', 'AED', 'SAR', 'KWD', 'HKD', 'MYR', 'THB'];
    }

    public static function countries(): array
    {
        return [
            'Bangladesh', 'China', 'India', 'USA', 'UK', 'Germany', 'Japan', 'South Korea',
            'Singapore', 'Hong Kong', 'Thailand', 'Malaysia', 'Indonesia', 'Vietnam', 'Pakistan',
            'Sri Lanka', 'Myanmar', 'Nepal', 'Australia', 'Canada', 'France', 'Italy',
            'Netherlands', 'Belgium', 'UAE', 'Saudi Arabia', 'Turkey', 'Brazil', 'Russia', 'Other',
        ];
    }
}
