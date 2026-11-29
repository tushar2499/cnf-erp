<?php

namespace App\Services\Accounting;

use App\Models\Accounting\AccVoucher;
use App\Models\Accounting\AccVoucherLine;

class VoucherViewService
{
    /**
     * @return array<string, mixed>
     */
    public function payload(AccVoucher $voucher, string $sourceLabel, string $documentNo, ?string $jobNo = null): array
    {
        $voucher->loadMissing(['lines.account.parent', 'creator']);

        return [
            'title'         => 'Voucher '.$voucher->voucher_no,
            'voucher_no'    => $voucher->voucher_no,
            'type'          => AccVoucher::TYPES[$voucher->voucher_type] ?? 'Voucher',
            'status'        => $voucher->isPosted() ? 'Posted' : 'Cancelled',
            'cancel_reason' => $voucher->isPosted() ? null : $voucher->cancel_reason,
            'source_label'  => $sourceLabel,
            'document_no'   => $documentNo,
            'job_no'        => $jobNo ?: '—',
            'voucher_date'  => $voucher->voucher_date?->format('d-m-Y') ?? '—',
            'prepared_by'   => $voucher->creator?->name ?? '—',
            'narration'     => $voucher->narration ?? '',
            'lines'         => $voucher->lines->map(fn (AccVoucherLine $line) => [
                'parent'    => $line->account?->parent
                    ? $line->account->parent->code.' – '.$line->account->parent->name
                    : '',
                'code'      => $line->account?->code ?? '',
                'account'   => $line->account?->name ?? '',
                'party'     => $line->party_name ?? '',
                'narration' => $line->narration ?? '',
                'debit'     => (float) $line->debit,
                'credit'    => (float) $line->credit,
            ])->all(),
            'total_debit'   => (float) $voucher->lines->sum('debit'),
            'total_credit'  => (float) $voucher->lines->sum('credit'),
        ];
    }
}
