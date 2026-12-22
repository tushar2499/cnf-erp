<?php

namespace App\Services\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Accounting\AccVoucher;
use App\Models\Chevron\ChevronAccount;
use App\Models\Company;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What a bank or cash statement of one Chevron fund needs from the books: the fund list, the fund's ledgers,
 * ledger balances, the fingerprint of a line, the parties of ledgers and the lock of a fund.
 *
 * Reading, parking, picking, checking and settling a statement are in StatementService (plan 057).
 */
class BankStatementImporter
{
    public const COMPANY_SLUG = 'chevron-lines';

    /** A ledger under this group is a contra head: its line becomes a contra voucher. */
    public const CONTRA_GROUP_CODE = '060101';

    /** Account types whose statements can be uploaded. */
    public const FUND_TYPES = ['Cash', 'Bank'];

    public function __construct(private PartyDirectory $parties) {}

    public function company(): Company
    {
        return Company::where('slug', self::COMPANY_SLUG)->firstOrFail();
    }

    public static function fundLabel(ChevronAccount $fund): string
    {
        return implode(' · ', array_filter([$fund->account_no, $fund->account_name, $fund->bank_name]))." ({$fund->account_type})";
    }

    /**
     * The active Cash and Bank accounts with their ledgers and their balance in the books.
     *
     * @return Collection<int, array{fund: ChevronAccount, ledger: ?AccAccount, contra: ?AccAccount, balance: float}>
     */
    public function funds(): Collection
    {
        $company = $this->company();
        $funds = ChevronAccount::where('is_active', true)->whereIn('account_type', self::FUND_TYPES)->orderBy('account_no')->get();
        $accounts = $this->fundAccounts($company, $funds);
        $balances = $this->balances($company, collect($accounts)->pluck('ledger.id')->filter()->values()->all());

        return $funds->map(fn (ChevronAccount $fund) => [
            'fund'    => $fund,
            'ledger'  => $accounts[$fund->id]['ledger'],
            'contra'  => $accounts[$fund->id]['contra'],
            'balance' => $balances[$accounts[$fund->id]['ledger']?->id] ?? 0.0,
        ]);
    }

    /**
     * Money direction, amount and fingerprint of each line. A line is the same line when fund, date,
     * direction, amount, narration and balance agree; the count tells apart equal lines inside one file.
     *
     * @param  list<array<string, mixed>>  $lines  as the reader returns them
     * @return list<array<string, mixed>>
     */
    public function identify(ChevronAccount $fund, array $lines): array
    {
        $seen = [];

        foreach ($lines as &$line) {
            $line['money'] = $line['credit'] > 0 ? 'in' : 'out';
            $line['amount'] = $line['money'] === 'in' ? $line['credit'] : $line['debit'];

            $signature = implode('|', [
                $line['date'], $line['money'], number_format($line['amount'], 2, '.', ''), $line['details'],
                $line['balance'] === null ? '' : number_format($line['balance'], 2, '.', ''),
            ]);
            $seen[$signature] = ($seen[$signature] ?? 0) + 1;
            $line['ref'] = "bankstmt:{$fund->id}:".sha1($signature.'|'.$seen[$signature]);
        }
        unset($line);

        return $lines;
    }

    /**
     * Which of these fingerprints are on a posted voucher of the company. A cancelled voucher has none.
     *
     * @param  list<string>  $refs
     * @return array<string, true>
     */
    public function postedRefs(Company $company, array $refs): array
    {
        $known = [];

        foreach (array_chunk($refs, 1000) as $chunk) {
            foreach (AccVoucher::where('company_id', $company->id)->whereIn('source_ref', $chunk)->pluck('source_ref') as $ref) {
                $known[$ref] = true;
            }
        }

        return $known;
    }

    /**
     * @return array{id: int, code: string, name: string, head: ?string, head_code: ?string}
     */
    public function side(AccAccount $account): array
    {
        return ['id' => $account->id, 'code' => $account->code, 'name' => $account->name, 'head' => $account->parent?->name, 'head_code' => $account->parent?->code];
    }

    /**
     * "0201080001_Loan From MD" is code and name; only the first underscore separates them.
     *
     * @return array{0: ?string, 1: string}
     */
    public function codeAndName(string $value): array
    {
        return preg_match('/^(\d+)\s*_\s*(.*)$/u', $value, $parts) ? [$parts[1], trim($parts[2])] : [null, $value];
    }

    /** A name without capitals, spaces and punctuation. */
    public function plain(string $name): string
    {
        return mb_strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', '', $name));
    }

