<?php

namespace App\Http\Controllers\Chevron;

use App\Http\Controllers\Controller;
use App\Http\Requests\Chevron\MoneyReceipt\PostMoneyReceiptVoucherRequest;
use App\Http\Requests\Chevron\MoneyReceipt\PreviewMoneyReceiptVoucherRequest;
use App\Http\Requests\Chevron\MoneyReceipt\ViewMoneyReceiptVoucherRequest;
use App\Models\Chevron\ChevronMoneyReceipt;
use App\Services\Accounting\MoneyReceiptVoucherService;
use App\Services\Accounting\VoucherViewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;

class MoneyReceiptVoucherController extends Controller
{
    public function __construct(private MoneyReceiptVoucherService $vouchers) {}

    public function view(ViewMoneyReceiptVoucherRequest $request, ChevronMoneyReceipt $moneyReceipt, VoucherViewService $views): JsonResponse
    {
        abort_unless($moneyReceipt->isOpenToBranch((int) session('active_branch_id')), 404);

        $voucher = $moneyReceipt->postedVoucher;
        abort_unless($voucher !== null, 404, 'No voucher is posted for this receipt.');

        $jobNo = $moneyReceipt->allocations()
            ->with('job:id,job_no')
            ->get()
            ->pluck('job.job_no')
            ->filter()
            ->implode(', ');

        return response()->json($views->payload($voucher, 'Money Receipt', $moneyReceipt->receipt_no, $jobNo));
    }

    /**
     * What posting the receipt would create, for the confirm dialog.
     */
    public function preview(PreviewMoneyReceiptVoucherRequest $request, ChevronMoneyReceipt $moneyReceipt): JsonResponse
    {
        $this->guardBranch($moneyReceipt);

        $preview = $this->vouchers->preview($moneyReceipt);

        return response()->json([
            'doc_no'  => $moneyReceipt->receipt_no,
            'details' => [
                ['label' => 'Voucher date', 'value' => $moneyReceipt->receipt_date->format('d-M-Y')],
                ['label' => 'Customer', 'value' => $moneyReceipt->party_name],
            ],
            'notes'        => [],
            'lock_message' => 'After posting, this receipt cannot be edited or deleted. To change it, the voucher must be cancelled in Accounting.',
            'problems'     => $preview['problems'],
            'lines'        => array_map(
                fn (array $line) => Arr::only($line, ['account_code', 'account_name', 'debit', 'credit']),
                $preview['lines'],
            ),
        ]);
    }

    public function store(PostMoneyReceiptVoucherRequest $request, ChevronMoneyReceipt $moneyReceipt): JsonResponse
    {
        $this->guardBranch($moneyReceipt);

        $voucher = $this->vouchers->post($moneyReceipt, $request->user()->id);

        return response()->json(['message' => "Voucher {$voucher->voucher_no} posted for {$moneyReceipt->receipt_no}."]);
    }

    private function guardBranch(ChevronMoneyReceipt $receipt): void
    {
        abort_unless($receipt->belongsToBranch((int) session('active_branch_id')), 404);
    }
}
