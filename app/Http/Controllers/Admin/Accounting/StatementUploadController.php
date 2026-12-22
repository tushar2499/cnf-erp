<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\Statement\ActStatementRequest;
use App\Http\Requests\Admin\Accounting\Statement\BulkPickStatementRequest;
use App\Http\Requests\Admin\Accounting\Statement\CheckStatementRequest;
use App\Http\Requests\Admin\Accounting\Statement\CreateStatementRequest;
use App\Http\Requests\Admin\Accounting\Statement\DiscardStatementRequest;
use App\Http\Requests\Admin\Accounting\Statement\IndexStatementRequest;
use App\Http\Requests\Admin\Accounting\Statement\ParkStatementRequest;
use App\Http\Requests\Admin\Accounting\Statement\PickStatementRequest;
use App\Http\Requests\Admin\Accounting\Statement\ShowStatementRequest;
use App\Http\Requests\Admin\Accounting\Statement\ShowStatementVoucherRequest;
use App\Http\Requests\Admin\Accounting\Statement\UndoStatementRequest;
use App\Models\Accounting\AccStatement;
use App\Models\Accounting\AccStatementEvent;
use App\Models\Accounting\AccStatementLine;
use App\Models\Accounting\AccStatementUpload;
use App\Services\Accounting\BankStatementImporter;
use App\Services\Accounting\StatementFileException;
use App\Services\Accounting\StatementLedgerMatcher;
use App\Services\Accounting\StatementService;
use App\Services\ActivityLogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

/**
 * Bank and cash statements: park a file, pick ledgers, check a batch, settle it in parts, undo a settlement (plan 057).
 */
class StatementUploadController extends Controller
{
    /** The columns of the bank statement workbook, in its order. */
    private const SAMPLE_HEADER = ['SL.', 'Date', 'Details', 'Particulars', 'Voucher_No.', 'Chart_of_Accounts', 'Ledger', 'Deprtment', 'Debit', 'Credit', 'Balance', 'Remarks'];

    /** The columns of the reference list. */
    private const REFERENCE_HEADER = [
        'Reference', 'Sheet row', 'Date', 'Details', 'Money', 'Amount', 'Statement balance', 'File chart head', 'File ledger', 'Chart head',
        'Ledger', 'Status', 'Settlement', 'Voucher', 'Picked by', 'Picked on', 'Checked by', 'Checked on', 'Settled by', 'Settled on',
    ];

    public function __construct(
        private BankStatementImporter $importer,
        private StatementService $statements,
        private StatementLedgerMatcher $matcher,
        private ActivityLogService $activityLogService,
    ) {}

    // ---------------------------------------------------------------- list and park

    public function index(IndexStatementRequest $request)
    {
        if ($request->ajax()) {
            return $this->table($request);
        }

        return view('admin.accounting.statement-uploads.index', [
            'funds'   => $this->importer->funds(),
            'company' => $this->importer->company(),
            'stages'  => AccStatement::STAGE_LABELS,
        ]);
    }

    public function create(CreateStatementRequest $request)
    {
        return view('admin.accounting.statement-uploads.create', [
            'funds' => $this->importer->funds(),
        ]);
    }

    public function store(ParkStatementRequest $request): JsonResponse
    {
        $file = $request->file('file');
        set_time_limit(300);

        try {
            $parked = $this->statements->park($request->fund(), $file->getPathname(), $file->getClientOriginalName(), $request->user()->id);
        } catch (StatementFileException $e) {
            return response()->json([
                'message'       => $e->getMessage(),
                'errors'        => ['file' => [$e->getMessage()]],
                'statement_url' => $e->statementId ? route('admin.accounting.statement-uploads.show', $e->statementId) : null,
            ], 422);
        }

        $statement = $parked['statement'];

        if (! $parked['reopened']) {
            $this->activityLogService->logImport(ActivityLogNameEnum::VOUCHER, 'bank statement parked', [
                'message'   => "{$statement->number()} parked.",
                'statement' => $statement->number(),
                'fund'      => BankStatementImporter::fundLabel($request->fund()),
                'lines'     => $statement->lines_total,
                'skipped'   => $statement->lines_skipped,
            ], BankStatementImporter::COMPANY_SLUG);
        }

        return response()->json([
            'message'  => $parked['reopened']
                ? "This file is already parked as {$statement->number()}. It is open."
                : "{$statement->number()} parked with {$statement->lines_total} lines. Nothing is posted yet.",
            'redirect' => route('admin.accounting.statement-uploads.show', $statement),
        ]);
    }

