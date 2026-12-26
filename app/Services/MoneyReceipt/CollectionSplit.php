<?php

namespace App\Services\MoneyReceipt;

/**
 * How one bill row of a money receipt counts against the bill (context/plans/067 and 068).
 *
 * Amount is money received. AIT and VAT are tax the customer deducted at source. Settle writes off what is
 * still unpaid. A row that leaves nothing unpaid is settled by itself. Money above the balance is the excess, which becomes the party's advance.
 */
class CollectionSplit
{
    /**
     * @return array{amount: float, ait_amount: float, vat_amount: float, settled_amount: float, excess_amount: float, is_settled: bool}
     */
    public static function make(float $balance, float $amount, float $ait, float $vat, bool $settle): array
    {
        $amount = round($amount, 2);
        $ait = round($ait, 2);
        $vat = round($vat, 2);
        $short = round($balance - $amount - $ait - $vat, 2);

        return [
            'amount'         => $amount,
            'ait_amount'     => $ait,
            'vat_amount'     => $vat,
            'settled_amount' => $settle && $short > 0 ? $short : 0.0,
            'excess_amount'  => $short < 0 ? round(-$short, 2) : 0.0,
            'is_settled'     => $settle || $short <= 0,
        ];
    }

    /**
     * Why the row cannot be saved, as the input it belongs to and the message, or null when it can.
     *
     * @param  array{amount: float, ait_amount: float, vat_amount: float, is_settled: bool}  $split
     * @return array{0: string, 1: string}|null
     */
    public static function problem(float $balance, array $split): ?array
    {
        if ($balance <= 0) {
            return ['amount', 'This bill is already fully collected.'];
        }

        if ($split['amount'] + $split['ait_amount'] + $split['vat_amount'] <= 0 && ! $split['is_settled']) {
            return ['amount', 'Enter an Amount, AIT or VAT, or tick Settle.'];
        }

        if (round($split['ait_amount'] + $split['vat_amount'] - $balance, 2) > 0) {
            return ['ait', 'AIT and VAT together cannot be more than the balance of '.number_format($balance, 2).'.'];
        }

        return null;
    }
}