    /**
     * The parties that ledgers of the company belong to, as a manual voucher line carries them.
     *
     * @param  list<int>  $accountIds
     * @return array<int, array{party_type: string, party_id: int, party_name: ?string}> keyed by account id
     */
    public function linkedParties(Company $company, array $accountIds): array
    {
        $links = AccPartyLedger::where('company_id', $company->id)
            ->whereIn('account_id', $accountIds)
            ->whereIn('party_type', array_keys(PartyDirectory::TYPES))
            ->get(['account_id', 'party_type', 'party_id']);

        $names = $links->groupBy('party_type')->map(function (Collection $group, string $type) use ($company) {
            [$table, $column] = $type === 'employee' ? ['employees', 'name'] : ($this->parties->source($company->slug, $type) ?? [null, null]);

            return $table ? DB::table($table)->whereIn('id', $group->pluck('party_id'))->pluck($column, 'id') : collect();
        });

        return $links->mapWithKeys(fn (AccPartyLedger $link) => [$link->account_id => [
            'party_type' => $link->party_type,
            'party_id'   => (int) $link->party_id,
            'party_name' => $names[$link->party_type][$link->party_id] ?? null,
        ]])->all();
    }

    /**
     * The fund's bank or cash ledger and contra ledger, from its ledger links.
     *
     * @param  iterable<ChevronAccount>  $funds
     * @return array<int, array{ledger: ?AccAccount, contra: ?AccAccount}> keyed by fund id
     */
    public function fundAccounts(Company $company, iterable $funds): array
    {
        $links = AccPartyLedger::with('account.parent:id,code,name')
            ->where('company_id', $company->id)
            ->whereIn('party_type', [AccPartyControlHead::TYPE_FUND, AccPartyControlHead::TYPE_FUND_CONTRA])
            ->whereIn('party_id', collect($funds)->pluck('id'))
            ->get();

        $result = [];
        foreach ($funds as $fund) {
            $role = AccPartyControlHead::fundRoleFor($fund->account_type);
            $result[$fund->id] = [
                'ledger' => $links->first(fn (AccPartyLedger $link) => (int) $link->party_id === $fund->id
                    && $link->party_type === AccPartyControlHead::TYPE_FUND && $link->role === $role)?->account,
                'contra' => $links->first(fn (AccPartyLedger $link) => (int) $link->party_id === $fund->id
                    && $link->party_type === AccPartyControlHead::TYPE_FUND_CONTRA)?->account,
            ];
        }

        return $result;
    }

    /**
     * Every bank or cash ledger and every contra ledger that belongs to a fund, with the fund's id.
     *
     * @return array<int, array{fund_id: int, type: string}> keyed by account id
     */
    public function fundLedgerOwners(Company $company): array
    {
        return AccPartyLedger::where('company_id', $company->id)
            ->whereIn('party_type', [AccPartyControlHead::TYPE_FUND, AccPartyControlHead::TYPE_FUND_CONTRA])
            ->get(['account_id', 'party_type', 'party_id'])
            ->mapWithKeys(fn (AccPartyLedger $link) => [$link->account_id => ['fund_id' => (int) $link->party_id, 'type' => $link->party_type]])
            ->all();
    }

    public function fundLedgerOrFail(Company $company, ChevronAccount $fund): AccAccount
    {
        $ledger = $this->fundAccounts($company, [$fund])[$fund->id]['ledger'];

        if (! $ledger || $ledger->is_group || ! $ledger->is_active) {
            $this->refuse('chevron_account_id', 'This fund has no '.strtolower($fund->account_type).' ledger. Set it first.');
        }

        return $ledger;
    }

    /**
     * Debit minus credit of the company's posted vouchers per ledger, optionally for some dates only.
     *
     * @param  list<int>  $accountIds
     * @return array<int, float>
     */
    public function balances(Company $company, array $accountIds, ?string $operator = null, ?string $date = null): array
    {
        return DB::table('acc_voucher_lines as l')
            ->join('acc_vouchers as v', 'v.id', '=', 'l.voucher_id')
            ->where('v.status', 'posted')
            ->where('v.company_id', $company->id)
            ->whereIn('l.account_id', $accountIds)
            ->when($date, fn ($query) => $query->whereDate('v.voucher_date', $operator, $date))
            ->groupBy('l.account_id')
            ->selectRaw('l.account_id, SUM(l.debit - l.credit) as balance')
            ->pluck('balance', 'account_id')
            ->map(fn ($balance) => round((float) $balance, 2))
            ->all();
    }

    /**
     * Only one statement action of a ledger can run at a time.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function locked(int $accountId, Closure $work): mixed
    {
        $lock = Cache::lock("statement-upload:{$accountId}", 900);

        if (! $lock->get()) {
            $this->refuse('upload', 'Another action on this fund is running. Wait a moment and try again.');
        }

        try {
            return $work();
        } finally {
            $lock->release();
        }
    }

    public function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
