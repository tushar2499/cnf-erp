<?php

namespace App\Services\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccStatement;
use App\Models\Accounting\AccStatementLine;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Matches the chart head and ledger a statement file names against Chart of Accounts, and tells which
 * heads and ledgers may be picked for a statement.
 *
 * A head is a level 3 group (6-digit code), a ledger a level 4 ledger (10-digit code) under it. A part is
 * selected only on an exact match of code and name; anything else stays empty for the user to pick.
 */
class StatementLedgerMatcher
{
    public const HEAD_LEVEL = 3;

    public const LEDGER_LEVEL = 4;

    public function __construct(private BankStatementImporter $books) {}

    /**
     * What to select for each line when a statement opens.
     *
     * @param  list<array{chart: string, ledger: string}>  $cells  the two cells of each line as typed in the file
     * @return list<array{chart_account_id: ?int, ledger_account_id: ?int, match_status: string, match_note: ?string}>
     */
    public function match(array $cells, AccAccount $ownLedger, ?AccAccount $ownContra): array
    {
        $heads = AccAccount::where('level', self::HEAD_LEVEL)->where('is_group', true)->get()->keyBy('code');
        $ledgers = AccAccount::where('level', self::LEDGER_LEVEL)->get()->keyBy('code');
        $headsById = $heads->keyBy('id');
        $ownIds = array_filter([$ownLedger->id, $ownContra?->id]);

        return array_map(fn (array $line) => $this->matchOne($line['chart'], $line['ledger'], $heads, $headsById, $ledgers, $ownLedger, $ownContra, $ownIds), $cells);
    }

    /**
     * @param  Collection<string, AccAccount>  $heads
     * @param  Collection<int, AccAccount>  $headsById
     * @param  Collection<string, AccAccount>  $ledgers
     * @param  list<int>  $ownIds
     * @return array{chart_account_id: ?int, ledger_account_id: ?int, match_status: string, match_note: ?string}
     */
    private function matchOne(string $chart, string $ledgerCell, Collection $heads, Collection $headsById, Collection $ledgers, AccAccount $ownLedger, ?AccAccount $ownContra, array $ownIds): array
    {
        $none = fn (string $note) => ['chart_account_id' => null, 'ledger_account_id' => null, 'match_status' => AccStatementLine::MATCH_UNMATCHED, 'match_note' => $note];

        [$headCode, $headName] = $this->books->codeAndName($chart);

        if ($chart === '') {
            return $none('Chart_of_Accounts is empty in the file.');
        }
        if ($headCode === null) {
            return $none('Chart_of_Accounts must be written as code_name.');
        }

        $head = $heads[$headCode] ?? null;

        if (! $head) {
            return $none("File says chart head {$headCode} {$headName}. It is not in Chart of Accounts.");
        }
        if (! $head->is_active) {
            return $none("File says chart head {$headCode} {$head->name}. It is inactive.");
        }
        if ($this->books->plain($headName) !== $this->books->plain($head->name)) {
            return $none("File says chart head {$headCode} named {$headName}. Chart of Accounts names it {$head->name}.");
        }

        $headOnly = fn (string $note) => ['chart_account_id' => $head->id, 'ledger_account_id' => null, 'match_status' => AccStatementLine::MATCH_HEAD_ONLY, 'match_note' => $note];

        if ($ledgerCell === '') {
            return $headOnly('Ledger is empty in the file.');
        }

        [$code, $name] = $this->books->codeAndName($ledgerCell);

        if ($code === null) {
            return $headOnly('Ledger must be written as code_name.');
        }

        $ledger = $ledgers[$code] ?? null;
        $reason = match (true) {
            ! $ledger                                                                      => "File says {$code} {$name}. It is not in Chart of Accounts.",
            $ledger->is_group                                                              => "Ledger {$code} is a group. Choose a ledger under it.",
            ! $ledger->is_active                                                           => "Ledger {$code} {$ledger->name} is inactive.",
            $this->books->plain($name) !== $this->books->plain($ledger->name)              => "File says {$code} named {$name}. Chart of Accounts names it {$ledger->name}.",
            $ledger->id === $ownLedger->id                                                 => "Ledger {$code} is this fund's own ledger. Choose another.",
            $ownContra && $ledger->id === $ownContra->id                                   => "Ledger {$code} is this fund's own contra ledger. Choose another.",
            default                                                                        => null,
        };

        if ($reason !== null) {
            return $headOnly($reason);
        }

        if ($ledger->parent_id !== $head->id) {
            $parent = $headsById[$ledger->parent_id] ?? null;

            return $none("File says chart head {$headCode} {$head->name}, but ledger {$code} is under ".($parent ? "{$parent->code} {$parent->name}" : 'another head').'. Nothing is selected.');
        }

        return ['chart_account_id' => $head->id, 'ledger_account_id' => $ledger->id, 'match_status' => AccStatementLine::MATCH_MATCHED, 'match_note' => null];
    }

