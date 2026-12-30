<?php

namespace App\Http\Controllers\Chevron;

use App\Http\Controllers\Controller;
use App\Http\Requests\Chevron\MoneyReceipt\IndexMoneyReceiptRequest;
use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronMoneyReceipt;
use App\Models\Chevron\ChevronMoneyReceiptItem;
use App\Models\Chevron\ChevronMoneyRefund;
use Illuminate\Support\Collection;
use Yajra\DataTables\Facades\DataTables;

/**
 * Customer-wise advance balance: advance received through Advance money receipts, minus the part
 * already used on bills ("Advance Adjustment" payment rows of Bill receipts and advance applied directly
 * on bills) and the part paid back through money refunds. All are read straight from the documents, so the
 * balance can never drift from them.
 */
class AdvanceBalanceController extends Controller
{
    public function index(IndexMoneyReceiptRequest $request)
    {
        $branchId = (int) session('active_branch_id');

        if ($request->ajax()) {
            $received = ChevronMoneyReceipt::query()
                ->selectRaw('COALESCE(SUM(total_amount), 0)')
                ->whereColumn('party_id', 'chevron_customers.id')
                ->where('branch_id', $branchId)
                ->where('receipt_type', ChevronMoneyReceipt::TYPE_ADVANCE);

            $adjusted = ChevronMoneyReceiptItem::query()
                ->selectRaw('COALESCE(SUM(chevron_money_receipt_items.amount), 0)')
                ->join('chevron_money_receipts as adjusting', 'adjusting.id', '=', 'chevron_money_receipt_items.receipt_id')
                ->whereColumn('adjusting.party_id', 'chevron_customers.id')
                ->where('adjusting.branch_id', $branchId)
                ->where('adjusting.receipt_type', ChevronMoneyReceipt::TYPE_BILL)
                ->where('chevron_money_receipt_items.payment_type', ChevronMoneyReceipt::ADVANCE_ADJUSTMENT);

            $excess = ChevronMoneyReceipt::excessAllocations($branchId)
                ->selectRaw('COALESCE(SUM(excess_amount), 0)')
                ->whereHas('receipt', fn ($q) => $q->whereColumn('party_id', 'chevron_customers.id'));

            $appliedOnBills = ChevronBill::query()
                ->selectRaw('COALESCE(SUM(chevron_bills.advance_amount), 0)')
                ->whereColumn('chevron_bills.customer_id', 'chevron_customers.id')
                ->where('chevron_bills.branch_id', $branchId);

            $refunded = ChevronMoneyRefund::query()
                ->selectRaw('COALESCE(SUM(chevron_money_refunds.amount), 0)')
                ->whereColumn('chevron_money_refunds.customer_id', 'chevron_customers.id')
                ->where('chevron_money_refunds.branch_id', $branchId);

            $query = ChevronCustomer::query()
                ->select(['chevron_customers.id', 'chevron_customers.customer_id', 'chevron_customers.name'])
                ->selectSub($received, 'advance_received')
                ->selectSub($adjusted, 'advance_adjusted_receipts')
                ->selectSub($appliedOnBills, 'advance_adjusted_bills')
                ->selectSub($excess, 'advance_excess')
                ->selectSub($refunded, 'advance_refunded')
                // Customers with an Advance receipt, with money collected above a bill, or with a refund.
                ->where(fn ($listed) => $listed
                    ->whereExists(fn ($q) => $q->selectRaw('1')
                        ->from('chevron_money_receipts as advance_receipts')
                        ->whereColumn('advance_receipts.party_id', 'chevron_customers.id')
                        ->where('advance_receipts.branch_id', $branchId)
                        ->where(fn ($type) => $type->where('advance_receipts.receipt_type', ChevronMoneyReceipt::TYPE_ADVANCE)
                            ->orWhereExists(fn ($excessRow) => $excessRow->selectRaw('1')
                                ->from('chevron_money_receipt_allocations as excess_rows')
                                ->whereColumn('excess_rows.receipt_id', 'advance_receipts.id')
                                ->where('excess_rows.excess_amount', '>', 0))))
                    ->orWhereExists(fn ($q) => $q->selectRaw('1')
                        ->from('chevron_money_refunds as customer_refunds')
                        ->whereColumn('customer_refunds.customer_id', 'chevron_customers.id')
                        ->where('customer_refunds.branch_id', $branchId)));

            return DataTables::of($query)
                ->addIndexColumn()
                ->editColumn('advance_received', fn ($r) => number_format($r->advance_received + $r->advance_excess, 2))
                ->addColumn('advance_adjusted', fn ($r) => number_format($r->advance_adjusted_receipts + $r->advance_adjusted_bills, 2))
                ->editColumn('advance_refunded', fn ($r) => number_format((float) $r->advance_refunded, 2))
                ->addColumn('balance', function ($r) {
                    $balance = round($r->advance_received + $r->advance_excess - $r->advance_adjusted_receipts - $r->advance_adjusted_bills - $r->advance_refunded, 2);

                    return $balance < 0 ? '<span class="text-danger">'.number_format($balance, 2).'</span>' : number_format($balance, 2);
                })
                ->addColumn('action', fn ($r) => '<a href="'.route('chevron.cnf.advance-balances.show', $r->id).'" class="btn btn-sm btn-outline-info py-0 px-2" title="View statement"><i class="fa fa-file-lines me-1"></i>Statement</a>')
                ->orderColumn('advance_received', '(advance_received + advance_excess) $1')
                ->orderColumn('advance_adjusted', '(advance_adjusted_receipts + advance_adjusted_bills) $1')
                ->rawColumns(['balance', 'action'])
                ->make(true);
        }

        $received = (float) ChevronMoneyReceipt::where('branch_id', $branchId)
            ->where('receipt_type', ChevronMoneyReceipt::TYPE_ADVANCE)
            ->whereNotNull('party_id')
            ->sum('total_amount');
        $received += (float) ChevronMoneyReceipt::excessAllocations($branchId)
            ->whereHas('receipt', fn ($q) => $q->whereNotNull('party_id'))
            ->sum('excess_amount');
        $adjusted = (float) ChevronMoneyReceiptItem::where('payment_type', ChevronMoneyReceipt::ADVANCE_ADJUSTMENT)
            ->whereHas('receipt', fn ($q) => $q->where('branch_id', $branchId)->where('receipt_type', ChevronMoneyReceipt::TYPE_BILL))
            ->sum('amount');
        $adjusted += (float) ChevronBill::where('branch_id', $branchId)->whereNotNull('customer_id')->sum('advance_amount');

        $refunded = (float) ChevronMoneyRefund::where('branch_id', $branchId)->sum('amount');

        return view('chevron.cnf.advance-balances.index', [
            'received' => round($received, 2),
            'adjusted' => round($adjusted, 2),
            'refunded' => round($refunded, 2),
            'balance'  => round($received - $adjusted - $refunded, 2),
        ]);
    }

