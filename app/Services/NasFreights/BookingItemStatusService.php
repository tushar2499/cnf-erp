<?php

namespace App\Services\NasFreights;

use App\Enums\NasFreights\BookingItemStatusEnum;
use App\Models\NasFreights\NasFreightsBooking;
use App\Models\NasFreights\NasFreightsBookingItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rejecting, refunding and restoring one van of a transport booking, and keeping such a van off
 * the customer and supplier bills (plan 130).
 */
class BookingItemStatusService
{
    /** Bill side => [bill rows table, bills table, bill number column]. */
    private const BILLS = [
        'customer' => ['nas_freights_customer_bill_items', 'nas_freights_customer_bills', 'bill_no'],
        'supplier' => ['nas_freights_supplier_bill_items', 'nas_freights_supplier_bills', 'pay_order_no'],
    ];

    /**
     * The numbers of the customer and supplier bills each van is on.
     *
     * @return array<int, list<string>> Van id => bill numbers
     */
    public function billNumbers(NasFreightsBooking $booking): array
    {
        return array_map(
            fn (array $bills) => array_values(array_unique(array_column($bills, 'number'))),
            $this->billsByVan($booking),
        );
    }

    /**
     * The customer and supplier bills each van is on.
     *
     * A bill row belongs to a van by its id. Vans used to be recreated on every edit, so an old row
     * can hold an id that is gone: it is matched by van number then, and when no van has that number
     * it counts for every van of the booking.
     *
     * @return array<int, list<array{side: string, id: int, number: string, status: string}>> Van id => bills
     */
    public function billsByVan(NasFreightsBooking $booking): array
    {
        $items = $booking->items()->get();
        $bills = $items->mapWithKeys(fn (NasFreightsBookingItem $item) => [$item->id => []])->all();

        if ($items->isEmpty()) {
            return $bills;
        }

        foreach (self::BILLS as $side => [$rowsTable, $billsTable, $numberColumn]) {
            $rows = DB::table($rowsTable.' as r')
                ->join($billsTable.' as b', 'b.id', '=', 'r.bill_id')
                ->where('r.booking_id', $booking->id)
                ->get(['r.booking_item_id', 'r.item_code', 'b.id as bill_id', 'b.'.$numberColumn.' as number', 'b.status']);

            foreach ($rows as $row) {
                $vans = $this->vansOfRow($items, (int) $row->booking_item_id, $row->item_code);

                foreach ($vans->isEmpty() ? $items : $vans as $item) {
                    $bills[$item->id][] = ['side' => $side, 'id' => (int) $row->bill_id, 'number' => (string) $row->number, 'status' => (string) $row->status];
                }
            }
        }

        return $bills;
    }

    /**
     * Change a van's status and recalculate the booking. Call it inside a transaction.
     *
     * @throws ValidationException
     */
    public function change(NasFreightsBooking $booking, NasFreightsBookingItem $item, BookingItemStatusEnum $status, ?string $reason): void
    {
        $booking = NasFreightsBooking::lockForUpdate()->findOrFail($booking->id);
        $item = NasFreightsBookingItem::lockForUpdate()->findOrFail($item->id);

        if ($booking->status === 'Rejected') {
            $this->refuse('This booking is rejected, so its cover vans cannot change.');
        }

        if ($item->currentStatus() === $status) {
            $this->refuse("Cover van {$item->cover_van_no} is already {$status->value}.");
        }

        if ($status !== BookingItemStatusEnum::Active) {
            $this->refuseBilled("Cover van {$item->cover_van_no}", $this->billNumbers($booking)[$item->id] ?? []);
        }

        $item->update([
            'status'            => $status,
            'status_reason'     => $status === BookingItemStatusEnum::Active ? null : $reason,
            'status_changed_by' => auth()->id(),
            'status_changed_at' => now(),
        ]);

        $this->recalculate($booking);
    }

    /**
     * @throws ValidationException
     */
    public function refuseBilledBooking(NasFreightsBooking $booking): void
    {
        $this->refuseBilled("Booking {$booking->job_no}", array_values(array_unique(array_merge(...array_values($this->billNumbers($booking)) ?: [[]]))));
    }

