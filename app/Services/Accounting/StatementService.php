<?php

namespace App\Services\Accounting;

use App\Models\Accounting\AccAccount;
use App\Models\Accounting\AccStatement;
use App\Models\Accounting\AccStatementEvent;
use App\Models\Accounting\AccStatementLine;
use App\Models\Accounting\AccStatementUpload;
use App\Models\Accounting\AccVoucher;
use App\Models\Chevron\ChevronAccount;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Parks a bank or cash statement file of one fund, and takes it through pick, check and settle (plan 057).
 *
 * Park saves lines only. Check turns one batch of whole dates into voucher previews saved on the lines.
 * Settle posts the checked batch as a numbered settlement, all of it or none. A statement with a settled
 * line can never be discarded, and its settled lines never change except by the undo of their settlement.
 */
class StatementService
{
    /** How many rows are listed in a refusal before "and more". */
    private const LISTED_ROWS = 12;

    public function __construct(
        private BankStatementReader $reader,
        private BankStatementImporter $books,
        private StatementLedgerMatcher $matcher,
        private StatementEventLog $events,
        private VoucherService $vouchers,
    ) {}

    // ---------------------------------------------------------------- park

    /**
     * Read the file once and save it as a statement with its lines. No voucher is made.
     *
     * @return array{statement: AccStatement, reopened: bool} reopened is true when the same file was parked before and is still open
     *
     * @throws StatementFileException when the file cannot be parked.
     */
    public function park(ChevronAccount $fund, string $path, string $fileName, int $userId): array
    {
        $company = $this->books->company();
        $ledger = $this->books->fundLedgerOrFail($company, $fund);
        $contra = $this->books->fundAccounts($company, [$fund])[$fund->id]['contra'];
        $hash = hash_file('sha256', $path);

        return $this->books->locked($ledger->id, function () use ($company, $fund, $ledger, $contra, $hash, $path, $fileName, $userId) {
            $open = AccStatement::where('chevron_account_id', $fund->id)->where('status', AccStatement::STATUS_OPEN)->first();

            if ($open && $open->file_hash === $hash) {
                $this->events->record($open, AccStatementEvent::FILE_REOPENED, "The file {$fileName} was uploaded again. This statement was opened.", $userId);

                return ['statement' => $open, 'reopened' => true];
            }
            if ($open) {
                throw new StatementFileException("Fund {$fund->account_no} has {$open->number()} open ({$open->stageLabel()}). Settle or discard it first.", $open->id);
            }

            $file = $this->reader->read($path, $contra?->code, $fund->account_no);

            if (! $file['lines']) {
                throw new StatementFileException(BankStatementReader::noLinesMessage());
            }

            $this->assertFileIsSound($file['lines']);
            $this->assertNoOtherCompany($company, $ledger);

            $lines = $this->books->identify($fund, $file['lines']);
            $known = $this->books->postedRefs($company, array_column($lines, 'ref'));

            if (count($known) === count($lines)) {
                throw new StatementFileException('Every line of this file is already posted.');
            }

            $matches = $this->matcher->match(array_map(fn (array $line) => ['chart' => $line['chart'], 'ledger' => $line['ledger']], $lines), $ledger, $contra);
            $dates = array_column($lines, 'date');

            $statement = DB::transaction(function () use ($company, $fund, $ledger, $contra, $hash, $fileName, $userId, $file, $lines, $known, $matches, $dates) {
                $statement = AccStatement::create([
                    'company_id'         => $company->id,
                    'chevron_account_id' => $fund->id,
                    'account_id'         => $ledger->id,
                    'contra_account_id'  => $contra?->id,
                    'file_name'          => Str::limit($fileName, 250, ''),
                    'file_hash'          => $hash,
                    'from_date'          => min($dates),
                    'to_date'            => max($dates),
                    'opening_balance'    => round((float) $file['opening'], 2),
                    'closing_balance'    => round((float) $file['closing'], 2),
                    'lines_total'        => count($lines),
                    'lines_skipped'      => count($known),
                    'lines_settled'      => 0,
                    'status'             => AccStatement::STATUS_OPEN,
                    'created_by'         => $userId,
                    'updated_by'         => $userId,
                ]);

                $now = now();
                $rows = [];
                foreach ($lines as $index => $line) {
                    $skipped = isset($known[$line['ref']]);
                    $match = $skipped
                        ? ['chart_account_id' => null, 'ledger_account_id' => null, 'match_status' => AccStatementLine::MATCH_UNMATCHED, 'match_note' => 'Already posted. Skipped.']
                        : $matches[$index];

                    $rows[] = $match + [
                        'statement_id' => $statement->id,
                        'sheet_row'    => $line['row'],
                        'reference_no' => AccStatementLine::referenceFor($statement->id, $line['row']),
                        'line_date'    => $line['date'],
                        'details'      => $line['details'] ?: null,
                        'money'        => $line['money'],
                        'amount'       => $line['amount'],
                        'file_balance' => $line['balance'],
                        'file_chart'   => $line['chart'] ?: null,
                        'file_ledger'  => $line['ledger'] ?: null,
                        'line_hash'    => $line['ref'],
                        'status'       => $skipped ? AccStatementLine::STATUS_SKIPPED : AccStatementLine::STATUS_PENDING,
                        'created_by'   => $userId,
                        'updated_by'   => $userId,
                        'created_at'   => $now,
                        'updated_at'   => $now,
                    ];
                }

                foreach (array_chunk($rows, 500) as $chunk) {
                    AccStatementLine::insert($chunk);
                }

                $counts = array_count_values(array_column($rows, 'match_status'));
                $skippedCount = count($known);
                $matched = $counts[AccStatementLine::MATCH_MATCHED] ?? 0;
                $headOnly = $counts[AccStatementLine::MATCH_HEAD_ONLY] ?? 0;
                $unmatched = ($counts[AccStatementLine::MATCH_UNMATCHED] ?? 0) - $skippedCount;

                $this->events->record($statement, AccStatementEvent::PARKED,
                    count($lines)." lines parked from {$fileName}, ".Carbon::parse(min($dates))->format('d-m-Y').' to '.Carbon::parse(max($dates))->format('d-m-Y').'.', $userId);
                $this->events->record($statement, AccStatementEvent::MATCHED,
                    "{$matched} matched, {$headOnly} head only, {$unmatched} unmatched, {$skippedCount} already posted.", $userId);

                return $statement;
            });

            return ['statement' => $statement, 'reopened' => false];
        });
    }