    public function show(IndexMoneyReceiptRequest $request, ChevronCustomer $customer)
    {
        $branchId = (int) session('active_branch_id');

        $entries = $this->statementEntries($branchId, $customer->id);
        $received = round($entries->sum('credit'), 2);
        $adjusted = round($entries->where('kind', 'Adjusted')->sum('debit'), 2);
        $refunded = round($entries->where('kind', 'Refunded')->sum('debit'), 2);

        return view('chevron.cnf.advance-balances.show', [
            'customer' => $customer,
            'entries'  => $entries,
            'received' => $received,
            'adjusted' => $adjusted,
            'refunded' => $refunded,
            'balance'  => round($received - $adjusted - $refunded, 2),
        ]);
    }

    /**
     * Chronological statement lines (advance received / adjusted / refunded) with a running balance.
     * On one date the received lines come first, so an advance used the same day never shows a negative balance.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function statementEntries(int $branchId, int $partyId): Collection
    {
        $credits = ChevronMoneyReceipt::with('allocations.job:id,job_no')
            ->where('branch_id', $branchId)
            ->where('party_id', $partyId)
            ->where('receipt_type', ChevronMoneyReceipt::TYPE_ADVANCE)
            ->get()
            ->map(function (ChevronMoneyReceipt $receipt) {
                $jobNos = $receipt->allocations->pluck('job.job_no')->filter()->implode(', ');

                return [
                    'sort'      => $receipt->receipt_date?->format('Y-m-d').'-0-'.str_pad((string) $receipt->id, 10, '0', STR_PAD_LEFT),
                    'date'      => $receipt->receipt_date,
                    'receipt'   => $receipt,
                    'bill'      => null,
                    'kind'      => 'Received',
                    'reference' => $jobNos !== '' ? $jobNos : 'General advance',
                    'credit'    => (float) $receipt->total_amount,
                    'debit'     => 0.0,
                ];
            });

        $excessCredits = ChevronMoneyReceipt::excessAllocations($branchId)
            ->whereHas('receipt', fn ($q) => $q->where('party_id', $partyId))
            ->with(['receipt', 'bill:id,bill_no'])
            ->get()
            ->groupBy('receipt_id')
            ->map(function (Collection $rows) {
                $receipt = $rows->first()->receipt;

                return [
                    'sort'      => $receipt->receipt_date?->format('Y-m-d').'-0-'.str_pad((string) $receipt->id, 10, '0', STR_PAD_LEFT),
                    'date'      => $receipt->receipt_date,
                    'receipt'   => $receipt,
                    'bill'      => null,
                    'kind'      => 'Received',
                    'reference' => 'Over '.($rows->pluck('bill.bill_no')->filter()->implode(', ') ?: 'bill'),
                    'credit'    => (float) $rows->sum('excess_amount'),
                    'debit'     => 0.0,
                ];
            })
            ->values()
            ->toBase();

        $debits = ChevronMoneyReceiptItem::with('receipt.allocations.bill:id,bill_no')
            ->where('payment_type', ChevronMoneyReceipt::ADVANCE_ADJUSTMENT)
            ->whereHas('receipt', fn ($q) => $q
                ->where('branch_id', $branchId)
                ->where('party_id', $partyId)
                ->where('receipt_type', ChevronMoneyReceipt::TYPE_BILL))
            ->get()
            ->map(function (ChevronMoneyReceiptItem $item) {
                $receipt = $item->receipt;

                return [
                    'sort'      => $receipt->receipt_date?->format('Y-m-d').'-1-'.str_pad((string) $receipt->id, 10, '0', STR_PAD_LEFT),
                    'date'      => $receipt->receipt_date,
                    'receipt'   => $receipt,
                    'bill'      => null,
                    'kind'      => 'Adjusted',
                    'reference' => $receipt->allocations->pluck('bill.bill_no')->filter()->implode(', ') ?: '—',
                    'credit'    => 0.0,
                    'debit'     => (float) $item->amount,
                ];
            });

        $billDebits = ChevronBill::where('branch_id', $branchId)
            ->where('customer_id', $partyId)
            ->where('advance_amount', '>', 0)
            ->with('job:id,job_no')
            ->get()
            ->map(fn (ChevronBill $bill) => [
                'sort'      => $bill->bill_date?->format('Y-m-d').'-1-'.str_pad((string) $bill->id, 10, '0', STR_PAD_LEFT),
                'date'      => $bill->bill_date,
                'receipt'   => null,
                'bill'      => $bill,
                'kind'      => 'Adjusted',
                'reference' => $bill->job_no ?: '—',
                'credit'    => 0.0,
                'debit'     => (float) $bill->advance_amount,
            ]);

        $refunds = ChevronMoneyRefund::where('branch_id', $branchId)
            ->where('customer_id', $partyId)
            ->get()
            ->map(fn (ChevronMoneyRefund $refund) => [
                'sort'      => $refund->refund_date?->format('Y-m-d').'-2-'.str_pad((string) $refund->id, 10, '0', STR_PAD_LEFT),
                'date'      => $refund->refund_date,
                'receipt'   => null,
                'bill'      => null,
                'refund'    => $refund,
                'kind'      => 'Refunded',
                'reference' => $refund->note ?: '—',
                'credit'    => 0.0,
                'debit'     => (float) $refund->amount,
            ]);

        $running = 0.0;

        return $credits->toBase()->concat($excessCredits)->concat($debits)->concat($billDebits)->concat($refunds)
            ->sortBy('sort')
            ->values()
            ->map(function (array $entry) use (&$running) {
                $running = round($running + $entry['credit'] - $entry['debit'], 2);
                $entry['balance'] = $running;

                return $entry;
            });
    }
}