    // ---------------------------------------------------------------- statement page

    public function show(ShowStatementRequest $request, AccStatement $statement)
    {
        $statement->load(['fund', 'company', 'ledger', 'contraLedger', 'createdBy']);
        $counts = $this->statements->counts($statement);
        $batch = $statement->isOpen() ? $this->statements->defaultBatch($statement) : null;

        return view('admin.accounting.statement-uploads.statement', [
            'statement'   => $statement,
            'counts'      => $counts,
            'fundLabel'   => $statement->fund ? BankStatementImporter::fundLabel($statement->fund) : 'The account no longer exists',
            'locked'      => $statement->isLocked(),
            'stage'       => $statement->stage(),
            'settlements' => $statement->settlements()->with('createdBy:id,name')->orderBy('settlement_no')->get(),
            'problems'    => $batch ? $this->statements->gate($statement, $batch) : [],
            'eventCount'  => $statement->events()->count(),
            'events'      => AccStatementEvent::LABELS,
        ]);
    }

    public function lines(ShowStatementRequest $request, AccStatement $statement): JsonResponse
    {
        return response()->json(['lines' => $this->statements->linesPayload($statement), 'counts' => $this->statements->counts($statement)]);
    }

    public function options(ShowStatementRequest $request, AccStatement $statement): JsonResponse
    {
        return response()->json($this->matcher->options($statement));
    }

    public function batch(ShowStatementRequest $request, AccStatement $statement): JsonResponse
    {
        $through = $request->query('through');
        $batch = $through ? $this->statements->batch($statement, $through) : $this->statements->defaultBatch($statement);

        return response()->json($this->batchPayload($statement, $batch));
    }

    public function demo(ShowStatementRequest $request, AccStatement $statement): JsonResponse
    {
        return response()->json($this->statements->demo($statement));
    }

    public function demoLedger(ShowStatementRequest $request, AccStatement $statement): JsonResponse
    {
        return response()->json($this->statements->demoLedger($statement, (int) $request->query('account_id', $statement->account_id)));
    }

    public function trail(ShowStatementRequest $request, AccStatement $statement, AccStatementLine $line): JsonResponse
    {
        return response()->json($this->statements->trail($line));
    }

    public function voucher(ShowStatementVoucherRequest $request, AccStatement $statement, AccStatementLine $line): JsonResponse
    {
        return response()->json($this->statements->postedVoucher($line));
    }

    public function history(ShowStatementRequest $request, AccStatement $statement): JsonResponse
    {
        $query = AccStatementEvent::query()
            ->leftJoin('users', 'users.id', '=', 'acc_statement_events.created_by')
            ->where('acc_statement_events.statement_id', $statement->id)
            ->select('acc_statement_events.*', 'users.name as user_name')
            ->when($request->query('event'), fn ($q, $event) => $q->where('acc_statement_events.event', $event))
            ->when($request->query('reference'), fn ($q, $reference) => $q->where('acc_statement_events.reference_no', 'like', trim($reference).'%'))
            ->when(! $request->has('order'), fn ($q) => $q->orderByDesc('acc_statement_events.id'));

        return DataTables::of($query)
            ->addColumn('when', fn (AccStatementEvent $event) => $event->created_at->format('d-m-Y H:i'))
            ->addColumn('who', fn (AccStatementEvent $event) => e($event->user_name ?? 'Not recorded'))
            ->addColumn('event_label', fn (AccStatementEvent $event) => AccStatementEvent::LABELS[$event->event] ?? $event->event)
            ->editColumn('reference_no', fn (AccStatementEvent $event) => $event->reference_no && $event->line_id
                ? '<a href="#" class="line-trail" data-line="'.$event->line_id.'">'.e($event->reference_no).'</a>'
                : '')
            ->editColumn('detail', fn (AccStatementEvent $event) => e($event->detail))
            ->rawColumns(['who', 'reference_no', 'detail'])
            ->make(true);
    }