    /**
     * Problems of the file itself, which reject it: a line the reader marked, or dates out of order.
     *
     * @param  list<array<string, mixed>>  $lines
     *
     * @throws StatementFileException
     */
    private function assertFileIsSound(array $lines): void
    {
        $problems = [];
        $previous = null;

        foreach ($lines as $line) {
            foreach ($line['errors'] as $message) {
                $problems[] = "Row {$line['row']}: {$message}";
            }

            if ($line['date'] !== null) {
                if ($previous !== null && $line['date'] < $previous['date']) {
                    $problems[] = "Row {$line['row']} is dated ".Carbon::parse($line['date'])->format('d-m-Y').' before row '.$previous['row'].'. Lines must be in date order.';
                }
                $previous = $line;
            }
        }

        if ($problems !== []) {
            $listed = array_slice($problems, 0, self::LISTED_ROWS);

            throw new StatementFileException('The file cannot be parked. '.implode(' ', $listed).(count($problems) > count($listed) ? ' And '.(count($problems) - count($listed)).' more.' : ''));
        }
    }

    private function assertNoOtherCompany(mixed $company, AccAccount $ledger): void
    {
        $otherCompany = DB::table('acc_voucher_lines as l')
            ->join('acc_vouchers as v', 'v.id', '=', 'l.voucher_id')
            ->where('v.status', 'posted')
            ->where('v.company_id', '!=', $company->id)
            ->where('l.account_id', $ledger->id)
            ->exists();

        if ($otherCompany) {
            throw new StatementFileException("The ledger {$ledger->code} already has vouchers of another company.");
        }
    }

    // ---------------------------------------------------------------- pick

    /**
     * Save the head and ledger of one line. A line with a head and no ledger is Head only.
     *
     * @return array{line: AccStatementLine, warning: ?string}
     */
    public function pick(AccStatementLine $line, ?int $headId, ?int $ledgerId, int $userId): array
    {
        $statement = $line->statement;
        $this->assertLineEditable($statement, $line);

        $picked = $this->matcher->validatePick($statement, $headId, $ledgerId);
        $codes = AccAccount::whereIn('id', array_filter([$line->ledger_account_id, $picked['ledger']?->id]))->pluck('code', 'id');
        $detail = "Row {$line->sheet_row}: ledger ".($codes[$line->ledger_account_id] ?? 'empty').' → '.($picked['ledger']?->code ?? 'empty');

        DB::transaction(function () use ($line, $picked, $userId, $statement, $detail) {
            $line->update($this->pickColumns($picked['head']?->id, $picked['ledger']?->id, $userId));
            $this->events->record($statement, AccStatementEvent::PICKED, $detail, $userId, $line);
        });

        return ['line' => $line->refresh(), 'warning' => $picked['warning']];
    }

    /**
     * Save one head and ledger on many pending lines. Lines that are not pending are left out.
     *
     * @param  list<int>  $lineIds
     * @return int how many lines were saved
     */
    public function bulkPick(AccStatement $statement, array $lineIds, int $headId, int $ledgerId, int $userId): int
    {
        $this->assertOpen($statement);
        $picked = $this->matcher->validatePick($statement, $headId, $ledgerId);

        $lines = $statement->lines()->whereIn('id', $lineIds)->where('status', AccStatementLine::STATUS_PENDING)->orderBy('sheet_row')->get();

        if ($lines->isEmpty()) {
            $this->books->refuse('line_ids', 'Tick at least one line that is still pending.');
        }

        $codes = AccAccount::whereIn('id', $lines->pluck('ledger_account_id')->filter()->push($picked['ledger']->id)->unique()->all())->pluck('code', 'id');

        DB::transaction(function () use ($statement, $lines, $picked, $codes, $userId) {
            $rows = [];
            foreach ($lines as $line) {
                $rows[] = [
                    'line_id'      => $line->id,
                    'reference_no' => $line->reference_no,
                    'detail'       => "Row {$line->sheet_row}: ledger ".($codes[$line->ledger_account_id] ?? 'empty').' → '.$picked['ledger']->code,
                ];
                $line->update($this->pickColumns($picked['head']->id, $picked['ledger']->id, $userId));
            }

            $this->events->recordLines($statement, AccStatementEvent::PICKED, $rows, $userId);
            $this->events->record($statement, AccStatementEvent::BULK_PICKED, $lines->count()." lines set to {$picked['ledger']->code} {$picked['ledger']->name}.", $userId);
        });

        return $lines->count();
    }

    /**
     * Match the pending lines the user has not picked against Chart of Accounts again.
     *
     * @return array{lines: int, changed: int}
     */
    public function rematch(AccStatement $statement, int $userId): array
    {
        $this->assertOpen($statement);

        $lines = $statement->lines()
            ->where('status', AccStatementLine::STATUS_PENDING)
            ->where('match_status', '!=', AccStatementLine::MATCH_PICKED)
            ->orderBy('sheet_row')
            ->get();

        $matches = $this->matcher->match(
            $lines->map(fn (AccStatementLine $line) => ['chart' => (string) $line->file_chart, 'ledger' => (string) $line->file_ledger])->all(),
            $statement->ledger,
            $statement->contraLedger,
        );

        $changed = 0;
        foreach ($lines as $index => $line) {
            $line->fill($matches[$index]);

            if ($line->isDirty()) {
                $line->updated_by = $userId;
                $line->save();
                $changed++;
            }
        }

        $counts = array_count_values(array_column($matches, 'match_status'));
        $this->events->record($statement, AccStatementEvent::REMATCHED,
            "{$lines->count()} lines matched again, {$changed} changed: ".($counts[AccStatementLine::MATCH_MATCHED] ?? 0).' matched, '
            .($counts[AccStatementLine::MATCH_HEAD_ONLY] ?? 0).' head only, '.($counts[AccStatementLine::MATCH_UNMATCHED] ?? 0).' unmatched.', $userId);

        return ['lines' => $lines->count(), 'changed' => $changed];
    }

    /**
     * @return array<string, mixed>
     */
    private function pickColumns(?int $headId, ?int $ledgerId, int $userId): array
    {
        return [
            'chart_account_id'  => $headId,
            'ledger_account_id' => $ledgerId,
            'match_status'      => $ledgerId ? AccStatementLine::MATCH_PICKED : ($headId ? AccStatementLine::MATCH_HEAD_ONLY : AccStatementLine::MATCH_UNMATCHED),
            'match_note'        => $ledgerId ? null : ($headId ? 'Choose a ledger under the head.' : 'Choose a chart head and a ledger.'),
            'picked_by'         => $userId,
            'picked_at'         => now(),
            'updated_by'        => $userId,
        ];
    }

