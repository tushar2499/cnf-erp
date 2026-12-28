<?php

namespace App\Http\Controllers\Chevron;

use App\Http\Controllers\Controller;
use App\Http\Requests\Chevron\JobExpense\PostJobExpenseVoucherRequest;
use App\Http\Requests\Chevron\JobExpense\PreviewJobExpenseVoucherRequest;
use App\Http\Requests\Chevron\JobExpense\ViewJobExpenseVoucherRequest;
use App\Models\Chevron\ChevronJobExpense;
use App\Services\Accounting\JobExpenseVoucherService;
use App\Services\Accounting\VoucherViewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class JobExpenseVoucherController extends Controller
{
    public function __construct(private JobExpenseVoucherService $vouchers) {}

    public function view(ViewJobExpenseVoucherRequest $request, ChevronJobExpense $jobExpense, VoucherViewService $views): JsonResponse
    {
        abort_unless($jobExpense->isViewableBy($request->user(), (int) session('active_branch_id')), 404);

        $voucher = $jobExpense->wipVoucher();
        abort_unless($voucher !== null, 404, 'No voucher is posted for this expense.');

        return response()->json($views->payload($voucher, 'Job Expense', $jobExpense->expense_no, $jobExpense->job_no));
    }

    /**
     * What posting the expense would create, for the confirm dialog.
     */
    public function preview(PreviewJobExpenseVoucherRequest $request, ChevronJobExpense $jobExpense): JsonResponse
    {
        $this->guardBranch($jobExpense);

        $preview = $this->vouchers->preview($jobExpense);
        $items = $jobExpense->items;
        $unapproved = $items->filter(fn ($item) => (float) $item->approved_amount === 0.0)->count();

        return response()->json([
            'doc_no'  => $jobExpense->expense_no,
            'details' => [
                ['label' => 'Voucher date', 'value' => $jobExpense->date?->format('d-M-Y')],
                ['label' => 'Job', 'value' => $jobExpense->job_no ?: '—'],
                ['label' => 'Employee', 'value' => $jobExpense->employee?->name ?? '—'],
                ['label' => 'Branch', 'value' => $jobExpense->branch?->name ?? '—'],
                ['label' => 'Claimed', 'value' => number_format((float) $items->sum('expense_amount'), 2)],
                ['label' => 'Approved', 'value' => number_format((float) $items->sum('approved_amount'), 2)],
            ],
            'notes' => $unapproved > 0
                ? [$unapproved.' '.Str::plural('row', $unapproved).' with an approved amount of 0 cannot be approved after posting.']
                : [],
            'lock_message' => 'After posting, this expense cannot be edited or deleted. To change it, the voucher must be cancelled in Accounting.',
            'problems'     => $preview['problems'],
            'lines'        => array_map(
                fn (array $line) => Arr::only($line, ['account_code', 'account_name', 'debit', 'credit']),
                $preview['lines'],
            ),
        ]);
    }

    public function store(PostJobExpenseVoucherRequest $request, ChevronJobExpense $jobExpense): JsonResponse
    {
        $this->guardBranch($jobExpense);

        $voucher = $this->vouchers->post($jobExpense, $request->user()->id);

        return response()->json(['message' => "Voucher {$voucher->voucher_no} posted for {$jobExpense->expense_no}."]);
    }

    private function guardBranch(ChevronJobExpense $expense): void
    {
        abort_unless((int) $expense->branch_id === (int) session('active_branch_id'), 404);
    }
}
