<?php

namespace App\Services\NasFreights;

use App\Models\NasFreights\NasFreightsBooking;
use App\Models\NasFreights\NasFreightsBookingItem;
use Illuminate\Validation\ValidationException;

/**
 * Correcting a cover van that is already on a bill (plan 146), and how the booking edit page locks
 * such a van (plan 150). The van number and the supplier never change here: the bill rows hang on
 * them.
 */
class BookingItemCorrectionService
{
    /** The whole row is read-only on the booking edit page. */
    public const LOCK_ROW = 'row';

    /** Only the van number, the supplier and the remove button are locked. */
    public const LOCK_SUPPLIER = 'supplier';

    /** A supplier bill in one of these can still be edited, so it can take a corrected amount. */
    private const EDITABLE_SUPPLIER_BILL = ['Draft', 'Submitted'];

    public function __construct(private BookingItemStatusService $itemStatusService) {}

    /**
     * A van on a customer bill, or on a supplier bill that can no longer be edited, is locked whole.
     * A van on an editable supplier bill only keeps its number, supplier and place on the booking.
     * The Correct action does not follow these locks.
     *
     * @param  array<int, list<array{side: string, id: int, number: string, status: string}>>  $billsByVan
     * @return array<int, string> Van id => LOCK_ROW or LOCK_SUPPLIER. A van on no bill is left out
     */
    public function editLocks(array $billsByVan): array
    {
        return array_map(
            fn (array $bills) => in_array(BillBookingAmounts::CUSTOMER, array_column($bills, 'side'), true) || $this->confirmedSupplierBills($bills) !== []
                ? self::LOCK_ROW
                : self::LOCK_SUPPLIER,
            array_filter($billsByVan),
        );
    }

    /**
     * Save the corrected values and recalculate the booking. Call it inside a transaction that has
     * locked the booking's vans.
     *
     * @param  array<string, mixed>  $values  customer_rate, supplier_rate, demurrage_days,
     *                                        cus_demurrage_charge, sup_demurrage_charge, challan_no
     * @return list<string> The numbers of the bills the van is on
     *
     * @throws ValidationException
     */
    public function correct(NasFreightsBooking $booking, NasFreightsBookingItem $item, array $values): array
    {
        if ($booking->status === 'Rejected') {
            $this->refuse('This booking is rejected, so its cover vans cannot change.');
        }

        if ($item->isBlocked()) {
            $this->refuse("Cover van {$item->cover_van_no} is {$item->currentStatus()->value}. Restore it first.");
        }

        $bills = $this->itemStatusService->billsByVan($booking)[$item->id] ?? [];

        if ($bills === []) {
            $this->refuse("Cover van {$item->cover_van_no} is on no bill. Change it on the booking edit page.");
        }

        $confirmed = $this->confirmedSupplierBills($bills);

        if ($confirmed !== [] && $this->changesSupplierAmount($item, $values)) {
            $this->refuse("Cover van {$item->cover_van_no} is on ".implode(', ', $confirmed).', which is confirmed. Its supplier rate and demurrage cannot change.');
        }

        $item->fill($values);

        // Imported vans can hold an amount of their own: it follows the rate only when the rate changes.
        if ((float) $item->customer_rate !== (float) $item->getOriginal('customer_rate')) {
            $item->amount = $values['customer_rate'];
        }

        $item->save();
        $this->itemStatusService->recalculate($booking);

        return array_values(array_unique(array_column($bills, 'number')));
    }

    /**
     * The confirmed or paid supplier bills among a van's bills.
     *
     * @param  list<array{side: string, number: string, status: string}>  $bills
     * @return list<string>
     */
    public function confirmedSupplierBills(array $bills): array
    {
        $confirmed = array_filter($bills, fn (array $bill) => $bill['side'] === BillBookingAmounts::SUPPLIER
            && ! in_array($bill['status'], self::EDITABLE_SUPPLIER_BILL, true));

        return array_values(array_unique(array_column($confirmed, 'number')));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function changesSupplierAmount(NasFreightsBookingItem $item, array $values): bool
    {
        $before = [(float) $item->supplier_rate, (float) $item->demurrage_days * (float) $item->sup_demurrage_charge];
        $after = [(float) $values['supplier_rate'], (float) $values['demurrage_days'] * (float) $values['sup_demurrage_charge']];

        return abs($before[0] - $after[0]) > 0.009 || abs($before[1] - $after[1]) > 0.009;
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['reason' => $message]);
    }
}