    private function assertOpen(AccStatement $statement): void
    {
        if (! $statement->isOpen()) {
            $this->books->refuse('statement', "{$statement->number()} is {$statement->stageLabel()}. It cannot be changed.");
        }
    }

    private function assertLineEditable(AccStatement $statement, AccStatementLine $line): void
    {
        $this->assertOpen($statement);

        match ($line->status) {
            AccStatementLine::STATUS_SETTLED => $this->books->refuse('line', "Line {$line->reference_no} is settled. Undo its settlement to change it."),
            AccStatementLine::STATUS_CHECKED => $this->books->refuse('line', "Line {$line->reference_no} is checked. Use Edit ledgers first."),
            AccStatementLine::STATUS_SKIPPED => $this->books->refuse('line', "Line {$line->reference_no} is already posted. It is skipped."),
            default                          => null,
        };
    }

    // ---------------------------------------------------------------- batch and balance gate

    /**
     * The lines the next Check converts, or the lines already checked. A batch holds whole dates, starting at
     * the first pending line and running through the given date (the last date of the file by default).
     *
     * `days` lists each pending date with its line count, the lines of that date that still have no ledger
     * (`missing`) and `ready`: every pending line through that date has a ledger. `ready_through` is the
     * last ready date, the last day Check can convert without a missing ledger.
     *
     * @return array{
     *     lines: Collection<int, AccStatementLine>, checked: bool, through: ?string, dates: list<string>,
     *     days: list<array{date: string, lines: int, missing: int, ready: bool}>, ready_through: ?string, from: ?string, to: ?string,
     *     first_row: ?int, last_row: ?int, money_in: float, money_out: float, opening: float, closing: float
     * }
     */
    public function batch(AccStatement $statement, ?string $through = null): array
    {
        $all = $statement->lines()->orderBy('sheet_row')->get();
        $checked = $all->where('status', AccStatementLine::STATUS_CHECKED)->values();
        $pending = $all->where('status', AccStatementLine::STATUS_PENDING)->values();
        $dates = $pending->map(fn (AccStatementLine $line) => $line->line_date->toDateString())->unique()->values()->all();
        [$days, $readyThrough] = $this->days($pending);

        if ($checked->isNotEmpty()) {
            $lines = $checked;
            $through = $checked->last()->line_date->toDateString();
        } else {
            $through = $through ?: ($dates ? end($dates) : null);
            $lines = $through ? $pending->filter(fn (AccStatementLine $line) => $line->line_date->toDateString() <= $through)->values() : collect();
        }

        $empty = [
            'lines'     => $lines, 'checked' => $checked->isNotEmpty(), 'through' => $through, 'dates' => $dates, 'days' => $days, 'ready_through' => $readyThrough,
            'from'      => null, 'to' => null,
            'first_row' => null, 'last_row' => null, 'money_in' => 0.0, 'money_out' => 0.0,
            'opening'   => (float) $statement->opening_balance, 'closing' => (float) $statement->opening_balance,
        ];

        if ($lines->isEmpty()) {
            return $empty;
        }

        $from = $lines->first()->line_date->toDateString();
        $to = $lines->last()->line_date->toDateString();
        $before = $all->filter(fn (AccStatementLine $line) => $line->line_date->toDateString() < $from && $line->file_balance !== null)->last();
        $upTo = $all->filter(fn (AccStatementLine $line) => $line->line_date->toDateString() <= $to && $line->file_balance !== null)->last();
        $sum = fn (string $money) => round((float) $lines->where('money', $money)->sum(fn (AccStatementLine $line) => (float) $line->amount), 2);

        return [
            'from'      => $from,
            'to'        => $to,
            'first_row' => $lines->first()->sheet_row,
            'last_row'  => $lines->last()->sheet_row,
            'money_in'  => $sum('in'),
            'money_out' => $sum('out'),
            'opening'   => (float) ($before?->file_balance ?? $statement->opening_balance),
            'closing'   => (float) ($upTo?->file_balance ?? $statement->closing_balance),
        ] + $empty;
    }

    /**
     * The pending dates with their readiness, and the last ready date. A date is ready when every pending line
     * dated on or before it has a ledger, so the days before the first missing ledger are the complete days.
     *
     * @param  Collection<int, AccStatementLine>  $pending
     * @return array{0: list<array{date: string, lines: int, missing: int, ready: bool}>, 1: ?string}
     */
    private function days(Collection $pending): array
    {
        $days = [];
        $readyThrough = null;
        $open = false;

        foreach ($pending->groupBy(fn (AccStatementLine $line) => $line->line_date->toDateString()) as $date => $group) {
            $missing = $group->reject(fn (AccStatementLine $line) => $line->hasPick())->count();
            $open = $open || $missing > 0;

            if (! $open) {
                $readyThrough = (string) $date;
            }

            $days[] = ['date' => (string) $date, 'lines' => $group->count(), 'missing' => $missing, 'ready' => ! $open];
        }

        return [$days, $readyThrough];
    }

    /**
     * The batch Check offers first: through the last complete day, or through the first date while no day is
     * complete yet. A checked batch stays as it is.
     *
     * @return array<string, mixed> the batch
     */
    public function defaultBatch(AccStatement $statement): array
    {
        $batch = $this->batch($statement);
        $through = $batch['ready_through'] ?? ($batch['dates'][0] ?? null);

        return $batch['checked'] || $through === null || $through === $batch['through'] ? $batch : $this->batch($statement, $through);
    }

