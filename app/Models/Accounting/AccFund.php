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
use Illuminate\Support\Facades\Schema;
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

    /** Document columns that can point at a fund: table => column. A fund in use cannot be deleted. */
    public const REFERENCES = [
        'chevron_money_receipt_items'                => 'fund_id',
        'acc_statements'                             => 'fund_id',
        'acc_statement_uploads'                      => 'fund_id',
        'nas_freights_freight_export_booking_bills'  => 'fund_id',
        'nas_freights_freight_import_booking_bills'  => 'fund_id',
        'nas_freights_export_money_receipt_items'    => 'fund_id',
        'nas_freights_import_money_receipt_items'    => 'fund_id',
        'nas_freights_transport_money_receipt_items' => 'fund_id',
        'nas_freights_supplier_payment_items'        => 'fund_id',
        'nas_trading_lcs'                            => 'opening_fund_id',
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

    /**
     * A document points at this fund, or its ledger has voucher entries or a mapping rule.
     */
    public function isUsed(): bool
    {
        foreach (self::REFERENCES as $table => $column) {
            if (Schema::hasTable($table) && DB::table($table)->where($column, $this->id)->exists()) {
                return true;
            }
        }

        if (! Schema::hasTable('acc_party_ledgers')) {
            return false;
        }

        $ledgers = AccPartyLedger::whereIn('party_type', [AccPartyControlHead::TYPE_FUND, AccPartyControlHead::TYPE_FUND_CONTRA])
            ->where('company_id', $this->company_id)
            ->where('party_id', $this->id)
            ->pluck('account_id');

        return $ledgers->isNotEmpty() && (
            AccVoucherLine::whereIn('account_id', $ledgers)->exists()
            || AccTransactionMapping::whereIn('debit_account_id', $ledgers)->orWhereIn('credit_account_id', $ledgers)->exists()
        );
    }
}
