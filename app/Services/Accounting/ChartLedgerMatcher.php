<?php

namespace App\Services\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccPartyLedger;

/**
 * Finds the ledger the chart of accounts already has for a customer of one business, so that the customer does not get
 * a second one (context/plans/128). The chart names such a ledger "PREFIX_Name_Address_Import" or "Name_Export".
 */
class ChartLedgerMatcher
{
    /** Spellings that are the same word in a company name. */
    private const SAME_WORDS = ['ltd' => 'limited', 'co' => 'company', 'pvt' => 'private'];

    /**
     * The one free, active ledger of the group with the customer's name and the ending. Null when there is none, and
     * when there are several, because a wrong pick would give the customer someone else's balance.
     */
    public function find(int $groupId, string $customerName, string $ending): ?AccAccount
    {
        $wanted = $this->plain($customerName);
        if ($wanted === '') {
            return null;
        }

        $matches = AccAccount::where('parent_id', $groupId)
            ->where('is_group', false)
            ->where('is_active', true)
            ->whereNotIn('id', AccPartyLedger::select('account_id'))
            ->get()
            ->filter(fn (AccAccount $ledger) => in_array($wanted, $this->possibleNames($ledger->name, $ending), true));

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /**
     * The parts of a ledger name, any of which can be the customer's name. None when the ledger lacks the ending.
     *
     * @return list<string>
     */
    private function possibleNames(string $ledgerName, string $ending): array
    {
        $ledgerName = trim($ledgerName);
        if (! str_ends_with(mb_strtolower($ledgerName), mb_strtolower($ending))) {
            return [];
        }

        return array_map($this->plain(...), explode('_', mb_substr($ledgerName, 0, -mb_strlen($ending))));
    }

    /** A name in small letters, without punctuation, and with "Ltd." and the like written in full. */
    private function plain(string $name): string
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_map(fn (string $word) => self::SAME_WORDS[$word] ?? $word, $words));
    }
}