    /**
     * Why this batch cannot be checked or settled against the books, by dates: the ERP balance of the fund
     * ledger the day before the batch must be the statement balance of that day, and after the batch it must
     * be the statement balance of the batch's last day.
     *
     * @param  array<string, mixed>  $batch
     * @return list<string>
     */
    public function gate(AccStatement $statement, array $batch): array
    {
        if ($batch['lines']->isEmpty()) {
            return [];
        }

        $company = $statement->company;
        $id = $statement->account_id;
        $before = $this->books->balances($company, [$id], '<', $batch['from'])[$id] ?? 0.0;

        if (abs($before - $batch['opening']) > 0.004) {
            return ['The ERP balance before '.Carbon::parse($batch['from'])->format('d-m-Y').' is '.number_format($before, 2)
                .', but the statement is at '.number_format($batch['opening'], 2).' there.'];
        }

        $now = $this->books->balances($company, [$id], '<=', $batch['to'])[$id] ?? 0.0;
        $after = round($now + $batch['money_in'] - $batch['money_out'], 2);

        if (abs($after - $batch['closing']) > 0.004) {
            return ['After settling, the ERP balance would be '.number_format($after, 2).', but the statement closes with '.number_format($batch['closing'], 2)
                .' on '.Carbon::parse($batch['to'])->format('d-m-Y').'. A deposit or payment of these dates may already be posted.'];
        }

        return [];
    }

    /**
     * What Check saw. Settle compares it again.
     *
     * @param  array<string, mixed>  $batch
     */
    private function state(AccStatement $statement, array $batch): string
    {
        $money = fn (float $value) => number_format($value, 2, '.', '');
        $now = $batch['to'] ? ($this->books->balances($statement->company, [$statement->account_id], '<=', $batch['to'])[$statement->account_id] ?? 0.0) : 0.0;

        return implode('|', [
            $statement->account_id, $batch['lines']->count(), $batch['first_row'], $batch['last_row'],
            $money($batch['money_in']), $money($batch['money_out']), $money($batch['closing']), $money($now),
        ]);
    }

    // ---------------------------------------------------------------- check

    /**
     * Turn one batch into voucher previews saved on its lines. The batch is locked until Edit ledgers or Settle.
     *
     * @return array<string, mixed> the batch
     */
    public function check(AccStatement $statement, ?string $through, int $userId): array
    {
        return $this->books->locked($statement->account_id, function () use ($statement, $through, $userId) {
            $statement->refresh();
            $this->assertOpen($statement);

            if ($statement->lines()->where('status', AccStatementLine::STATUS_CHECKED)->exists()) {
                $this->books->refuse('statement', 'A batch is already checked. Edit ledgers or settle it first.');
            }

            $batch = $this->batch($statement, $through);

            if ($batch['lines']->isEmpty()) {
                $this->books->refuse('through', 'There is no pending line through that date.');
            }

            $missing = $batch['lines']->filter(fn (AccStatementLine $line) => ! $line->hasPick());

            if ($missing->isNotEmpty()) {
                $this->books->refuse('statement', $missing->count().($missing->count() === 1 ? ' line still needs' : ' lines still need').' a ledger. Rows: '.$this->rows($missing).'.');
            }

            $this->skipLinesPostedMeanwhile($statement, $batch['lines'], $userId);

            if ($problems = $this->gate($statement, $batch)) {
                $this->books->refuse('statement', $problems[0]);
            }

            $company = $statement->company;
            $ledgers = AccAccount::with('parent:id,code')->whereIn('id', $batch['lines']->pluck('ledger_account_id')->unique()->all())->get()->keyBy('id');
            $parties = $this->books->linkedParties($company, $ledgers->keys()->all());

            DB::transaction(function () use ($statement, $batch, $ledgers, $parties, $userId) {
                $now = now();

                foreach ($batch['lines'] as $line) {
                    $ledger = $ledgers[$line->ledger_account_id];
                    $in = $line->money === 'in';
                    $party = $parties[$ledger->id] ?? null;

                    $line->update([
                        'status'            => AccStatementLine::STATUS_CHECKED,
                        'voucher_type'      => $ledger->parent?->code === BankStatementImporter::CONTRA_GROUP_CODE ? 'contra' : ($in ? 'receipt' : 'payment'),
                        'debit_account_id'  => $in ? $statement->account_id : $ledger->id,
                        'credit_account_id' => $in ? $ledger->id : $statement->account_id,
                        'party_type'        => $party['party_type'] ?? null,
                        'party_id'          => $party['party_id'] ?? null,
                        'party_name'        => $party['party_name'] ?? null,
                        'checked_by'        => $userId,
                        'checked_at'        => $now,
                        'updated_by'        => $userId,
                    ]);
                }

                $statement->update(['state' => $this->state($statement, $batch), 'updated_by' => $userId]);

                $this->events->record($statement, AccStatementEvent::CHECKED,
                    "Rows {$batch['first_row']} to {$batch['last_row']} checked, through ".Carbon::parse($batch['to'])->format('d-m-Y').'. '
                    .$batch['lines']->count().' lines, money in '.number_format($batch['money_in'], 2).', money out '.number_format($batch['money_out'], 2).'.', $userId);
            });

            return $this->batch($statement);
        });
    }

    /**
     * Give the checked lines back to editing. Their previews are cleared.
     *
     * @return int how many lines went back
     */
    public function reopen(AccStatement $statement, int $userId): int
    {
        return $this->books->locked($statement->account_id, function () use ($statement, $userId) {
            $statement->refresh();
            $this->assertOpen($statement);

            $count = $this->returnCheckedToPending($statement, $userId, 'Edit ledgers');

            if ($count === 0) {
                $this->books->refuse('statement', 'No batch is checked.');
            }

            return $count;
        });
    }

    private function returnCheckedToPending(AccStatement $statement, int $userId, string $why): int
    {
        return DB::transaction(function () use ($statement, $userId, $why) {
            $lines = $statement->lines()->where('status', AccStatementLine::STATUS_CHECKED)->orderBy('sheet_row')->get(['id', 'sheet_row']);

            if ($lines->isEmpty()) {
                return 0;
            }

            $statement->lines()->where('status', AccStatementLine::STATUS_CHECKED)->update(
                array_fill_keys(AccStatementLine::PREVIEW_COLUMNS, null) + ['status' => AccStatementLine::STATUS_PENDING, 'updated_by' => $userId, 'updated_at' => now()],
            );
            $statement->update(['state' => null, 'updated_by' => $userId]);

            $this->events->record($statement, AccStatementEvent::LEDGERS_EDITED,
                "{$why}: {$lines->count()} lines (rows {$lines->first()->sheet_row} to {$lines->last()->sheet_row}) went back to pending. Their previews were cleared.", $userId);

            return $lines->count();
        });
    }

