<?php

namespace App\Models\Chevron;

use App\Models\Accounting\AccVoucher;
use App\Models\Concerns\HasAuditUsers;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class ChevronJobExpense extends Model
{
    use HasAuditUsers;

    public const STATUS_DRAFT = 'Draft';

    public const STATUS_APPROVED = 'Approved';

    /** Key on the vouchers posted from the expense list (Work in Process against branch Parking). */
    public const WIP_SOURCE = 'chevron.job_expense_wip';

    /** Key of this document in the accounting Posting screen. */
    public const POSTING_SOURCE = 'chevron.job_expense';

    protected $fillable = [
        'expense_no', 'branch_id', 'job_id', 'employee_id',
        'be_no', 'invoice_no', 'invoice_value_usd', 'bl_no',
        'date', 'total_expense_amount', 'total_approved_amount',
        'remarks', 'status',
    ];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function job()
    {
        return $this->belongsTo(ChevronJob::class, 'job_id');
    }

    /**
     * The expense keeps no job number of its own: it is the job's.
     */
    protected function jobNo(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->job?->job_no);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(ChevronBranch::class, 'branch_id');
    }

    public function items()
    {
        return $this->hasMany(ChevronJobExpenseItem::class, 'job_expense_id');
    }

    /**
     * Every posted accounting voucher of this expense, whichever screen posted it.
     */
    public function postedVouchers(): HasMany
    {
        return $this->hasMany(AccVoucher::class, 'source_id')
            ->whereIn('source_type', [self::WIP_SOURCE, self::POSTING_SOURCE])
            ->posted();
    }

    /**
     * The posted voucher made from the expense list, if any.
     */
    public function wipVoucher(): ?AccVoucher
    {
        return $this->postedVouchers->firstWhere('source_type', self::WIP_SOURCE);
    }

    /**
     * Why the expense can no longer be changed, or null when it can.
     */
    public function lockReason(): ?string
    {
        $voucher = $this->wipVoucher() ?? $this->postedVouchers->first();

        return $voucher ? "Voucher {$voucher->voucher_no} is posted. Cancel it in Accounting to change this expense." : null;
    }

    public function isEditable(): bool
    {
        return $this->lockReason() === null;
    }

    /**
     * Only the expense's own branch may delete, approve or post it, also when the active branch is the main branch.
     */
    public function belongsToBranch(int $branchId): bool
    {
        return (int) $this->branch_id === $branchId;
    }

    /**
     * Whether the branch may edit the expense and change its number: its own, or every expense for the main branch.
     */
    public function isOpenToBranch(int $branchId): bool
    {
        return $this->belongsToBranch($branchId) || ChevronBranch::isMain($branchId);
    }

    /**
     * Whether the user may look at this expense while working in the branch: the main branch reads every expense
     * (context/plans/055). The bill form lists a job's expenses of every branch, so a user who may list bills can
     * view another branch's expense too. Viewing that way gives no right to change it.
     */
    public function isViewableBy(User $user, int $branchId): bool
    {
        return $this->belongsToBranch($branchId) || $user->hasPermission('cnf.bill.list') || ChevronBranch::isMain($branchId);
    }

    /**
     * Only a draft expense without a posted voucher can be approved.
     */
    public function canBeApproved(): bool
    {
        return $this->status === self::STATUS_DRAFT && $this->isEditable();
    }

    /**
     * Only an approved expense without a list voucher can be posted.
     */
    public function canBePosted(): bool
    {
        return $this->status === self::STATUS_APPROVED && ! $this->wipVoucher();
    }

    public static function generateExpenseNo(): string
    {
        $last = static::lockForUpdate()->max(
            DB::raw('CAST(SUBSTRING(expense_no, 4) AS UNSIGNED)')
        );

        return 'EXP'.str_pad(($last ?? 0) + 1, 6, '0', STR_PAD_LEFT);
    }
}
