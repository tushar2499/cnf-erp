<?php

namespace App\Services\Chevron;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\BillActivityEnum;
use App\Enums\Activity\JobActivityEnum;
use App\Enums\Activity\JobExpenseActivityEnum;
use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronJobExpense;
use App\Models\Chevron\ChevronJobNumberChange;
use App\Services\ActivityLogService;
use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes a wrong job, job expense or bill number to one nobody else has (context/plans/072). The form requests check
 * the form of the number; whether it is used and whether the record is locked are checked here, inside the save. Any
 * unused number is taken, also one above its series: automatic numbering then goes on after it.
 */
class RecordNumberChange
{
    private const TAKEN = 'This number is already used.';

    public function __construct(private readonly ActivityLogService $activityLogService) {}

    /**
     * Only a parent job. Its partial jobs, linked or numbered after it, take the new number too.
     */
    public function job(ChevronJob $job, string $number): string
    {
        return $this->save(function () use ($job, $number) {
            $job = ChevronJob::lockForUpdate()->findOrFail($job->id);
            $old = (string) $job->job_no;

            if ($job->followsParentNumber()) {
                $this->refuse('A partial job number cannot be changed. Change the parent job number.');
            }

            if ($number === $old) {
                return $old;
            }

            $pattern = '/^'.preg_quote($old, '/').'_PJ\d*$/i';
            $partials = ChevronJob::lockForUpdate()
                ->where(fn ($query) => $query->where('parent_job_id', $job->id)->orWhere('job_no', 'like', $old.'_PJ%'))
                ->get()
                ->filter(fn (ChevronJob $other) => (int) $other->parent_job_id === $job->id || preg_match($pattern, $other->job_no) === 1);
            $family = collect([$job])->concat($partials);
            $ids = $family->pluck('id')->all();
            $new = $partials->toBase()->mapWithKeys(fn (ChevronJob $partial) => [$partial->id => $number.$this->partialSuffix($partial)])
                ->put($job->id, $number);

            if ($new->unique()->count() !== $new->count()) {
                $this->refuse('Two partial jobs would get the same number.');
            }

            if (ChevronJob::whereIn('job_no', $new->values()->all())->whereKeyNot($ids)->exists()) {
                $this->refuse(self::TAKEN);
            }

            $renames = [];
            foreach ($family as $member) {
                $from = (string) $member->job_no;
                $to = $new[$member->id];
                if ($from === $to) {
                    continue;
                }
                $renames[$from] = $to;

                // The number is in use again, so it is nobody's old one.
                ChevronJobNumberChange::where('old_job_no', $to)->delete();
                $member->update(['job_no' => $to, 'updated_by' => auth()->id()]);
                ChevronJobNumberChange::updateOrCreateWithAudit(['old_job_no' => $from], ['job_id' => $member->id]);

                $this->log(ActivityLogNameEnum::CHEVRON_JOB, JobActivityEnum::UPDATE, $member, 'job_no', $from, $to);
            }

            $this->renameOnVouchers($renames);

            return $number;
        });
    }

    /**
     * The "_PJ" end of a partial job, or the one its place under the parent gives.
     */
    private function partialSuffix(ChevronJob $partial): string
    {
        if (preg_match('/_PJ\d*$/i', (string) $partial->job_no, $found) === 1) {
            return $found[0];
        }

        return '_PJ'.($partial->partial_seq > 1 ? $partial->partial_seq - 1 : '');
    }

    public function expense(ChevronJobExpense $expense, string $number): string
    {
        return $this->save(function () use ($expense, $number) {
            // Voucher posting takes the same row lock.
            $expense = ChevronJobExpense::lockForUpdate()->findOrFail($expense->id);
            if ($reason = $expense->lockReason()) {
                $this->refuse($reason);
            }

            $old = (string) $expense->expense_no;
            if ($number === $old) {
                return $old;
            }

            if (ChevronJobExpense::where('expense_no', $number)->whereKeyNot($expense->id)->exists()) {
                $this->refuse(self::TAKEN);
            }

            $expense->update(['expense_no' => $number, 'updated_by' => auth()->id()]);
            $this->renameOnVouchers([$old => $number]);
            $this->log(ActivityLogNameEnum::CHEVRON_JOB_EXPENSE, JobExpenseActivityEnum::UPDATE, $expense, 'expense_no', $old, $number);

            return $number;
        });
    }

