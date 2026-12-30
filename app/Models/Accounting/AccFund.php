<?php

namespace App\Models\Accounting;

use App\Enums\Activity\AccountActivityEnum;
use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\BankActivityEnum;
use App\Models\Company;
use App\Models\Concerns\HasAuditUsers;
use Database\Factories\Accounting\AccFundFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * A bank or cash account of one company. All companies share this table, so every query filters by company
 * with forCompany() or forSlug() (context/plans/071).
 */
class AccFund extends Model
{
    use HasAuditUsers;

    /** @use HasFactory<AccFundFactory> */
    use HasFactory;

    public const TYPE_BANK = 'Bank';

    public const TYPE_CASH = 'Cash';

    public const TYPES = [self::TYPE_BANK, self::TYPE_CASH, 'Mobile Banking', 'Others'];

    /**
     * Company slug => what its fund screen uses. NAS Trading has no permissions.
     * "noun" is the word the panel uses for a fund.
     */
    public const PANELS = [
        'chevron-lines' => [
            'permission' => 'cnf.account', 'route'                       => 'chevron.settings.accounts', 'layout' => 'chevron.layouts.app',
            'title'      => 'Account Numbers', 'noun'                    => 'Account', 'color'                    => 'primary',
            'log'        => ActivityLogNameEnum::CHEVRON_ACCOUNT, 'events' => AccountActivityEnum::class,
        ],
        'nas-freights' => [
            'permission' => 'freight.bank', 'route'                      => 'nas-freights.settings.banks', 'layout' => 'nas-freights.layouts.app',
            'title'      => 'Banks', 'noun'                              => 'Bank', 'color'                         => 'info',
            'log'        => ActivityLogNameEnum::NAS_FREIGHTS_BANK, 'events' => BankActivityEnum::class,
        ],
        'nas-trading' => [
            'permission' => null, 'route'                              => 'nas-trading.banks', 'layout' => 'nas-trading.layouts.app',
            'title'      => 'Banks', 'noun'                            => 'Bank', 'color'               => 'primary',
            'log'        => ActivityLogNameEnum::NAS_TRADING_BANK, 'events' => BankActivityEnum::class,
        ],
    ];

    protected $table = 'acc_funds';

    protected $fillable = [
        'company_id', 'fund_type', 'account_name', 'account_no', 'account_category', 'bank_name', 'branch_name',
        'bank_address', 'routing_number', 'swift_code', 'is_active', 'legacy_source', 'legacy_id',
    ];

    protected $attributes = ['fund_type' => self::TYPE_BANK, 'is_active' => true];

    protected function casts(): array
    {
        return ['company_id' => 'integer', 'is_active' => 'boolean'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function scopeForCompany(Builder $query, int $companyId): void
    {
        $query->where($this->qualifyColumn('company_id'), $companyId);
    }

    public function scopeForSlug(Builder $query, string $slug): void
    {
        $query->whereIn($this->qualifyColumn('company_id'), Company::query()->select('id')->where('slug', $slug));
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('bank_name')->orderBy('account_name');
    }

    /**
     * "exists" rule for a fund of one company. The company is looked up only when a value is validated.
     */
    public static function existsRule(string $slug): Exists
    {
        return Rule::exists('acc_funds', 'id')->where(fn ($query) => $query->whereIn('company_id', DB::table('companies')->select('id')->where('slug', $slug)));
    }

    /**
     * One-line label for dropdowns, e.g. "Islami Bank Ltd., Motijheel — 1234567890 (NAS Freights Ltd.)".
     */
    public function optionLabel(): string
    {
        $bank = $this->branch_name ? $this->bank_name.', '.$this->branch_name : $this->bank_name;

        return $bank.' — '.$this->account_no.' ('.$this->account_name.')';
    }
}
