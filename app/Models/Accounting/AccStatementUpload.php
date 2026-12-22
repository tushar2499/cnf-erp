<?php

namespace App\Models\Accounting;

use App\Models\Chevron\ChevronAccount;
use App\Models\Company;
use App\Models\Concerns\HasAuditUsers;
use Database\Factories\Accounting\AccStatementUploadFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * One settlement: a posted part of a statement (plan 057), or, for plan 056 rows, a whole posted file.
 * It is never deleted. Undo marks it undone and cancels its vouchers.
 */
class AccStatementUpload extends Model
{
    /** @use HasFactory<AccStatementUploadFactory> */
    use HasAuditUsers, HasFactory;

    /** source_type of the vouchers an upload creates. */
    public const SOURCE_TYPE = 'bank.statement';

    public const STATUS_POSTED = 'posted';

    public const STATUS_UNDONE = 'undone';

    protected $fillable = [
        'company_id', 'statement_id', 'settlement_no', 'chevron_account_id', 'account_id', 'file_name', 'file_hash', 'from_date', 'to_date',
        'opening_balance', 'closing_balance', 'money_in', 'money_out', 'lines_posted', 'lines_skipped', 'status',
    ];

    protected function casts(): array
    {
        return [
            'from_date'       => 'date',
            'to_date'         => 'date',
            'opening_balance' => 'decimal:2',
            'closing_balance' => 'decimal:2',
            'money_in'        => 'decimal:2',
            'money_out'       => 'decimal:2',
            'lines_posted'    => 'integer',
            'lines_skipped'   => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('A settlement cannot be deleted. Undo it instead.'));
    }

    public function statement(): BelongsTo
    {
        return $this->belongsTo(AccStatement::class, 'statement_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(AccStatementLine::class, 'settlement_id');
    }

    /** "STM0007 Settlement 2", or the file name for a plan 056 upload that has no statement. */
    public function label(): string
    {
        return $this->statement_id ? AccStatement::numberFor($this->statement_id).' Settlement '.$this->settlement_no : $this->file_name;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function fund(): BelongsTo
    {
        return $this->belongsTo(ChevronAccount::class, 'chevron_account_id');
    }

    /** The fund's bank or cash ledger at the time of the upload. */
    public function ledger(): BelongsTo
    {
        return $this->belongsTo(AccAccount::class, 'account_id');
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(AccVoucher::class, 'source_id')->where('source_type', self::SOURCE_TYPE);
    }

    public function isPosted(): bool
    {
        return $this->status === self::STATUS_POSTED;
    }

    /** Only the newest posted upload of a fund can be undone, so that later balances stay right. */
    public function isNewestPosted(): bool
    {
        return $this->isPosted() && ! static::where('account_id', $this->account_id)
            ->where('status', self::STATUS_POSTED)
            ->where('id', '>', $this->id)
            ->exists();
    }
}