    /**
     * Set the booking amounts from its Active vans, the way the booking form adds them up.
     */
    public function recalculate(NasFreightsBooking $booking): void
    {
        $base = (float) $booking->items()->get()->reject->isBlocked()->sum('amount');
        $tds = $base * (float) $booking->tds_percent / 100;
        $vat = $base * (float) $booking->vat_percent / 100;
        $ait = $base * (float) $booking->ait_percent / 100;

        $booking->update([
            'tds_amount'   => round($tds, 2),
            'vat_amount'   => round($vat, 2),
            'ait_amount'   => round($ait, 2),
            'total_amount' => round($base + $tds + $vat + $ait, 2),
            'updated_by'   => auth()->id(),
        ]);
        // The amounts may stay the same: the shown "last updated" date must still move.
        $booking->touch();
    }

    /**
     * Refuse bill rows whose van is rejected or refunded, or whose booking is rejected. Call it
     * inside the transaction that saves the bill: the vans stay locked until the bill is saved.
     *
     * @param  array<int, array<string, mixed>>  $rows  Posted rows with booking_id, booking_item_id and item_code
     *
     * @throws ValidationException
     */
    public function refuseUnbillableRows(array $rows): void
    {
        $rows = collect($rows)->filter(fn (array $row) => ! empty($row['booking_id']) || ! empty($row['booking_item_id']));

        if ($rows->isEmpty()) {
            return;
        }

        $items = NasFreightsBookingItem::with('booking')
            ->where(fn ($query) => $query
                ->whereIn('booking_id', $rows->pluck('booking_id')->filter()->unique()->values())
                ->orWhereIn('id', $rows->pluck('booking_item_id')->filter()->unique()->values()))
            ->lockForUpdate()
            ->get();
        $rejectedBookings = NasFreightsBooking::where('status', 'Rejected')
            ->whereIn('id', $rows->pluck('booking_id')->filter()->unique()->values())
            ->pluck('job_no', 'id');

        $problems = $rows->map(function (array $row) use ($items, $rejectedBookings) {
            $bookingId = (int) ($row['booking_id'] ?? 0);
            $code = $row['item_code'] ?? null;

            if ($rejectedBookings->has($bookingId)) {
                return "{$code} (booking {$rejectedBookings[$bookingId]} is rejected)";
            }

            $item = $items->firstWhere('id', (int) ($row['booking_item_id'] ?? 0));
            $vans = $item ? collect([$item]) : $this->vansOfRow($items->where('booking_id', $bookingId), 0, $code);

            if ($vans->isEmpty() || $vans->contains(fn (NasFreightsBookingItem $van) => $van->isBillable())) {
                return null;
            }

            $van = $vans->first();
            $status = $van->isBlocked() ? $van->currentStatus()->value : 'Rejected';

            return "{$van->cover_van_no} ({$van->booking?->job_no}, ".strtolower($status).')';
        })->filter()->unique();

        if ($problems->isNotEmpty()) {
            $this->refuse('Remove these cover vans from the bill, they cannot be billed: '.$problems->implode(', ').'.', 'items');
        }
    }

    /**
     * @param  Collection<int, NasFreightsBookingItem>  $items  Vans of one booking
     * @return Collection<int, NasFreightsBookingItem>
     */
    private function vansOfRow(Collection $items, int $itemId, ?string $vanNo): Collection
    {
        $byId = $items->where('id', $itemId);

        return $byId->isNotEmpty()
            ? $byId
            : $items->filter(fn (NasFreightsBookingItem $item) => $item->hasVanNo($vanNo));
    }

    /**
     * @param  list<string>  $numbers
     */
    private function refuseBilled(string $what, array $numbers): void
    {
        if ($numbers !== []) {
            $this->refuse("{$what} is on ".implode(', ', $numbers).'. Remove it from there first.');
        }
    }

    private function refuse(string $message, string $field = 'status'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