    /**
     * Lines of a batch that were posted since the file was parked become Skipped, and the action stops.
     *
     * @param  Collection<int, AccStatementLine>  $lines
     */
    private function skipLinesPostedMeanwhile(AccStatement $statement, Collection $lines, int $userId): void
    {
        $known = $this->books->postedRefs($statement->company, $lines->pluck('line_hash')->all());

        if ($known === []) {
            return;
        }

        $posted = $lines->filter(fn (AccStatementLine $line) => isset($known[$line->line_hash]));

        DB::transaction(function () use ($statement, $posted, $userId) {
            $statement->lines()->whereIn('id', $posted->pluck('id'))->update([
                'status' => AccStatementLine::STATUS_SKIPPED, 'match_note' => 'Already posted. Skipped.', 'updated_by' => $userId, 'updated_at' => now(),
            ]);
            $statement->update(['lines_skipped' => $statement->lines()->where('status', AccStatementLine::STATUS_SKIPPED)->count(), 'updated_by' => $userId]);
        });

        $this->books->refuse('statement', $posted->count().' lines were posted since the file was parked and are now skipped (rows '.$this->rows($posted).'). Check again.');
    }

    /**
     * @param  Collection<int, AccStatementLine>  $lines
     */
    private function rows(Collection $lines): string
    {
        $rows = $lines->pluck('sheet_row')->all();

        return implode(', ', array_slice($rows, 0, self::LISTED_ROWS)).(count($rows) > self::LISTED_ROWS ? ' and more' : '');
    }

    // ---------------------------------------------------------------- discard

    /**
     * Delete a statement that has no settled line. A reason is required. The lines go; the row and its history stay.
     */
    public function discard(AccStatement $statement, string $reason, int $userId): void
    {
        $this->books->locked($statement->account_id, function () use ($statement, $reason, $userId) {
            $statement->refresh();

            if ($statement->isDiscarded()) {
                $this->books->refuse('statement', "{$statement->number()} is already discarded.");
            }

            if ($statement->isLocked()) {
                $settled = $statement->lines()->where('status', AccStatementLine::STATUS_SETTLED)->count();

                $this->books->refuse('statement', "{$statement->number()} has {$settled} settled lines. Undo its settlements first.");
            }

            DB::transaction(function () use ($statement, $reason, $userId) {
                $count = $statement->lines()->count();
                $statement->lines()->delete();
                $statement->update(['status' => AccStatement::STATUS_DISCARDED, 'discard_reason' => $reason, 'state' => null, 'updated_by' => $userId]);

                $this->events->record($statement, AccStatementEvent::DISCARDED, "Discarded with {$count} lines. Reason: {$reason}", $userId);
            });
        });
    }

    // ---------------------------------------------------------------- settle

    /**
     * Post the checked batch as the next settlement of the statement, all of it or none.
     *
     * @throws ValidationException when nothing is checked, or the books or the file changed since the check.
     */
    public function settle(AccStatement $statement, int $userId): AccStatementUpload
    {
        return $this->books->locked($statement->account_id, function () use ($statement, $userId) {
            $statement->refresh();
            $this->assertOpen($statement);

            $batch = $this->batch($statement);

            if (! $batch['checked']) {
                $this->books->refuse('statement', 'Nothing is checked. Check a batch first.');
            }

            $stale = match (true) {
                $this->state($statement, $batch) !== $statement->state                                           => 'The books changed after the check.',
                $this->books->postedRefs($statement->company, $batch['lines']->pluck('line_hash')->all()) !== [] => 'Some lines were posted since the check.',
                ($problems = $this->gate($statement, $batch)) !== []                                             => $problems[0],
                default                                                                                          => null,
            };

            if ($stale !== null) {
                $this->returnCheckedToPending($statement, $userId, 'Settle stopped');
                $this->books->refuse('statement', "{$stale} Nothing was posted. The batch is back in pending: check it again.");
            }

            return DB::transaction(fn () => $this->write($statement, $batch, $userId));
        });
    }

    /**
     * @param  array<string, mixed>  $batch
     */
    private function write(AccStatement $statement, array $batch, int $userId): AccStatementUpload
    {
        $upload = AccStatementUpload::create([
            'company_id'         => $statement->company_id,
            'statement_id'       => $statement->id,
            'settlement_no'      => ((int) $statement->settlements()->max('settlement_no')) + 1,
            'chevron_account_id' => $statement->chevron_account_id,
            'account_id'         => $statement->account_id,
            'file_name'          => $statement->file_name,
            'file_hash'          => $statement->file_hash,
            'from_date'          => $batch['from'],
            'to_date'            => $batch['to'],
            'opening_balance'    => $batch['opening'],
            'closing_balance'    => $batch['closing'],
            'money_in'           => $batch['money_in'],
            'money_out'          => $batch['money_out'],
            'lines_posted'       => $batch['lines']->count(),
            'lines_skipped'      => $statement->lines()->where('status', AccStatementLine::STATUS_SKIPPED)->whereBetween('line_date', [$batch['from'], $batch['to']])->count(),
            'status'             => AccStatementUpload::STATUS_POSTED,
            'created_by'         => $userId,
            'updated_by'         => $userId,
        ]);

        $now = now();

        foreach ($batch['lines'] as $line) {
            $party = $line->party_type ? ['party_type' => $line->party_type, 'party_id' => $line->party_id, 'party_name' => $line->party_name] : [];
            $voucherLines = [];

            foreach (['debit' => $line->debit_account_id, 'credit' => $line->credit_account_id] as $side => $accountId) {
                $voucherLines[] = [
                    'account_id' => $accountId,
                    'debit'      => $side === 'debit' ? $line->amount : 0,
                    'credit'     => $side === 'credit' ? $line->amount : 0,
                ] + ($accountId !== $statement->account_id ? $party : []);
            }

            $voucher = $this->vouchers->create([
                'company_id'    => $statement->company_id,
                'voucher_type'  => $line->voucher_type,
                'voucher_date'  => $line->line_date->toDateString(),
                'narration'     => $line->details,
                'source_type'   => AccStatementUpload::SOURCE_TYPE,
                'source_id'     => $upload->id,
                'source_ref'    => $line->line_hash,
                'source_doc_no' => $this->documentNo($statement, $line),
                'is_auto'       => true,
                'lines'         => $voucherLines,
            ], $userId);

            $line->update([
                'status'        => AccStatementLine::STATUS_SETTLED,
                'settlement_id' => $upload->id,
                'voucher_id'    => $voucher->id,
                'settled_by'    => $userId,
                'settled_at'    => $now,
                'updated_by'    => $userId,
            ]);
        }

        $left = $statement->lines()->whereIn('status', [AccStatementLine::STATUS_PENDING, AccStatementLine::STATUS_CHECKED])->count();

        $statement->update([
            'lines_settled' => $statement->lines()->where('status', AccStatementLine::STATUS_SETTLED)->count(),
            'status'        => $left === 0 ? AccStatement::STATUS_SETTLED : AccStatement::STATUS_OPEN,
            'settled_at'    => $left === 0 ? $now : null,
            'state'         => null,
            'updated_by'    => $userId,
        ]);

        $this->events->record($statement, AccStatementEvent::SETTLED,
            "Settlement {$upload->settlement_no}: {$batch['lines']->count()} vouchers, ".Carbon::parse($batch['from'])->format('d-m-Y').' to '.Carbon::parse($batch['to'])->format('d-m-Y')
            .', money in '.number_format($batch['money_in'], 2).', money out '.number_format($batch['money_out'], 2).($left === 0 ? '. The statement is settled.' : ". {$left} lines stay pending."),
            $userId, null, $upload->id);

        return $upload;
    }