    /**
     * The heads and ledgers the user may pick for a statement. The fund's own bank or cash ledger and its own
     * contra ledger are never offered, and a head with no ledger left is left out.
     *
     * @return array{heads: list<array<string, mixed>>, ledgers: list<array<string, mixed>>}
     */
    public function options(AccStatement $statement): array
    {
        $own = array_filter([$statement->account_id, $statement->contra_account_id]);
        $owners = $this->books->fundLedgerOwners($statement->company);

        $ledgers = AccAccount::where('level', self::LEDGER_LEVEL)
            ->where('is_group', false)
            ->where('is_active', true)
            ->whereNotIn('id', $own)
            ->orderBy('code')
            ->get(['id', 'parent_id', 'code', 'name'])
            ->map(fn (AccAccount $ledger) => [
                'id'      => $ledger->id,
                'head_id' => $ledger->parent_id,
                'code'    => $ledger->code,
                'name'    => $ledger->name,
                'text'    => $ledger->code.' – '.$ledger->name,
                'warn'    => $this->isOtherFundBank($owners, $ledger->id, $statement),
            ]);

        $heads = AccAccount::where('level', self::HEAD_LEVEL)
            ->where('is_group', true)
            ->where('is_active', true)
            ->whereIn('id', $ledgers->pluck('head_id')->unique()->all())
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (AccAccount $head) => ['id' => $head->id, 'code' => $head->code, 'name' => $head->name, 'text' => $head->code.' – '.$head->name]);

        return ['heads' => $heads->values()->all(), 'ledgers' => $ledgers->values()->all()];
    }

    /**
     * Check a pick and return what to save. Throws when it breaks a rule.
     *
     * @return array{head: ?AccAccount, ledger: ?AccAccount, warning: ?string}
     *
     * @throws ValidationException
     */
    public function validatePick(AccStatement $statement, ?int $headId, ?int $ledgerId): array
    {
        $head = null;
        $ledger = null;

        if ($headId !== null) {
            $head = AccAccount::where('level', self::HEAD_LEVEL)->where('is_group', true)->where('is_active', true)->find($headId);
            if (! $head) {
                $this->refuse('head_id', 'Choose an active chart head.');
            }
        }

        if ($ledgerId !== null) {
            if (! $head) {
                $this->refuse('ledger_id', 'Choose the chart head first.');
            }

            $ledger = AccAccount::where('level', self::LEDGER_LEVEL)->where('is_group', false)->where('is_active', true)->find($ledgerId);

            if (! $ledger) {
                $this->refuse('ledger_id', 'Choose an active ledger.');
            }
            if ($ledger->parent_id !== $head->id) {
                $this->refuse('ledger_id', 'That ledger is not under the chart head.');
            }
            if ($ledger->id === $statement->account_id) {
                $this->refuse('ledger_id', "{$ledger->code} is this fund's own ledger. Choose another.");
            }
            if ($statement->contra_account_id !== null && $ledger->id === $statement->contra_account_id) {
                $this->refuse('ledger_id', "{$ledger->code} is this fund's own contra ledger. Choose another.");
            }
        }

        $warning = $ledger && $this->isOtherFundBank($this->books->fundLedgerOwners($statement->company), $ledger->id, $statement)
            ? "That account's own statement will also post this transfer. Use its contra ledger to post it once."
            : null;

        return ['head' => $head, 'ledger' => $ledger, 'warning' => $warning];
    }

    /**
     * @param  array<int, array{fund_id: int, type: string}>  $owners
     */
    private function isOtherFundBank(array $owners, int $ledgerId, AccStatement $statement): bool
    {
        $owner = $owners[$ledgerId] ?? null;

        return $owner !== null && $owner['type'] === AccPartyControlHead::TYPE_FUND && $owner['fund_id'] !== $statement->chevron_account_id;
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