    public function references(ShowStatementRequest $request, AccStatement $statement): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('References');
        $sheet->fromArray([self::REFERENCE_HEADER, ...$this->statements->referenceRows($statement)], null, 'A1', true);
        $sheet->getStyle('A1:T1')->getFont()->setBold(true);
        $sheet->getStyle('F:G')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
        foreach (range('A', 'T') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        return response()->streamDownload(
            fn () => (new Xlsx($spreadsheet))->save('php://output'),
            strtolower($statement->number()).'-references.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    // ---------------------------------------------------------------- actions on a statement

    public function pick(PickStatementRequest $request, AccStatement $statement, AccStatementLine $line): JsonResponse
    {
        $result = $this->statements->pick($line, $request->integer('head_id') ?: null, $request->integer('ledger_id') ?: null, $request->user()->id);

        return response()->json([
            'message' => 'Saved.',
            'warning' => $result['warning'],
            'line'    => $this->statements->linePayload($line->refresh()),
            'counts'  => $this->statements->counts($statement),
        ]);
    }

    public function bulk(BulkPickStatementRequest $request, AccStatement $statement): JsonResponse
    {
        $count = $this->statements->bulkPick($statement, $request->input('line_ids'), $request->integer('head_id'), $request->integer('ledger_id'), $request->user()->id);

        return response()->json(['message' => "{$count} lines set."]);
    }

    public function rematch(ActStatementRequest $request, AccStatement $statement): JsonResponse
    {
        $result = $this->statements->rematch($statement, $request->user()->id);

        return response()->json(['message' => "{$result['lines']} lines matched again. {$result['changed']} changed."]);
    }

    public function check(CheckStatementRequest $request, AccStatement $statement): JsonResponse
    {
        $batch = $this->statements->check($statement, $request->input('through'), $request->user()->id);

        $this->logAction($statement, 'CHECK', "Statement {$statement->number()} checked", [
            'rows'      => $batch['first_row'].' to '.$batch['last_row'],
            'lines'     => $batch['lines']->count(),
            'through'   => $batch['to'],
            'money_in'  => number_format($batch['money_in'], 2),
            'money_out' => number_format($batch['money_out'], 2),
        ]);

        return response()->json([
            'message' => $batch['lines']->count().' lines checked. The vouchers shown are a demo. Nothing is posted yet.',
            'batch'   => $this->batchPayload($statement, $batch),
        ]);
    }

    public function reopen(ActStatementRequest $request, AccStatement $statement): JsonResponse
    {
        $count = $this->statements->reopen($statement, $request->user()->id);

        $this->logAction($statement, 'REOPEN', "Statement {$statement->number()} opened for ledger edits", ['lines' => $count]);

        return response()->json(['message' => "{$count} lines are open for editing. Their demo vouchers were cleared."]);
    }

    public function settle(ActStatementRequest $request, AccStatement $statement): JsonResponse
    {
        set_time_limit(300);
        $upload = $this->statements->settle($statement, $request->user()->id);
        $statement->refresh();

        $this->logAction($statement, 'SETTLE', "Statement {$statement->number()} settled: settlement {$upload->settlement_no}", [
            'settlement' => $upload->settlement_no,
            'vouchers'   => $upload->lines_posted,
            'from'       => $upload->from_date->toDateString(),
            'to'         => $upload->to_date->toDateString(),
            'money_in'   => number_format((float) $upload->money_in, 2),
            'money_out'  => number_format((float) $upload->money_out, 2),
            'closing'    => number_format((float) $upload->closing_balance, 2),
        ]);

        return response()->json([
            'message'  => "Settlement {$upload->settlement_no}: {$upload->lines_posted} vouchers posted."
                .($statement->isSettled() ? " {$statement->number()} is settled." : ''),
            'redirect' => route('admin.accounting.statement-uploads.show', $statement),
        ]);
    }

    public function discard(DiscardStatementRequest $request, AccStatement $statement): JsonResponse
    {
        $this->statements->discard($statement, $request->validated('reason'), $request->user()->id);

        $this->logAction($statement, 'DISCARD', "Statement {$statement->number()} discarded", ['reason' => $request->validated('reason')]);

        return response()->json(['message' => "{$statement->number()} discarded."]);
    }

    // ---------------------------------------------------------------- settlements

    public function settlement(ShowStatementRequest $request, AccStatementUpload $upload)
    {
        $upload->load(['fund', 'ledger', 'company', 'createdBy', 'updatedBy', 'statement']);

        return view('admin.accounting.statement-uploads.settlement', [
            'upload'   => $upload,
            'lines'    => $upload->lines()->with(['voucher:id,voucher_no,status', 'chart:id,code,name', 'ledger:id,code,name'])->orderBy('sheet_row')->get(),
            'vouchers' => $upload->statement_id && $upload->isPosted() ? collect() : $upload->vouchers()->orderBy('voucher_date')->orderBy('id')->get(),
            'isNewest' => $upload->isNewestPosted(),
        ]);
    }

    public function undo(UndoStatementRequest $request, AccStatementUpload $upload): JsonResponse
    {
        $count = $this->statements->undo($upload, $request->validated('reason'), $request->user()->id);

        if ($upload->statement) {
            $this->logAction($upload->statement, 'UNDO', "Settlement {$upload->settlement_no} of {$upload->statement->number()} undone", [
                'vouchers' => $count,
                'reason'   => $request->validated('reason'),
            ]);
        }

        return response()->json(['message' => "Settlement undone. {$count} vouchers cancelled."]);
    }

    public function sample(IndexStatementRequest $request): StreamedResponse
    {
        $date = Date::PHPToExcel(Carbon::today()->subDay());

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Statement');
        $sheet->fromArray([
            self::SAMPLE_HEADER,
            [null, $date, 'Opening Balance', null, null, null, null, null, null, null, 1000],
            [1, $date, 'Loan received', null, null, '020108_Loan From Directors', '0201080001_Loan From Managing Directors', null, null, 5000, 6000],
            [2, $date, 'Bank charge', null, null, '050204_Financial Expense', '0502040006_Bank Charges & Fees (Finance)', null, 75, null, 5925],
            [3, $date, 'Cash withdrawn for office', null, null, '060101_Contra Assets', '0601012002_Cash_Head Office', null, 2000, null, 3925],
        ], null, 'A1', true);
        $sheet->getStyle('A1:L1')->getFont()->setBold(true);
        $sheet->getStyle('B2:B5')->getNumberFormat()->setFormatCode('dd-mm-yyyy');
        $sheet->getStyle('I2:K5')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
        foreach (range('A', 'L') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        return response()->streamDownload(
            fn () => (new Xlsx($spreadsheet))->save('php://output'),
            'statement-upload-sample.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    // ---------------------------------------------------------------- helpers

    /**
     * @param  array<string, mixed>  $batch
     * @return array<string, mixed>
     */
    private function batchPayload(AccStatement $statement, array $batch): array
    {
        return [
            'checked'       => $batch['checked'],
            'through'       => $batch['through'],
            'dates'         => $batch['dates'],
            'days'          => $batch['days'],
            'ready_through' => $batch['ready_through'],
            'from'          => $batch['from'],
            'to'            => $batch['to'],
            'first_row'     => $batch['first_row'],
            'last_row'      => $batch['last_row'],
            'lines'         => $batch['lines']->count(),
            'money_in'      => $batch['money_in'],
            'money_out'     => $batch['money_out'],
            'opening'       => $batch['opening'],
            'closing'       => $batch['closing'],
            'problems'      => $this->statements->gate($statement, $batch),
            'pending_after' => max(0, $this->statements->counts($statement)['pending'] - ($batch['checked'] ? 0 : $batch['lines']->count())),
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function logAction(AccStatement $statement, string $event, string $description, array $properties): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::VOUCHER,
            description: $description,
            subject: $statement,
            additionalProperties: ['attributes' => ['statement' => $statement->number(), 'file' => $statement->file_name, ...$properties]],
            event: $event,
            companyId: $statement->company_id,
        );
    }

    private function table(Request $request): JsonResponse
    {
        $canUpload = $request->user()->hasPermission('admin.accounting.statement.upload');
        $term = trim((string) $request->query('q'));

        $query = AccStatement::query()
            ->with(['fund', 'company:id,name'])
            ->leftJoin('users', 'users.id', '=', 'acc_statements.created_by')
            ->select('acc_statements.*', 'users.name as creator_name')
            ->selectRaw('(select count(*) from acc_statement_lines as c where c.statement_id = acc_statements.id and c.status = ?) as lines_checked', [AccStatementLine::STATUS_CHECKED])
            ->selectRaw('(select count(*) from acc_statement_uploads as u where u.statement_id = acc_statements.id and u.status = ?) as settlements_posted', [AccStatementUpload::STATUS_POSTED])
            ->when(! $request->boolean('show_discarded'), fn ($q) => $q->where('acc_statements.status', '!=', AccStatement::STATUS_DISCARDED))
            ->when($request->query('chevron_account_id'), fn ($q, $id) => $q->where('acc_statements.chevron_account_id', $id))
            ->when($request->query('from'), fn ($q, $date) => $q->where('acc_statements.to_date', '>=', $date))
            ->when($request->query('to'), fn ($q, $date) => $q->where('acc_statements.from_date', '<=', $date))
            ->when($request->query('stage'), fn ($q, $stage) => $this->whereStage($q, $stage))
            ->when($term !== '', fn ($q) => $q->where(function ($w) use ($term) {
                $w->where('acc_statements.file_name', 'like', "%{$term}%");

                if (preg_match('/^stm0*(\d+)$/i', $term, $number)) {
                    $w->orWhere('acc_statements.id', (int) $number[1]);
                }

                $w->orWhereExists(fn ($e) => $e->select(DB::raw(1))->from('acc_statement_lines as r')
                    ->whereColumn('r.statement_id', 'acc_statements.id')->where('r.reference_no', 'like', strtoupper($term).'%'));
            }))
            // Latest statement first, until a column header is clicked.
            ->when(! $request->has('order'), fn ($q) => $q->orderByDesc('acc_statements.id'));

        return DataTables::of($query)
            ->addColumn('number', fn (AccStatement $s) => '<a href="'.route('admin.accounting.statement-uploads.show', $s).'" class="fw-semibold">'.e($s->number()).'</a>')
            ->addColumn('fund_label', function (AccStatement $s) {
                if (! $s->fund) {
                    return '<span class="text-muted">The account no longer exists</span>';
                }

                return e($s->fund->account_no).'<div class="small text-muted">'.e(implode(' · ', array_filter([$s->fund->account_name, $s->fund->bank_name]))).' ('.e($s->fund->account_type).')</div>'
                    .'<div class="small text-muted">Books: '.e($s->company->name).'</div>';
            })
            ->editColumn('file_name', fn (AccStatement $s) => e($s->file_name))
            ->editColumn('from_date', fn (AccStatement $s) => $s->from_date->format('d-m-Y'))
            ->editColumn('to_date', fn (AccStatement $s) => $s->to_date->format('d-m-Y'))
            ->addColumn('settled_bar', function (AccStatement $s) {
                $worth = max(1, $s->lines_total - $s->lines_skipped);
                $percent = (int) round($s->lines_settled / $worth * 100);

                return '<div class="progress" style="height:.5rem" role="progressbar" aria-label="'.$s->lines_settled.' of '.$worth.' lines settled" aria-valuenow="'.$percent.'" aria-valuemin="0" aria-valuemax="100">'
                    .'<div class="progress-bar bg-success" style="width:'.$percent.'%"></div></div>'
                    .'<div class="small text-nowrap">'.$s->lines_settled.' of '.$worth.'</div>';
            })
            ->addColumn('pending', fn (AccStatement $s) => $s->isDiscarded() ? 0 : $s->linesPending())
            ->addColumn('stage_badge', function (AccStatement $s) {
                $stage = AccStatement::stageOf($s->status, $s->lines_settled, (int) $s->lines_checked > 0);
                [$icon, $class] = match ($stage) {
                    AccStatement::STAGE_DRAFT        => ['fa-pen', 'bg-secondary-subtle text-secondary-emphasis'],
                    AccStatement::STAGE_CHECKED      => ['fa-clipboard-check', 'bg-info-subtle text-info-emphasis'],
                    AccStatement::STAGE_PART_SETTLED => ['fa-circle-half-stroke', 'bg-warning-subtle text-warning-emphasis'],
                    AccStatement::STATUS_SETTLED     => ['fa-circle-check', 'bg-success-subtle text-success-emphasis'],
                    default                          => ['fa-trash', 'bg-danger-subtle text-danger-emphasis'],
                };
                $title = $s->isSettled() && $s->settled_at ? ' title="Settled on '.$s->settled_at->format('d-m-Y').'"' : '';

                return '<span class="badge border '.$class.'"'.$title.'><i class="fa '.$icon.' me-1" aria-hidden="true"></i>'
                    .($s->isSettled() ? '✓ ' : '').e(AccStatement::STAGE_LABELS[$stage]).'</span>';
            })
            ->addColumn('uploaded', fn (AccStatement $s) => e($s->creator_name ?? 'Not recorded').'<div class="small text-muted">'.$s->created_at->format('d-m-Y').'</div>')
            ->addColumn('action', function (AccStatement $s) use ($canUpload) {
                $html = '<a href="'.route('admin.accounting.statement-uploads.show', $s).'" class="btn btn-sm btn-outline-primary me-1">'
                    .'<i class="fa fa-'.($s->isOpen() ? 'folder-open' : 'eye').' me-1" aria-hidden="true"></i>'.($s->isOpen() ? 'Open' : 'View').'</a>';
                $locked = $s->lines_settled > 0 || (int) $s->settlements_posted > 0;

                if ($locked && ! $s->isDiscarded()) {
                    $html .= '<span class="small text-muted d-block mt-1"><i class="fa fa-lock me-1" aria-hidden="true"></i>Cannot be deleted: '.$s->lines_settled.' lines settled</span>';
                } elseif ($canUpload && $s->isOpen()) {
                    $html .= '<button type="button" class="btn btn-sm btn-outline-danger btn-discard" data-url="'.route('admin.accounting.statement-uploads.discard', $s).'"'
                        .' data-number="'.e($s->number()).'"><i class="fa fa-trash me-1" aria-hidden="true"></i>Discard</button>';
                }

                return $html;
            })
            ->rawColumns(['number', 'fund_label', 'settled_bar', 'stage_badge', 'uploaded', 'action'])
            ->make(true);
    }

    /**
     * @param  Builder<AccStatement>  $query
     * @return Builder<AccStatement>
     */
    private function whereStage($query, string $stage)
    {
        $hasChecked = fn ($q, bool $exists) => $q->whereRaw(($exists ? '' : 'not ').'exists (select 1 from acc_statement_lines as k where k.statement_id = acc_statements.id and k.status = ?)', [AccStatementLine::STATUS_CHECKED]);

        return match ($stage) {
            AccStatement::STATUS_DISCARDED   => $query->where('acc_statements.status', AccStatement::STATUS_DISCARDED),
            AccStatement::STATUS_SETTLED     => $query->where('acc_statements.status', AccStatement::STATUS_SETTLED),
            AccStatement::STAGE_CHECKED      => $hasChecked($query->where('acc_statements.status', AccStatement::STATUS_OPEN), true),
            AccStatement::STAGE_PART_SETTLED => $hasChecked($query->where('acc_statements.status', AccStatement::STATUS_OPEN)->where('acc_statements.lines_settled', '>', 0), false),
            default                          => $hasChecked($query->where('acc_statements.status', AccStatement::STATUS_OPEN)->where('acc_statements.lines_settled', 0), false),
        };
    }
}
