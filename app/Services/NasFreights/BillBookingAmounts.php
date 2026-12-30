<?php

namespace App\Services\NasFreights;

use App\Models\NasFreights\NasFreightsBookingItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * The amounts a customer or supplier bill row takes from its booking van (plan 146). The booking is
 * the only source of a rate and a demurrage: what a bill has stored, or a browser sends, is replaced.
 */
class BillBookingAmounts
{
    public const CUSTOMER = 'customer';

    public const SUPPLIER = 'supplier';

    /** Bill side => [van rate column, van demurrage charge column]. */
    private const SIDES = [
        self::CUSTOMER => ['customer_rate', 'cus_demurrage_charge'],
        self::SUPPLIER => ['supplier_rate', 'sup_demurrage_charge'],
    ];

    private const ROW_FIELDS = ['booking_id', 'booking_item_id', 'item_code', 'price', 'demurrage_day', 'demurrage_amount'];

    /**
     * The rows with price and demurrage taken from the booking. A row of no booking stays as it is.
     * Each row gets a booking_note: zero_rate (the van has no rate, the billed price is kept),
     * not_found (no single van matches the row, its amounts are kept) or null.
     *
     * @param  iterable<array<string, mixed>>  $rows
     * @param  iterable<array<string, mixed>>  $stored  The bill's saved rows. An amount the booking cannot give comes from them.
     * @param  Collection<int, Collection<int, NasFreightsBookingItem>>|null  $vans  Vans by booking id, when already loaded
     * @return list<array<string, mixed>>
     */
    public function apply(iterable $rows, string $side, iterable $stored = [], ?Collection $vans = null): array
    {
        [$rateColumn, $chargeColumn] = self::SIDES[$side];
        $rows = collect($rows)->values();
        $bookingIds = $rows->pluck('booking_id')->filter()->unique();
        $vans ??= $bookingIds->isEmpty() ? collect() : NasFreightsBookingItem::whereIn('booking_id', $bookingIds)->get()->groupBy('booking_id');
        $saved = collect($stored)->groupBy(fn (array $row) => $this->key($row));

        return $rows->map(function (array $row) use ($rateColumn, $chargeColumn, $vans, $saved) {
            $row['booking_note'] = null;

            if (empty($row['booking_id'])) {
                return $row;
            }

            $kept = $saved->get($this->key($row))?->shift() ?? $row;
            $van = $this->vanOf($row, $vans->get((int) $row['booking_id']) ?? collect());

            if (! $van) {
                return array_merge($row, [
                    'price'            => $kept['price'] ?? 0,
                    'demurrage_day'    => $kept['demurrage_day'] ?? 0,
                    'demurrage_amount' => $kept['demurrage_amount'] ?? 0,
                    'booking_note'     => 'not_found',
                ]);
            }

            $rate = (float) $van->{$rateColumn};
            $days = (float) $van->demurrage_days;
            $charge = (float) $van->{$chargeColumn};

            if ($rate == 0 && (float) ($kept['price'] ?? 0) > 0) {
                $rate = (float) $kept['price'];
                $row['booking_note'] = 'zero_rate';
            }

            return array_merge($row, [
                'price'            => $rate,
                'demurrage_day'    => $days,
                'demurrage_rate'   => $charge,
                'demurrage_amount' => round($days * $charge, 2),
            ]);
        })->all();
    }

    /**
     * What an edit page puts over each saved row: the booking's amounts, and the billed ones for "Was".
     *
     * @param  Collection<int, Model>  $items  Bill item models
     * @return list<array<string, mixed>> In the order of the items
     */
    public function forEdit(Collection $items, string $side): array
    {
        $stored = $this->rowsOf($items);

        return array_map(fn (array $current, array $billed) => [
            'price'                   => $current['price'],
            'demurrage_day'           => $current['demurrage_day'],
            'demurrage_rate'          => $current['demurrage_rate'] ?? 0,
            'demurrage_amount'        => $current['demurrage_amount'],
            'booking_note'            => $current['booking_note'],
            'billed_price'            => $billed['price'],
            'billed_demurrage_amount' => $billed['demurrage_amount'],
        ], $this->apply($stored, $side), $stored);
    }

    /**
     * Whether the booking no longer says what the saved bill says. Load items.booking.items first
     * when asking for a list of bills.
     */
    public function differs(Model $bill, string $side): bool
    {
        $stored = $this->rowsOf($bill->items);
        $vans = $bill->items->pluck('booking')->filter()->unique('id')->flatMap->items->groupBy('booking_id');

        foreach ($this->apply($stored, $side, [], $vans) as $i => $current) {
            if ($current['booking_note'] === 'zero_rate'
                || abs((float) $current['price'] - (float) $stored[$i]['price']) > 0.009
                || abs((float) $current['demurrage_amount'] - (float) $stored[$i]['demurrage_amount']) > 0.009) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  Collection<int, Model>  $items
     * @return list<array<string, mixed>>
     */
    public function rowsOf(Collection $items): array
    {
        return $items->map(fn (Model $item) => $item->only(self::ROW_FIELDS))->values()->all();
    }

    /**
     * The van the row was billed from: by its id, else the only van of that booking with that number.
     *
     * @param  array<string, mixed>  $row
     * @param  Collection<int, NasFreightsBookingItem>  $vans
     */
    private function vanOf(array $row, Collection $vans): ?NasFreightsBookingItem
    {
        $van = $vans->firstWhere('id', (int) ($row['booking_item_id'] ?? 0));

        if ($van) {
            return $van;
        }

        $named = $vans->filter(fn (NasFreightsBookingItem $item) => $item->hasVanNo($row['item_code'] ?? null));

        return $named->count() === 1 ? $named->first() : null;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function key(array $row): string
    {
        return ($row['booking_id'] ?? '').'|'.($row['item_code'] ?? '');
    }
}
