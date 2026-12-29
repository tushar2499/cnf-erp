<?php

namespace App\Http\Controllers\Chevron;

use App\Http\Controllers\Controller;
use App\Http\Requests\Chevron\Bill\PostBillVoucherRequest;
use App\Http\Requests\Chevron\Bill\PreviewBillVoucherRequest;
use App\Http\Requests\Chevron\Bill\ViewBillVoucherRequest;
use App\Models\Chevron\ChevronBill;
use App\Services\Accounting\BillVoucherService;
use App\Services\Accounting\VoucherViewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;

class BillVoucherController extends Controller
{
    public function __construct(private BillVoucherService $vouchers) {}

    public function view(ViewBillVoucherRequest $request, ChevronBill $bill, VoucherViewService $views): JsonResponse
    {
        // Read only, so the main branch reads another branch's voucher too.
        abort_unless($bill->isOpenToBranch((int) session('active_branch_id')), 404);

        $voucher = $bill->postedVoucher;
        abort_unless($voucher !== null, 404, 'No voucher is posted for this bill.');

        return response()->json($views->payload($voucher, 'Bill', $bill->bill_no, $bill->job_no));
    }

    /**
     * What posting the bill would create, for the confirm dialog.
     */
    public function preview(PreviewBillVoucherRequest $request, ChevronBill $bill): JsonResponse
    {
        $this->guardBranch($bill);

        $preview = $this->vouchers->preview($bill);

        return response()->json([
            'doc_no'  => $bill->bill_no,
            'details' => [
                ['label' => 'Voucher date', 'value' => $bill->bill_date?->format('d-M-Y') ?? '—'],
                ['label' => 'Customer', 'value' => $bill->party_name ?: '—'],
                ['label' => 'Job', 'value' => $bill->job_no ?: '—'],
                ['label' => 'Branch', 'value' => $bill->branch?->name ?? '—'],
                ['label' => 'Bill amount', 'value' => number_format((float) $bill->total_payable + (float) $bill->round_off, 2)],
                ['label' => 'Advance used', 'value' => number_format((float) $bill->advance_amount, 2)],
                ['label' => 'Due', 'value' => number_format((float) $bill->due_amount, 2)],
                ['label' => 'Receiptable cost', 'value' => number_format($preview['cost']['receiptable'], 2)],
                ['label' => 'Non-receiptable cost', 'value' => number_format($preview['cost']['non_receiptable'], 2)],
            ],
            'notes'        => $preview['notes'],
            'lock_message' => 'After posting, this bill cannot be edited or deleted. To change it, the voucher must be cancelled in Accounting.',
            'problems'     => $preview['problems'],
            'lines'        => array_map(
                fn (array $line) => Arr::only($line, ['account_code', 'account_name', 'debit', 'credit']),
                $preview['lines'],
            ),
        ]);
    }

    public function store(PostBillVoucherRequest $request, ChevronBill $bill): JsonResponse
    {
        $this->guardBranch($bill);

        $voucher = $this->vouchers->post($bill, $request->user()->id);

        return response()->json(['message' => "Voucher {$voucher->voucher_no} posted for {$bill->bill_no}."]);
    }

    private function guardBranch(ChevronBill $bill): void
    {
        abort_unless($bill->belongsToBranch((int) session('active_branch_id')), 404);
    }
}
