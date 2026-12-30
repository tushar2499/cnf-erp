<?php

namespace App\Http\Controllers\Chevron;

use App\Http\Controllers\Controller;
use App\Http\Requests\Chevron\MoneyRefund\PostMoneyRefundVoucherRequest;
use App\Http\Requests\Chevron\MoneyRefund\PreviewMoneyRefundVoucherRequest;
use App\Http\Requests\Chevron\MoneyRefund\ViewMoneyRefundVoucherRequest;
use App\Models\Chevron\ChevronMoneyRefund;
use App\Services\Accounting\MoneyRefundVoucherService;
use App\Services\Accounting\VoucherViewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;

class MoneyRefundVoucherController extends Controller
{
    public function __construct(private MoneyRefundVoucherService $vouchers) {}

    public function view(ViewMoneyRefundVoucherRequest $request, ChevronMoneyRefund $moneyRefund, VoucherViewService $views): JsonResponse
    {
        abort_unless($moneyRefund->isOpenToBranch((int) session('active_branch_id')), 404);

        $voucher = $moneyRefund->postedVoucher;
        abort_unless($voucher !== null, 404, 'No voucher is posted for this refund.');

        return response()->json($views->payload($voucher, 'Money Refund', $moneyRefund->refund_no, ''));
    }

    /**
     * What posting the refund would create, for the confirm dialog.
     */
    public function preview(PreviewMoneyRefundVoucherRequest $request, ChevronMoneyRefund $moneyRefund): JsonResponse
    {
        $this->guardBranch($moneyRefund);

        $preview = $this->vouchers->preview($moneyRefund);

        return response()->json([
            'doc_no'  => $moneyRefund->refund_no,
            'details' => [
                ['label' => 'Voucher date', 'value' => $moneyRefund->refund_date->format('d-M-Y')],
                ['label' => 'Customer', 'value' => $moneyRefund->customer_name],
            ],
            'notes'        => [],
            'lock_message' => 'After posting, this refund cannot be edited or deleted. To change it, the voucher must be cancelled in Accounting.',
            'problems'     => $preview['problems'],
            'lines'        => array_map(
                fn (array $line) => Arr::only($line, ['account_code', 'account_name', 'debit', 'credit']),
                $preview['lines'],
            ),
        ]);
    }

    public function store(PostMoneyRefundVoucherRequest $request, ChevronMoneyRefund $moneyRefund): JsonResponse
    {
        $this->guardBranch($moneyRefund);

        $voucher = $this->vouchers->post($moneyRefund, $request->user()->id);

        return response()->json(['message' => "Voucher {$voucher->voucher_no} posted for {$moneyRefund->refund_no}."]);
    }

    private function guardBranch(ChevronMoneyRefund $refund): void
    {
        abort_unless($refund->belongsToBranch((int) session('active_branch_id')), 404);
    }
}