    // ---------------------------------------------------------------- undo

    /**
     * Cancel the vouchers of a settlement. Its lines go back to Checked with their picks and previews, and the
     * statement is open again. Only the newest settlement of the fund can be undone.
     *
     * @return int how many vouchers were cancelled
     */
    public function undo(AccStatementUpload $upload, string $reason, int $userId): int
    {
        return $this->books->locked($upload->account_id, function () use ($upload, $reason, $userId) {
            $upload->refresh();

            if (! $upload->isPosted()) {
                $this->books->refuse('upload', 'This settlement is already undone.');
            }
            if (! $upload->isNewestPosted()) {
                $this->books->refuse('upload', 'Only the newest settlement of this fund can be undone. Undo the later one first.');
            }

            return DB::transaction(function () use ($upload, $reason, $userId) {
                $vouchers = $upload->vouchers()->posted()->orderBy('id')->get();
                $vouchers->each(fn (AccVoucher $voucher) => $this->vouchers->cancelForSettlementUndo($voucher, $reason, $userId));

                $upload->update(['status' => AccStatementUpload::STATUS_UNDONE, 'updated_by' => $userId]);

                $statement = $upload->statement;

                if ($statement) {
                    AccStatementLine::unlocked(function () use ($upload, $userId) {
                        $upload->lines()->get()->each(fn (AccStatementLine $line) => $line->update([
                            'status'        => AccStatementLine::STATUS_CHECKED,
                            'settlement_id' => null,
                            'voucher_id'    => null,
                            'settled_by'    => null,
                            'settled_at'    => null,
                            'updated_by'    => $userId,
                        ]));
                    });

                    $statement->update([
                        'lines_settled' => $statement->lines()->where('status', AccStatementLine::STATUS_SETTLED)->count(),
                        'status'        => AccStatement::STATUS_OPEN,
                        'settled_at'    => null,
                        'updated_by'    => $userId,
                    ]);
                    $statement->update(['state' => $this->state($statement, $this->batch($statement))]);

                    $this->events->record($statement, AccStatementEvent::UNDONE,
                        "Settlement {$upload->settlement_no} undone: {$vouchers->count()} vouchers cancelled. Reason: {$reason}", $userId, null, $upload->id);
                }

                return $vouchers->count();
            });
        });
    }

    // ---------------------------------------------------------------- read side

    /**
     * The Document of a voucher made from a line. The reference stands first, so it is never cut off.
     */
    public function documentNo(AccStatement $statement, AccStatementLine $line): string
    {
        return $line->reference_no.' · '.Str::limit($statement->file_name, 60, '').' row '.$line->sheet_row;
    }

