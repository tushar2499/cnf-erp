<?php

namespace App\Models\Accounting;

use App\Models\Concerns\HasAuditUsers;
use App\Models\User;
use Closure;
use Database\Factories\Accounting\AccStatementLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One line of a parked statement. A settled line is locked: only the undo of its settlement may change it.
 */
class AccStatementLine extends Model
{
    /** @use HasFactory<AccStatementLineFactory> */
    use HasAuditUsers, HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_CHECKED = 'checked';

    public const STATUS_SETTLED = 'settled';

    public const STATUS_SKIPPED = 'skipped';

    public const MATCH_MATCHED = 'matched';

    public const MATCH_HEAD_ONLY = 'head_only';

    public const MATCH_UNMATCHED = 'unmatched';

    public const MATCH_PICKED = 'picked';

    /** Columns of the voucher preview, empty until Check. */
    public const PREVIEW_COLUMNS = [
        'voucher_type', 'debit_account_id', 'credit_account_id', 'party_type', 'party_id', 'party_name', 'checked_by', 'checked_at',
    ];

    private static int $unlocked = 0;

    protected $fillable = [
        'statement_id', 'sheet_row', 'reference_no', 'line_date', 'details', 'money', 'amount', 'file_balance', 'file_chart', 'file_ledger',
        'line_hash', 'chart_account_id', 'ledger_account_id', 'match_status', 'match_note', 'status', 'picked_by', 'picked_at',
        'voucher_type', 'debit_account_id', 'credit_account_id', 'party_type', 'party_id', 'party_name', 'checked_by', 'checked_at',
        'settlement_id', 'voucher_id', 'settled_by', 'settled_at',
    ];

    protected function casts(): array
    {
        return [
            'line_date'    => 'date',
            'amount'       => 'decimal:2',
            'file_balance' => 'decimal:2',
            'picked_at'    => 'datetime',
            'checked_at'   => 'datetime',
            'settled_at'   => 'datetime',
            'sheet_row'    => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $line): void {
            if (self::$unlocked === 0 && $line->getOriginal('status') === self::STATUS_SETTLED) {
                throw new LogicException("Line {$line->reference_no} is settled. Undo its settlement to change it.");
            }
        });

        static::deleting(function (self $line): void {
            if (self::$unlocked === 0 && $line->status === self::STATUS_SETTLED) {
                throw new LogicException("Line {$line->reference_no} is settled. Undo its settlement to remove it.");
            }
        });
    }

    /**
     * Run work that may change settled lines: the undo of a settlement.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function unlocked(Closure $work): mixed
    {
        self::$unlocked++;

        try {
            return $work();
        } finally {
            self::$unlocked--;
        }
    }

    public static function referenceFor(int $statementId, int $sheetRow): string
    {
        return AccStatement::numberFor($statementId).'-R'.str_pad((string) $sheetRow, 4, '0', STR_PAD_LEFT);
    }

    public function statement(): BelongsTo
    {
        return $this->belongsTo(AccStatement::class, 'statement_id');
    }

    public function chart(): BelongsTo
    {
        return $this->belongsTo(AccAccount::class, 'chart_account_id');
    }

    public function ledger(): BelongsTo
    {
        return $this->belongsTo(AccAccount::class, 'ledger_account_id');
    }

    public function debitLedger(): BelongsTo
    {
        return $this->belongsTo(AccAccount::class, 'debit_account_id');
    }

    public function creditLedger(): BelongsTo
    {
        return $this->belongsTo(AccAccount::class, 'credit_account_id');
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(AccStatementUpload::class, 'settlement_id');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(AccVoucher::class, 'voucher_id');
    }

    public function pickedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'picked_by');
    }

    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function settledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settled_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isSettled(): bool
    {
        return $this->status === self::STATUS_SETTLED;
    }

    public function hasPick(): bool
    {
        return $this->chart_account_id !== null && $this->ledger_account_id !== null;
    }
}