    /**
     * The serial, suffix and year are read from the number and saved with it, so that the next bill goes on from them.
     * `statement_bill_no`, the number on the paper bill, stays: an upload still knows the bill.
     */
    public function bill(ChevronBill $bill, string $number): string
    {
        return $this->save(function () use ($bill, $number) {
            // Voucher posting takes the same row lock.
            $bill = ChevronBill::lockForUpdate()->findOrFail($bill->id);
            if ($reason = $bill->currentLockReason()) {
                $this->refuse($reason);
            }

            $old = (string) $bill->bill_no;
            if ($number === $old) {
                return $old;
            }

            preg_match('#^(\d+)(?:_([A-Z0-9]+))?/.*/(\d{4})$#', $number, $part);
            [$serial, $suffix, $year] = [(int) $part[1], $part[2], (int) $part[3]];
            $branchId = (int) $bill->serial_branch_id;

            if (ChevronBill::where('bill_no', $number)->whereKeyNot($bill->id)->exists()) {
                $this->refuse(self::TAKEN);
            }

            $taken = ChevronBill::seriesTaken([$serial], lock: true, ignoreId: $bill->id);
            if (isset($taken[BillNumber::seriesKey($branchId, $year, $serial, $suffix)])
                || ($suffix === '' && $this->isPaperSerial($bill, $branchId, $year, $serial))) {
                $this->refuse('Serial '.$serial.' is already used in this branch.');
            }

            $bill->update([
                'bill_no'     => $number,
                'bill_serial' => $serial,
                'bill_suffix' => $suffix,
                'bill_year'   => $year,
                'updated_by'  => auth()->id(),
            ]);
            $this->renameOnVouchers([$old => $number]);
            $this->log(ActivityLogNameEnum::CHEVRON_BILL, BillActivityEnum::UPDATE, $bill, 'bill_no', $old, $number);

            return $number;
        });
    }

    /**
     * @param  Closure(): string  $change
     */
    private function save(Closure $change): string
    {
        try {
            return DB::transaction($change, 3);
        } catch (UniqueConstraintViolationException) {
            $this->refuse(self::TAKEN);
        }
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['number' => $message]);
    }

    /**
     * Whether another bill of the branch has this number on paper only, as Dhaka's 100235 for its serial 235. A paper
     * number equal to that bill's own serial is judged with the serial and suffix, so that a bill and its partial can
     * share one.
     */
    private function isPaperSerial(ChevronBill $bill, int $branchId, int $year, int $serial): bool
    {
        $counted = fn (int $value): int => min($value, ChevronBill::SERIAL_CONTINUES_FROM);

        return ChevronBill::whereKeyNot($bill->id)
            ->where('serial_branch_id', $branchId)
            ->where('statement_bill_no', 'like', '%'.$serial.'%')
            ->toBase()
            ->get(['bill_serial', 'bill_year', 'statement_bill_no'])
            ->contains(fn (object $other) => BillNumber::paperSerial($other->statement_bill_no) === $serial
                && (int) $other->bill_serial !== $serial
                && $counted((int) $other->bill_year) === $counted($year));
    }

    private function log(ActivityLogNameEnum $logName, BackedEnum $event, Model $record, string $column, string $from, string $to): void
    {
        $this->activityLogService->log(
            logName: $logName,
            description: $event->value.': '.$to,
            subject: $record,
            additionalProperties: ['attributes' => [$column => $to], 'old' => [$column => $from]],
            event: $event->name,
        );
    }

    /**
     * Vouchers keep the number as text. Only whole numbers are replaced: a partial job's number contains its parent's,
     * and 10015/… contains 0015/…. Amounts do not change.
     *
     * @param  array<string, string>  $renames  old number => new number
     */
    private function renameOnVouchers(array $renames): void
    {
        $olds = array_keys($renames);
        $pattern = '/(?<![A-Za-z0-9_])('.implode('|', array_map(fn (string $old) => preg_quote($old, '/'), $olds)).')(?![A-Za-z0-9_])/';
        $swap = fn (?string $text): ?string => $text === null
            ? null
            : preg_replace_callback($pattern, fn (array $match) => $renames[$match[1]], $text);
        $containing = fn (string $column): Closure => function ($query) use ($column, $olds): void {
            foreach ($olds as $old) {
                $query->orWhere($column, 'like', '%'.$old.'%');
            }
        };

        /** @var Collection<int, object> $vouchers */
        $vouchers = DB::table('acc_vouchers')
            ->where('source_type', 'like', 'chevron.%')
            ->where(fn ($query) => $query->whereIn('source_doc_no', $olds)->orWhere($containing('narration')))
            ->get(['id', 'source_doc_no', 'narration']);

        foreach ($vouchers as $voucher) {
            DB::table('acc_vouchers')->where('id', $voucher->id)->update([
                'source_doc_no' => $renames[$voucher->source_doc_no] ?? $voucher->source_doc_no,
                'narration'     => $swap($voucher->narration),
                'updated_by'    => auth()->id(),
                'updated_at'    => now(),
            ]);
        }

        $lines = DB::table('acc_voucher_lines as l')
            ->join('acc_vouchers as v', 'v.id', '=', 'l.voucher_id')
            ->where('v.source_type', 'like', 'chevron.%')
            ->where($containing('l.narration'))
            ->get(['l.id', 'l.narration']);

        foreach ($lines as $line) {
            // The column holds 255 characters.
            DB::table('acc_voucher_lines')->where('id', $line->id)->update(['narration' => mb_substr($swap($line->narration), 0, 255)]);
        }
    }
}
