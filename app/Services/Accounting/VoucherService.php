<?php

namespace App\Services\Accounting;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\VoucherActivityEnum;
use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccStatementUpload;
use App\Models\Accounting\AccVoucher;
use App\Services\ActivityLogService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VoucherService
{
    public function __construct(private ActivityLogService $activityLogService) {}

    /**
     * Create a posted voucher. Lines: account_id, debit, credit, party_type, party_id, party_name, narration.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?int $userId): AccVoucher
    {
        $lines = $this->validateLines($data['lines'] ?? []);

        return DB::transaction(function () use ($data, $lines, $userId) {
            $date = Carbon::parse($data['voucher_date']);

            $voucher = AccVoucher::create([
                'company_id'        => $data['company_id'],
                'branch_id'         => $data['branch_id'] ?? null,
                'voucher_no'        => $this->nextNumber((int) $data['company_id'], $data['voucher_type'], $date->year),
                'voucher_type'      => $data['voucher_type'],
                'voucher_date'      => $date->toDateString(),
                'narration'         => $data['narration'] ?? null,
                'source_type'       => $data['source_type'] ?? null,
                'source_id'         => $data['source_id'] ?? null,
                'source_ref'        => $data['source_ref'] ?? null,
                'source_doc_no'     => $data['source_doc_no'] ?? null,
                'source_updated_at' => $data['source_updated_at'] ?? null,
                'is_auto'           => (bool) ($data['is_auto'] ?? false),
                'status'            => 'posted',
                'total_amount'      => array_sum(array_column($lines, 'debit')),
                'created_by'        => $userId,
                'updated_by'        => $userId,
            ]);

            $this->saveLines($voucher, $lines);

            // A voucher made from a document is a posting; one typed by hand is a new voucher.
            $this->record(
                $voucher,
                $voucher->source_type ? VoucherActivityEnum::POST : VoucherActivityEnum::CREATE,
                ['attributes' => array_filter($this->snapshot($voucher))],
            );

            return $voucher;
        });
    }

    /**
     * Replace date, narration and lines of a manual voucher. Number and type stay.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(AccVoucher $voucher, array $data): AccVoucher
    {
        if ($voucher->is_auto || ! $voucher->isPosted()) {
            throw ValidationException::withMessages(['voucher' => 'Only posted manual vouchers can be edited. Cancel and re-post auto vouchers instead.']);
        }

        $lines = $this->validateLines($data['lines'] ?? []);

        return DB::transaction(function () use ($voucher, $data, $lines) {
            $before = $this->snapshot($voucher);

            $voucher->update([
                'voucher_date' => Carbon::parse($data['voucher_date'])->toDateString(),
                'narration'    => $data['narration'] ?? null,
                'branch_id'    => $data['branch_id'] ?? $voucher->branch_id,
                'total_amount' => array_sum(array_column($lines, 'debit')),
                'updated_by'   => auth()->id(),
            ]);
            // Rows or lists may be all that changed: the shown "last updated" date must still move.
            $voucher->touch();
            $voucher->lines()->delete();
            $this->saveLines($voucher, $lines);
            $voucher->refresh();

            $this->record($voucher, VoucherActivityEnum::UPDATE, $this->activityLogService->difference($before, $this->snapshot($voucher)));

            return $voucher;
        });
    }

    /**
     * Cancel keeps the voucher for audit and frees its source document for posting again.
     * A voucher of a bank statement settlement can only be cancelled by the undo of that settlement.
     */
    public function cancel(AccVoucher $voucher, string $reason, ?int $userId): AccVoucher
    {
        if ($voucher->source_type === AccStatementUpload::SOURCE_TYPE) {
            throw ValidationException::withMessages(['voucher' => 'This voucher belongs to a bank statement settlement. Undo the settlement instead.']);
        }

        return $this->cancelPosted($voucher, $reason, $userId);
    }

    /**
     * The one way to cancel a voucher of a bank statement settlement: the undo of that settlement.
     */
    public function cancelForSettlementUndo(AccVoucher $voucher, string $reason, ?int $userId): AccVoucher
    {
        return $this->cancelPosted($voucher, $reason, $userId);
    }

    private function cancelPosted(AccVoucher $voucher, string $reason, ?int $userId): AccVoucher
    {
        if (! $voucher->isPosted()) {
            throw ValidationException::withMessages(['voucher' => 'Voucher is already cancelled.']);
        }

        DB::transaction(function () use ($voucher, $reason, $userId) {
            $voucher->update([
                'status'        => 'cancelled',
                'source_ref'    => null,
                'cancelled_by'  => $userId,
                'cancelled_at'  => now(),
                'cancel_reason' => $reason,
                'updated_by'    => $userId,
            ]);

            $this->record($voucher, VoucherActivityEnum::CANCEL, [
                'old'        => ['status' => 'posted'],
                'attributes' => ['status' => 'cancelled', 'reason' => $reason, 'total_amount' => $this->snapshot($voucher)['total_amount']],
            ]);
        });

        return $voucher;
    }

    /**
     * A voucher in words, for the activity log. Reads the lines from the database.
     *
     * @return array<string, ?string>
     */
    private function snapshot(AccVoucher $voucher): array
    {
        return [
            'voucher_no'      => $voucher->voucher_no,
            'voucher_type'    => AccVoucher::TYPES[$voucher->voucher_type] ?? $voucher->voucher_type,
            'voucher_date'    => Carbon::parse($voucher->voucher_date)->format('d-m-Y'),
            'total_amount'    => number_format((float) $voucher->total_amount, 2),
            'narration'       => $voucher->narration,
            'source_document' => $voucher->source_doc_no,
            'lines'           => $voucher->lines()->with('account')->get()
                ->map(fn ($line) => "{$line->account->code} {$line->account->name} "
                    .((float) $line->debit > 0 ? 'Dr '.number_format((float) $line->debit, 2) : 'Cr '.number_format((float) $line->credit, 2)))
                ->implode('; '),
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function record(AccVoucher $voucher, VoucherActivityEnum $event, array $properties): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::VOUCHER,
            description: $event->value.': '.$voucher->voucher_no,
            subject: $voucher,
            additionalProperties: $properties,
            event: $event->name,
            companyId: (int) $voucher->company_id,
            branchId: $voucher->branch_id ? (int) $voucher->branch_id : null,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    public function validateLines(array $lines): array
    {
        $clean = [];
        foreach (array_values($lines) as $i => $line) {
            $debit = round((float) ($line['debit'] ?? 0), 2);
            $credit = round((float) ($line['credit'] ?? 0), 2);
            if (empty($line['account_id']) && $debit == 0 && $credit == 0) {
                continue;
            }
            if ($debit < 0 || $credit < 0 || ($debit > 0) === ($credit > 0)) {
                throw ValidationException::withMessages(["lines.{$i}" => 'Line '.($i + 1).': enter either a debit or a credit amount.']);
            }
            $clean[] = [
                'account_id' => (int) ($line['account_id'] ?? 0),
                'debit'      => $debit,
                'credit'     => $credit,
                'party_type' => ($line['party_type'] ?? null) ?: null,
                'party_id'   => ($line['party_id'] ?? null) ?: null,
                'party_name' => ($line['party_name'] ?? null) ?: null,
                'narration'  => ($line['narration'] ?? null) ?: null,
            ];
        }

        if (count($clean) < 2) {
            throw ValidationException::withMessages(['lines' => 'A voucher needs at least one debit and one credit line.']);
        }

        $accounts = AccAccount::whereIn('id', array_column($clean, 'account_id'))->get()->keyBy('id');
        foreach ($clean as $i => $line) {
            $account = $accounts[$line['account_id']] ?? null;
            if (! $account) {
                throw ValidationException::withMessages(["lines.{$i}" => 'Line '.($i + 1).': select an account.']);
            }
            if ($account->is_group || ! $account->is_active) {
                throw ValidationException::withMessages(["lines.{$i}" => 'Line '.($i + 1).": {$account->code} {$account->name} is a group or inactive account."]);
            }
        }

        $debit = round(array_sum(array_column($clean, 'debit')), 2);
        $credit = round(array_sum(array_column($clean, 'credit')), 2);
        if ($debit <= 0 || abs($debit - $credit) > 0.004) {
            throw ValidationException::withMessages(['lines' => 'Total debit ('.number_format($debit, 2).') must equal total credit ('.number_format($credit, 2).').']);
        }

        return $clean;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function saveLines(AccVoucher $voucher, array $lines): void
    {
        foreach ($lines as $i => $line) {
            $voucher->lines()->create($line + ['sort_order' => $i]);
        }
    }

    private function nextNumber(int $companyId, string $type, int $year): string
    {
        DB::table('acc_voucher_sequences')->insertOrIgnore([
            'company_id' => $companyId, 'voucher_type' => $type, 'year' => $year, 'last_no' => 0,
        ]);

        $sequence = DB::table('acc_voucher_sequences')
            ->where(['company_id' => $companyId, 'voucher_type' => $type, 'year' => $year])
            ->lockForUpdate()
            ->first();

        $next = $sequence->last_no + 1;
        DB::table('acc_voucher_sequences')->where('id', $sequence->id)->update(['last_no' => $next]);

        return AccVoucher::PREFIXES[$type].'-'.$year.'-'.str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }
}