    /**
     * @return array{total: int, pending: int, checked: int, settled: int, skipped: int}
     */
    public function counts(AccStatement $statement): array
    {
        $by = $statement->lines()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            'total'   => (int) $by->sum(),
            'pending' => (int) ($by[AccStatementLine::STATUS_PENDING] ?? 0),
            'checked' => (int) ($by[AccStatementLine::STATUS_CHECKED] ?? 0),
            'settled' => (int) ($by[AccStatementLine::STATUS_SETTLED] ?? 0),
            'skipped' => (int) ($by[AccStatementLine::STATUS_SKIPPED] ?? 0),
        ];
    }

    /**
     * Every line of the statement, for the lines table of the page.
     *
     * @return list<array<string, mixed>>
     */
    public function linesPayload(AccStatement $statement): array
    {
        return $this->payloadOf($statement->lines()->with(['settlement:id,settlement_no', 'voucher:id,voucher_no'])->orderBy('sheet_row')->get());
    }

    /**
     * One line in the shape of linesPayload(), as the answer of a pick.
     *
     * @return array<string, mixed>
     */
    public function linePayload(AccStatementLine $line): array
    {
        return $this->payloadOf(collect([$line->load(['settlement:id,settlement_no', 'voucher:id,voucher_no'])]))[0];
    }

    /**
     * Debit and Credit are the sides the statement file prints for the picked ledger: money out is Debit, money in is Credit.
     *
     * @param  Collection<int, AccStatementLine>  $lines
     * @return list<array<string, mixed>>
     */
    private function payloadOf(Collection $lines): array
    {
        $accounts = AccAccount::whereIn('id', $lines->pluck('chart_account_id')->merge($lines->pluck('ledger_account_id'))->filter()->unique()->all())
            ->get(['id', 'code', 'name'])->keyBy('id');
        $text = fn (?int $id) => $id && isset($accounts[$id]) ? $accounts[$id]->code.' – '.$accounts[$id]->name : null;

        return $lines->map(fn (AccStatementLine $line) => [
            'id'            => $line->id,
            'ref'           => $line->reference_no,
            'row'           => $line->sheet_row,
            'date'          => $line->line_date->format('d-m-Y'),
            'date_iso'      => $line->line_date->toDateString(),
            'details'       => $line->details,
            'money'         => $line->money,
            'amount'        => (float) $line->amount,
            'debit'         => $line->money === 'out' ? (float) $line->amount : 0.0,
            'credit'        => $line->money === 'in' ? (float) $line->amount : 0.0,
            'balance'       => $line->file_balance === null ? null : (float) $line->file_balance,
            'status'        => $line->status,
            'match'         => $line->match_status,
            'note'          => $line->match_note,
            'file_chart'    => $line->file_chart,
            'file_ledger'   => $line->file_ledger,
            'head_id'       => $line->chart_account_id,
            'ledger_id'     => $line->ledger_account_id,
            'head_text'     => $text($line->chart_account_id),
            'ledger_text'   => $text($line->ledger_account_id),
            'type'          => $line->voucher_type,
            'settlement_no' => $line->settlement?->settlement_no,
            'settlement_id' => $line->settlement_id,
            'voucher_id'    => $line->voucher_id,
            'voucher_no'    => $line->voucher?->voucher_no,
        ])->values()->all();
    }

    /**
     * The demo of the checked batch: one voucher for each line, and what each ledger would show. Nothing is written.
     *
     * @return array{vouchers: list<array<string, mixed>>, effect: list<array<string, mixed>>, totals: array{debit: float, credit: float}, ledgers: list<array{id: int, text: string}>, batch: array<string, mixed>}
     */
    public function demo(AccStatement $statement): array
    {
        $lines = $statement->lines()->where('status', AccStatementLine::STATUS_CHECKED)->orderBy('sheet_row')->get();
        $batch = $this->batch($statement);
        $summary = ['from' => $batch['from'], 'to' => $batch['to'], 'first_row' => $batch['first_row'], 'last_row' => $batch['last_row'],
            'lines'        => $lines->count(), 'money_in' => $batch['money_in'], 'money_out' => $batch['money_out'], 'closing' => $batch['closing']];

        if ($lines->isEmpty()) {
            return ['vouchers' => [], 'effect' => [], 'totals' => ['debit' => 0.0, 'credit' => 0.0], 'ledgers' => [], 'batch' => $summary];
        }

        $ids = $lines->pluck('debit_account_id')->merge($lines->pluck('credit_account_id'))->push($statement->account_id)->unique()->values()->all();
        $accounts = AccAccount::with('parent:id,code,name')->whereIn('id', $ids)->get()->keyBy('id');

        $vouchers = $lines->map(fn (AccStatementLine $line) => [
            'line_id'   => $line->id,
            'ref'       => $line->reference_no,
            'row'       => $line->sheet_row,
            'date'      => $line->line_date->format('d-m-Y'),
            'type'      => AccVoucher::TYPES[$line->voucher_type] ?? $line->voucher_type,
            'debit'     => $this->books->side($accounts[$line->debit_account_id]),
            'credit'    => $this->books->side($accounts[$line->credit_account_id]),
            'amount'    => (float) $line->amount,
            'party'     => $line->party_name,
            'narration' => $line->details,
            'document'  => $this->documentNo($statement, $line),
        ])->all();

        $now = $this->books->balances($statement->company, $ids);
        $effect = [];
        foreach ($ids as $id) {
            $debit = round((float) $lines->where('debit_account_id', $id)->sum(fn (AccStatementLine $line) => (float) $line->amount), 2);
            $credit = round((float) $lines->where('credit_account_id', $id)->sum(fn (AccStatementLine $line) => (float) $line->amount), 2);
            $before = (float) ($now[$id] ?? 0.0);

            $effect[] = ['id' => $id, 'code' => $accounts[$id]->code, 'name' => $accounts[$id]->name, 'now' => $before, 'debit' => $debit, 'credit' => $credit, 'after' => round($before + $debit - $credit, 2)];
        }
        usort($effect, fn (array $a, array $b) => strcmp($a['code'], $b['code']));

        $ledgers = collect($ids)->sortBy(fn (int $id) => $id === $statement->account_id ? '' : $accounts[$id]->code)
            ->map(fn (int $id) => ['id' => $id, 'text' => $accounts[$id]->code.' – '.$accounts[$id]->name])->values()->all();

        return [
            'vouchers' => $vouchers,
            'effect'   => $effect,
            'totals'   => ['debit' => round(array_sum(array_column($effect, 'debit')), 2), 'credit' => round(array_sum(array_column($effect, 'credit')), 2)],
            'ledgers'  => $ledgers,
            'batch'    => $summary,
        ];
    }

    /**
     * The ledger of one account as it would read after the checked batch. Nothing is written. Each row names the
     * other side of its voucher ("other", with Dr or Cr), as the Ledger report does.
     *
     * @return array<string, mixed>
     */
    public function demoLedger(AccStatement $statement, int $accountId): array
    {
        $batch = $this->batch($statement);
        $lines = $statement->lines()
            ->where('status', AccStatementLine::STATUS_CHECKED)
            ->where(fn ($query) => $query->where('debit_account_id', $accountId)->orWhere('credit_account_id', $accountId))
            ->orderBy('line_date')->orderBy('sheet_row')
            ->get();

        $account = AccAccount::with('parent:id,code,name')->findOrFail($accountId);
        $others = AccAccount::with('parent:id,code,name')
            ->whereIn('id', $lines->pluck('debit_account_id')->merge($lines->pluck('credit_account_id'))->unique()->all())->get()->keyBy('id');
        $opening = (float) ($batch['from'] ? ($this->books->balances($statement->company, [$accountId], '<', $batch['from'])[$accountId] ?? 0.0) : 0.0);
        $isFund = $accountId === $statement->account_id;

        $running = $opening;
        $rows = [];
        foreach ($lines as $line) {
            $debit = $line->debit_account_id === $accountId ? (float) $line->amount : 0.0;
            $credit = $line->credit_account_id === $accountId ? (float) $line->amount : 0.0;
            $running = round($running + $debit - $credit, 2);
            $other = $others[$debit > 0 ? $line->credit_account_id : $line->debit_account_id];
            $fileBalance = $line->file_balance === null ? null : (float) $line->file_balance;

            $rows[] = [
                'ref'          => $line->reference_no,
                'line_id'      => $line->id,
                'date'         => $line->line_date->format('d-m-Y'),
                'type'         => AccVoucher::TYPES[$line->voucher_type] ?? $line->voucher_type,
                'other'        => ['side' => $debit > 0 ? 'Cr' : 'Dr', 'head_code' => $other->parent?->code, 'head' => $other->parent?->name, 'code' => $other->code, 'name' => $other->name],
                'debit'        => $debit,
                'credit'       => $credit,
                'balance'      => $running,
                'file_balance' => $isFund ? $fileBalance : null,
                'agrees'       => $isFund && $fileBalance !== null ? abs($running - $fileBalance) < 0.005 : null,
            ];
        }

        return [
            'account' => ['id' => $account->id, 'code' => $account->code, 'name' => $account->name, 'head' => $account->parent?->name],
            'is_fund' => $isFund,
            'before'  => $opening,
            'from'    => $batch['from'],
            'rows'    => $rows,
            'debit'   => round(array_sum(array_column($rows, 'debit')), 2),
            'credit'  => round(array_sum(array_column($rows, 'credit')), 2),
            'after'   => $running,
        ];
    }

    /**
     * Where one line comes from: the file, each step and who took it.
     *
     * @return array<string, mixed>
     */
    public function trail(AccStatementLine $line): array
    {
        $statement = $line->statement()->with(['fund', 'company'])->first();
        $events = AccStatementEvent::where('line_id', $line->id)->orderBy('id')->get();
        $users = User::whereIn('id', array_filter([$line->picked_by, $line->checked_by, $line->settled_by, ...$events->pluck('created_by')->all()]))->pluck('name', 'id');
        $account = AccAccount::with('parent:id,code,name')->whereIn('id', array_filter([$line->chart_account_id, $line->ledger_account_id]))->get()->keyBy('id');
        $when = fn (mixed $date) => $date ? Carbon::parse($date)->format('d-m-Y H:i') : null;
        $who = fn (?int $id) => $id ? ($users[$id] ?? 'Not recorded') : null;

        $picked = $line->ledger_account_id && isset($account[$line->ledger_account_id])
            ? ($account[$line->ledger_account_id]->parent?->name ? $account[$line->ledger_account_id]->parent->name.' › ' : '').$account[$line->ledger_account_id]->code.' – '.$account[$line->ledger_account_id]->name
            : null;

        return [
            'reference'   => $line->reference_no,
            'statement'   => $statement->number().' · '.$statement->file_name.' · sheet row '.$line->sheet_row,
            'fund'        => $statement->fund ? BankStatementImporter::fundLabel($statement->fund) : 'The account no longer exists',
            'books'       => $statement->company->name,
            'file_chart'  => $line->file_chart,
            'file_ledger' => $line->file_ledger,
            'matched'     => ($line->match_note ?: 'Matched from the file').' ('.$when($line->created_at).')',
            'picked'      => $line->picked_by ? ['text' => $picked ?? 'Cleared', 'by' => $who($line->picked_by), 'at' => $when($line->picked_at)] : null,
            'ledger'      => $picked,
            'checked'     => $line->checked_by ? ['by' => $who($line->checked_by), 'at' => $when($line->checked_at)] : null,
            'settled'     => $line->settled_by ? ['by' => $who($line->settled_by), 'at' => $when($line->settled_at), 'settlement' => $line->settlement?->settlement_no] : null,
            'voucher'     => $line->voucher_id ? ['id' => $line->voucher_id, 'no' => $line->voucher?->voucher_no] : null,
            'status'      => $line->status,
            'events'      => $events->map(fn (AccStatementEvent $event) => [
                'at'     => $when($event->created_at),
                'by'     => $who($event->created_by),
                'event'  => AccStatementEvent::LABELS[$event->event] ?? $event->event,
                'detail' => $event->detail,
            ])->all(),
        ];
    }

    /**
     * The posted voucher of one settled line, laid out as the Voucher screen lays it out, for the modal on the statement page.
     *
     * @return array{id: int, voucher_no: string, type: string, date: string, posted: bool, cancel_reason: ?string, reference: string, document: ?string, narration: ?string, prepared_by: ?string, lines: list<array<string, mixed>>, total_debit: float, total_credit: float}
     */
    public function postedVoucher(AccStatementLine $line): array
    {
        $voucher = $line->voucher()->with(['lines.account.parent', 'creator'])->first();

        abort_if($voucher === null, 404, 'This line has no voucher.');

        return [
            'id'            => $voucher->id,
            'voucher_no'    => $voucher->voucher_no,
            'type'          => AccVoucher::TYPES[$voucher->voucher_type] ?? $voucher->voucher_type,
            'date'          => $voucher->voucher_date->format('d-m-Y'),
            'posted'        => $voucher->isPosted(),
            'cancel_reason' => $voucher->isPosted() ? null : $voucher->cancel_reason,
            'reference'     => $line->reference_no,
            'document'      => $voucher->source_doc_no,
            'narration'     => $voucher->narration,
            'prepared_by'   => $voucher->creator?->name,
            'lines'         => $voucher->lines->map(fn ($voucherLine) => [
                'head_code' => $voucherLine->account->parent?->code,
                'head'      => $voucherLine->account->parent?->name,
                'code'      => $voucherLine->account->code,
                'name'      => $voucherLine->account->name,
                'party'     => $voucherLine->party_name,
                'narration' => $voucherLine->narration,
                'debit'     => (float) $voucherLine->debit,
                'credit'    => (float) $voucherLine->credit,
            ])->values()->all(),
            'total_debit'  => round((float) $voucher->lines->sum('debit'), 2),
            'total_credit' => round((float) $voucher->lines->sum('credit'), 2),
        ];
    }

    /**
     * Every line with its reference, picks, voucher and who did what: the sheet an auditor asks for.
     *
     * @return list<list<mixed>>
     */
    public function referenceRows(AccStatement $statement): array
    {
        $lines = $statement->lines()->with(['settlement:id,settlement_no', 'voucher:id,voucher_no', 'chart:id,code,name', 'ledger:id,code,name'])->orderBy('sheet_row')->get();
        $users = User::whereIn('id', $lines->pluck('picked_by')->merge($lines->pluck('checked_by'))->merge($lines->pluck('settled_by'))->filter()->unique()->all())->pluck('name', 'id');
        $day = fn (mixed $date) => $date ? Carbon::parse($date)->format('d-m-Y H:i') : null;

        return $lines->map(fn (AccStatementLine $line) => [
            $line->reference_no, $line->sheet_row, $line->line_date->format('d-m-Y'), $line->details,
            $line->money === 'in' ? 'Money in' : 'Money out', (float) $line->amount, $line->file_balance === null ? null : (float) $line->file_balance,
            $line->file_chart, $line->file_ledger,
            $line->chart ? $line->chart->code.' '.$line->chart->name : null, $line->ledger ? $line->ledger->code.' '.$line->ledger->name : null,
            ucfirst($line->status), $line->settlement ? 'Settlement '.$line->settlement->settlement_no : null, $line->voucher?->voucher_no,
            $users[$line->picked_by] ?? null, $day($line->picked_at), $users[$line->checked_by] ?? null, $day($line->checked_at),
            $users[$line->settled_by] ?? null, $day($line->settled_at),
        ])->all();
    }
}
