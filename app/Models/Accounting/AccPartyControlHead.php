<?php

namespace App\Models\Accounting;

use App\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccPartyControlHead extends Model
{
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
     * Fund ledger roles. A fund (a Chevron account of type Cash or Bank) has exactly one ledger,
     * under the group of its type. "suggested_code" is only the group the setup card preselects.
     *
     * @var array<string, array{label: string, for: string, side: string, type: string, fund_type: string, suggested_code: string}>
     */
    public const FUND_ROLES = [
        self::ROLE_CASH => ['label' => 'Cash at Office', 'for' => 'Cash funds', 'side' => 'Debit', 'type' => 'asset', 'fund_type' => 'Cash', 'suggested_code' => '010201'],
        self::ROLE_BANK => ['label' => 'Cash At Bank', 'for' => 'Bank funds', 'side' => 'Debit', 'type' => 'asset', 'fund_type' => 'Bank', 'suggested_code' => '010202'],
    ];

    protected $fillable = [
        'company_id', 'party_type', 'role', 'group_account_id', 'next_serial', 'is_active', 'created_by',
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
            default                => self::ROLES,
        };
    }

    /**
     * Party types whose "parties" are the Chevron fund accounts.
     */
    public static function isFundType(string $partyType): bool
    {
        return in_array($partyType, [self::TYPE_FUND, self::TYPE_FUND_CONTRA], true);
    }

    /**
     * The fund role a Chevron account type posts to, or null for types without a ledger (Mobile Banking, Others).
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
