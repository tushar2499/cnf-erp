<?php

namespace App\Services\Chevron\BillDetails;

use Illuminate\Support\Facades\DB;

/**
 * The prefix each customer prints in its bill numbers, against the prefix the database holds
 * (context/plans/078, sheet `Customers`). Reads only.
 */
final class BillDetailCustomerPrefixes
{
    /** A paper prefix is clear when at least this share of the customer's blocks print it. */
    private const CLEAR_SHARE = 0.9;

    public const SAME = 'SAME';

    public const CHANGE = 'CHANGE';

    public const TAKEN = 'TAKEN';

    public const UNSURE = 'UNSURE';

    public const NOT_READ = 'NOT_READ';

    public const NEW_CUSTOMER = 'NEW_CUSTOMER';

    /**
     * @param  list<BillDetailMatch>  $matches
     * @param  list<BillDetailNewBill>  $newBills
     * @return list<array{customer_id: string, customer: string, erp_prefix: string, file_prefix: string, other_prefixes: string, files: int, bills: int, status: string}>
     */
    public function rows(array $matches, array $newBills): array
    {
        $customers = [];
        $held = [];
        foreach (DB::table('chevron_customers')->orderBy('id')->get(['customer_id', 'name', 'prefix']) as $customer) {
            $customers[BillDetailJobFinder::normal((string) $customer->name)] ??= $customer;
            $held[strtoupper(trim((string) $customer->prefix))] = BillDetailJobFinder::normal((string) $customer->name);
        }

        $numbers = [];
        foreach ($newBills as $bill) {
            $numbers[spl_object_id($bill->block)] = [$bill->customer, $bill->billNo];
        }

        $seen = [];
        foreach ($matches as $match) {
            [$name, $billNo] = $numbers[spl_object_id($match->block)] ?? [$match->customerName(), $match->bill?->billNo ?? $match->block->billNo()];
            $key = BillDetailJobFinder::normal($name);
            if ($key === '') {
                continue;
            }

            $seen[$key] ??= ['name' => $name, 'files' => [], 'bills' => [], 'parties' => []];
            $seen[$key]['files'][$match->block->file] = true;
            $seen[$key]['bills'][strtoupper($billNo)] = true;
            if ($match->block->party !== null) {
                $seen[$key]['parties'][$match->block->party] = ($seen[$key]['parties'][$match->block->party] ?? 0) + 1;
            }
        }

        // Of two customers that print the same letters, the one with more files gets them.
        uasort($seen, fn (array $a, array $b) => count($b['files']) <=> count($a['files']));

        $claimed = [];
        $rows = [];
        foreach ($seen as $key => $found) {
            $customer = $customers[$key] ?? null;
            $parties = $found['parties'];
            arsort($parties);
            $top = (string) (array_key_first($parties) ?? '');
            $erp = strtoupper(trim((string) ($customer->prefix ?? '')));

            $status = match (true) {
                $customer === null                                                        => self::NEW_CUSTOMER,
                $top === ''                                                               => self::NOT_READ,
                $parties[$top] / array_sum($parties) < self::CLEAR_SHARE                  => self::UNSURE,
                $top === $erp                                                             => self::SAME,
                (isset($held[$top]) && $held[$top] !== $key) || isset($claimed[$top])     => self::TAKEN,
                default                                                                   => self::CHANGE,
            };
            if ($status === self::CHANGE) {
                $claimed[$top] = true;
            }

            $others = array_slice($parties, 1, null, true);
            $rows[] = [
                'customer_id'    => (string) ($customer->customer_id ?? ''),
                'customer'       => (string) ($customer->name ?? $found['name']),
                'erp_prefix'     => $erp,
                'file_prefix'    => $top,
                'other_prefixes' => implode(' ', array_map(fn (string $party, int $count) => $party.':'.$count, array_keys($others), $others)),
                'files'          => count($found['files']),
                'bills'          => count($found['bills']),
                'status'         => $status,
            ];
        }

        return $rows;
    }
}
