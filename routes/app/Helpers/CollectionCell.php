<?php

namespace App\Helpers;

use Illuminate\Database\Eloquent\Model;

/**
 * The Received and Balance cells of a bill list. The bill uses HasBillCollections. Only numbers go into the HTML.
 */
class CollectionCell
{
    private const BADGES = [
        'Partial' => 'bg-warning text-dark',
        'Paid'    => 'bg-success',
        'Settled' => 'bg-info text-dark',
        'Excess'  => 'bg-primary',
    ];

    /**
     * Money received, with a line for each of AIT, VAT and Settled that is not zero.
     * A list with its own Settled column passes false.
     */
    public static function received(Model $bill, bool $withSettled = true): string
    {
        $html = number_format((float) $bill->received_amount, 2);

        $lines = ['AIT' => 'received_ait', 'VAT' => 'received_vat'] + ($withSettled ? ['Settled' => 'settled_amount'] : []);

        foreach ($lines as $label => $column) {
            if ((float) $bill->{$column} > 0) {
                $html .= '<div class="small text-muted text-nowrap">'.$label.' '.number_format((float) $bill->{$column}, 2).'</div>';
            }
        }

        return $html;
    }

    public static function balance(Model $bill): string
    {
        $html = number_format($bill->balance, 2);
        $state = $bill->collectionState();

        if ($state === null) {
            return $html;
        }

        $label = $state === 'Excess' ? 'Excess '.number_format((float) $bill->excess_amount, 2) : $state;

        return $html.'<div><span class="badge '.self::BADGES[$state].'">'.$label.'</span></div>';
    }
}
