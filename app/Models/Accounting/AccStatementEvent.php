<?php

namespace App\Models\Accounting;

use App\Models\User;
use Database\Factories\Accounting\AccStatementEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One entry in the history of a statement. Entries are inserted only: never changed, never deleted.
 */
class AccStatementEvent extends Model
{
    /** @use HasFactory<AccStatementEventFactory> */
    use HasFactory;

    public const PARKED = 'parked';

    public const FILE_REOPENED = 'file_reopened';

    public const MATCHED = 'matched';

    public const REMATCHED = 'rematched';

    public const PICKED = 'picked';

    public const BULK_PICKED = 'bulk_picked';

    public const CHECKED = 'checked';

    public const LEDGERS_EDITED = 'ledgers_edited';

    public const SETTLED = 'settled';

    public const UNDONE = 'undone';

    public const DISCARDED = 'discarded';

    /** What the user reads for each event. */
    public const LABELS = [
        self::PARKED         => 'Parked',
        self::FILE_REOPENED  => 'File opened again',
        self::MATCHED        => 'Matched from the file',
        self::REMATCHED      => 'Matched again',
        self::PICKED         => 'Picked',
        self::BULK_PICKED    => 'Picked for many lines',
        self::CHECKED        => 'Checked',
        self::LEDGERS_EDITED => 'Ledgers opened for editing',
        self::SETTLED        => 'Settled',
        self::UNDONE         => 'Settlement undone',
        self::DISCARDED      => 'Discarded',
    ];

    public $timestamps = false;

    protected $fillable = ['statement_id', 'line_id', 'reference_no', 'settlement_id', 'event', 'detail', 'created_by', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('The history of a statement cannot be changed.'));
        static::deleting(fn () => throw new LogicException('The history of a statement cannot be deleted.'));
    }

    public function statement(): BelongsTo
    {
        return $this->belongsTo(AccStatement::class, 'statement_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
