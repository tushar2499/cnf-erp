<?php

namespace App\Models\Accounting;

use App\Models\Chevron\ChevronAccount;
use App\Models\Company;
use App\Models\Concerns\HasAuditUsers;
use Database\Factories\Accounting\AccStatementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One parked bank or cash statement file of one fund. Its lines are picked, checked and settled in parts.
 */
class AccStatement extends Model
{
    /** @use HasFactory<AccStatementFactory> */
    use HasAuditUsers, HasFactory;

    public const STATUS_OPEN = 'open';

    public const STATUS_SETTLED = 'settled';

    public const STATUS_DISCARDED = 'discarded';

    public const STAGE_DRAFT = 'draft';

    public const STAGE_CHECKED = 'checked';

    public const STAGE_PART_SETTLED = 'part_settled';

    /** What the user reads for each stage. */
    public const STAGE_LABELS = [
        self::STAGE_DRAFT        => 'Draft',
        self::STAGE_CHECKED      => 'Checked',
        self::STAGE_PART_SETTLED => 'Part settled',
        self::STATUS_SETTLED     => 'Settled',
        self::STATUS_DISCARDED   => 'Discarded',
    ];

    protected $fillable = [
        'company_id', 'chevron_account_id', 'account_id', 'contra_account_id', 'file_name', 'file_hash', 'from_date', 'to_date',
        'opening_balance', 'closing_balance', 'lines_total', 'lines_skipped', 'lines_settled', 'status', 'state', 'settled_at', 'discard_reason',
    ];

    protected function casts(): array
    {
        return [
            'from_date'       => 'date',
            'to_date'         => 'date',
            'opening_balance' => 'decimal:2',
            'closing_balance' => 'decimal:2',
            'lines_total'     => 'integer',
            'lines_skipped'   => 'integer',
            'lines_settled'   => 'integer',
            'settled_at'      => 'datetime',
        ];
    }

    /** STM0007. The number is the id and is never reused. */
    public static function numberFor(int $id): string
    {
        return 'STM'.str_pad((string) $id, 4, '0', STR_PAD_LEFT);
    }

    public function number(): string
    {
        return self::numberFor($this->id);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function fund(): BelongsTo
    {
        return $this->belongsTo(ChevronAccount::class, 'chevron_account_id');
    }

    /** The fund's bank or cash ledger at park time. */
    public function ledger(): BelongsTo
    {
        return $this->belongsTo(AccAccount::class, 'account_id');
    }

    /** The fund's own contra ledger at park time. */
    public function contraLedger(): BelongsTo
    {
        return $this->belongsTo(AccAccount::class, 'contra_account_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(AccStatementLine::class, 'statement_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(AccStatementEvent::class, 'statement_id');
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(AccStatementUpload::class, 'statement_id');
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function isSettled(): bool
    {
        return $this->status === self::STATUS_SETTLED;
    }

    public function isDiscarded(): bool
    {
        return $this->status === self::STATUS_DISCARDED;
    }

    /**
     * Whether a line is settled or a settlement is posted. Such a statement can never be discarded.
     */
    public function isLocked(): bool
    {
        return $this->lines_settled > 0
            || $this->lines()->where('status', AccStatementLine::STATUS_SETTLED)->exists()
            || $this->settlements()->where('status', AccStatementUpload::STATUS_POSTED)->exists();
    }

    /**
     * The stage the user sees, worked out from the lines.
     */
    public function stage(): string
    {
        return self::stageOf($this->status, (int) $this->lines_settled, $this->isOpen() && $this->lines()->where('status', AccStatementLine::STATUS_CHECKED)->exists());
    }

    /**
     * The same stage from counts already at hand, so a list does not ask the database for each row.
     */
    public static function stageOf(string $status, int $linesSettled, bool $hasChecked): string
    {
        if ($status !== self::STATUS_OPEN) {
            return $status;
        }

        if ($hasChecked) {
            return self::STAGE_CHECKED;
        }

        return $linesSettled > 0 ? self::STAGE_PART_SETTLED : self::STAGE_DRAFT;
    }

    public function stageLabel(): string
    {
        return self::STAGE_LABELS[$this->stage()];
    }

    /** Lines that still wait: not settled and not skipped. */
    public function linesPending(): int
    {
        return max(0, $this->lines_total - $this->lines_skipped - $this->lines_settled);
    }
}
