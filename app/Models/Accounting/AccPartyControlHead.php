<?php

namespace App\Models\Accounting;

use App\Models\Company;
use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccPartyControlHead extends Model
{
    use HasAuditUsers;

    public const ROLE_RECEIVABLE = 'receivable';

    public const ROLE_ADVANCE = 'advance';

    /**
     * Per-party ledger roles: label, mapping side they are normally used on, the account type of their group,
     * and the group the setup card preselects and a new customer falls back to ("suggested_code").
     *
     * @var array<string, array{label: string, side: string, type: string, suggested_code: string}>
     */
    public const ROLES = [
        self::ROLE_RECEIVABLE => ['label' => 'Accounts Receivable', 'side' => 'Debit', 'type' => 'asset', 'suggested_code' => '010204'],
        self::ROLE_ADVANCE    => ['label' => 'Advance Receipts Against Sales', 'side' => 'Credit', 'type' => 'liability', 'suggested_code' => '020106'],
    ];

    public const TYPE_CUSTOMER = 'customer';

    public const TYPE_FUND = 'fund';

    public const ROLE_CASH = 'cash';

    public const ROLE_BANK = 'bank';

    public const TYPE_FUND_CONTRA = 'fund_contra';

    public const ROLE_CONTRA = 'contra';

    /**
     * Every Cash and Bank account also has a second ledger under Contra Assets. It is its own party type so that
     * posting, type changes and "Per fund (auto)" keep working on the account's own ledger only.
     *
     * @var array<string, array{label: string, for: string, side: null, type: string, suggested_code: string}>
     */
    public const CONTRA_ROLES = [
        self::ROLE_CONTRA => ['label' => 'Contra Assets', 'for' => 'Cash and Bank accounts', 'side' => null, 'type' => 'asset', 'suggested_code' => '060101'],
    ];

    /**
     * Fund ledger roles. A fund (an acc_funds account of type Cash or Bank) has exactly one ledger,
     * under the group of its type. "suggested_code" is only the group the setup card preselects.
     *
     * @var array<string, array{label: string, for: string, side: string, type: string, fund_type: string, suggested_code: string}>
     */
    public const FUND_ROLES = [
        self::ROLE_CASH => ['label' => 'Cash at Office', 'for' => 'Cash funds', 'side' => 'Debit', 'type' => 'asset', 'fund_type' => 'Cash', 'suggested_code' => '010201'],
        self::ROLE_BANK => ['label' => 'Cash At Bank', 'for' => 'Bank funds', 'side' => 'Debit', 'type' => 'asset', 'fund_type' => 'Bank', 'suggested_code' => '010202'],
    ];

    public const TYPE_BRANCH = 'branch';

    public const ROLE_PARKING = 'parking';

    /**
     * Every Chevron branch has one parking ledger. A rule head of this type ("Per branch") posts to the ledger of the
     * document's own branch. The suggested group is the one named like "label"; when the chart has none, the card offers
     * to create it under "parent_code" (Current Assets). There is no suggested code.
     *
     * @var array<string, array{label: string, for: string, side: string, type: string, suggested_code: null, parent_code: string}>
     */
    public const BRANCH_ROLES = [
        self::ROLE_PARKING => ['label' => 'Job In Work in Process Parking', 'for' => 'Branches', 'side' => 'Debit', 'type' => 'asset', 'suggested_code' => null, 'parent_code' => '0102'],
    ];

    public const TYPE_JOB_COST = 'job_cost';

    public const ROLE_WIP = 'wip';

    public const ROLE_COSS_RECEIPTABLE = 'coss_receiptable';

    public const ROLE_COSS_NON_RECEIPTABLE = 'coss_non_receiptable';

    public const ROLE_SALES = 'sales';

    /** Output VAT of a posted bill (context/plans/079). */
    public const ROLE_VAT_PAYABLE = 'vat_payable';

    /**
     * Company ledgers (job cost and billing): one of each for the whole company, not per branch. "label" is the title,
     * "ledger_name" the exact ledger name looked for in the chart and the name a missing ledger is created with,
     * "suggested_code" the group it is created under, and "section" the part of the card it is shown in.
     * Mapping rules keep the ledger itself, so this type is not in RULE_HEAD_TYPES.
     *
     * @var array<string, array{label: string, ledger_name: string, section: string, help: string, side: ?string, type: string, suggested_code: string}>
     */
    public const JOB_COST_ROLES = [
        self::ROLE_WIP => [
            'label' => 'Job In Work in Process', 'ledger_name' => 'Job In Work in Process', 'section' => 'cost',
            'help'  => 'Holds the job cost between Parking and Cost of Service.', 'side' => null, 'type' => 'asset', 'suggested_code' => '010210',
        ],
        self::ROLE_COSS_RECEIPTABLE => [
            'label' => 'Cost of Service Receiptable (COSS)', 'ledger_name' => 'Cost of Service Receiptable (COSS)', 'section' => 'cost',
            'help'  => 'Debited with the receiptable cost of a billed job.', 'side' => 'Debit', 'type' => 'expense', 'suggested_code' => '050101',
        ],
        self::ROLE_COSS_NON_RECEIPTABLE => [
            'label' => 'Cost of Service Non_Receiptable (COSS)', 'ledger_name' => 'Cost of Service Non_Receiptable (COSS)', 'section' => 'cost',
            'help'  => 'Debited with the non-receiptable cost of a billed job.', 'side' => 'Debit', 'type' => 'expense', 'suggested_code' => '050101',
        ],
        self::ROLE_SALES => [
            'label' => 'Sales Accounts', 'ledger_name' => 'Sales A/c', 'section' => 'billing',
            'help'  => 'Credited with the amount of a posted bill, without its VAT.', 'side' => 'Credit', 'type' => 'income', 'suggested_code' => '040101',
        ],
        self::ROLE_VAT_PAYABLE => [
            'label' => 'VAT Payable', 'ledger_name' => 'Vat Payable Acc', 'section' => 'billing',
            'help'  => 'Credited with the VAT of a posted bill.', 'side' => 'Credit', 'type' => 'liability', 'suggested_code' => '020107',
        ],
    ];

    /**
     * Party types whose head can be the debit or credit head of a mapping rule. A group can hold several of them, so
     * a rule records which one it means.
     */
    public const RULE_HEAD_TYPES = [self::TYPE_CUSTOMER, self::TYPE_FUND, self::TYPE_BRANCH];

    protected $fillable = [
        'company_id', 'party_type', 'business_type', 'role', 'group_account_id', 'next_serial', 'is_active', 'created_by',
    ];

    /**
     * The ledger roles of a party type.
     *
     * @return array<string, array<string, string>>
     */
    public static function rolesFor(string $partyType): array
    {
        return match ($partyType) {
            self::TYPE_FUND        => self::FUND_ROLES,
            self::TYPE_FUND_CONTRA => self::CONTRA_ROLES,
            self::TYPE_BRANCH      => self::BRANCH_ROLES,
            self::TYPE_JOB_COST    => self::JOB_COST_ROLES,
            default                => self::ROLES,
        };
    }

    /**
     * Party types whose "parties" are the fund accounts.
     */
    public static function isFundType(string $partyType): bool
    {
        return in_array($partyType, [self::TYPE_FUND, self::TYPE_FUND_CONTRA], true);
    }

    /**
     * The fund role a fund type posts to, or null for types without a ledger (Mobile Banking, Others).
     */
    public static function fundRoleFor(?string $accountType): ?string
    {
        foreach (self::FUND_ROLES as $role => $meta) {
            if ($meta['fund_type'] === $accountType) {
                return $role;
            }
        }

        return null;
    }

    protected function casts(): array
    {
        return [
            'next_serial' => 'integer',
            'is_active'   => 'boolean',
        ];
    }

    /**
     * Whether the head belongs to one business of its company (NAS Freights: Transport, Import, Export). A posting rule
     * cannot say which business it means, so it never uses such a head.
     */
    public function isForBusiness(): bool
    {
        return (string) $this->business_type !== '';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(AccAccount::class, 'group_account_id');
    }

    /**
     * Digits the serial is padded to, e.g. 4 for a 6-digit group code (0001). The serial keeps counting
     * past that width (10000, 10001 ...), which makes the code longer than the 10-digit chart standard.
     */
    public function serialWidth(): int
    {
        return AccAccount::CODE_LENGTHS[AccAccount::LEVEL_LEDGER] - strlen($this->group->code);
    }
}
