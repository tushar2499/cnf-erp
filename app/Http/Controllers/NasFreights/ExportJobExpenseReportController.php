<?php

namespace App\Http\Controllers\NasFreights;

use App\Http\Controllers\Controller;
use App\Http\Requests\NasFreights\Report\ExportJobExpenseRequest;
use App\Models\Company;
use App\Models\NasFreights\NasFreightsFreightExportBooking;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class ExportJobExpenseReportController extends Controller
{
    private const VIEW = 'nas_freights_export_job_expense_view';

    /**
     * Table column name => [column on the view, heading].
     */
    private const SEARCH_COLUMNS = [
        'branch_name'       => ['branch_name', 'Branch'],
        'job_no'            => ['job_no', 'Job No'],
        'party_name'        => ['party_name', 'Party Name'],
        'expense_date'      => ['expense_date', 'Expense Date'],
        'expense_by'        => ['expense_by', 'Expense By'],
        'expense_category'  => ['expense_category', 'Expense Category'],
        'expense_head'      => ['expense_head', 'Expense Head'],
        'receiptable_badge' => ['receiptable', 'Receiptable'],
        'expense_amount'    => ['expense_amount', 'Amount'],
    ];

    public function index(ExportJobExpenseRequest $request)
    {
        if ($request->ajax()) {
            return $this->dataTable($request);
        }

        return view('nas-freights.reports.export-job-expense', [
            'hasFilters' => $this->hasFilters($request),
        ]);
    }

    public function print(ExportJobExpenseRequest $request)
    {
        $rows = $this->applySearch($this->filteredQuery($request), $request)
            ->orderBy('job_no')
            ->orderBy('expense_date')
            ->orderBy('id')
            ->get();

        $searches = collect($this->searches($request))
            ->mapWithKeys(fn (string $keyword, string $name) => [self::SEARCH_COLUMNS[$name][1] => $keyword])
            ->when($request->filled('search.value'), fn ($all) => $all->put('Search', $request->input('search.value')));

        return view('nas-freights.reports.export-job-expense-print', [
            'rows'         => $rows,
            'searches'     => $searches,
            'totalExpense' => $rows->sum('expense_amount'),
            'totalJobs'    => $rows->pluck('job_id')->unique()->count(),
            'company'      => Company::where('slug', 'nas-freights')->first(),
        ]);
    }

    public function searchJobs(ExportJobExpenseRequest $request)
    {
        $like = $this->like((string) $request->input('q', ''));

        $numbers = NasFreightsFreightExportBooking::where('branch_id', session('nas_freights_branch_id'))
            ->where(fn ($query) => $query->where('export_booking_no', 'like', $like)
                ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', $like)))
            ->latest('id')
            ->limit(20)
            ->pluck('export_booking_no');

        return response()->json($numbers->map(fn (string $number) => ['id' => $number, 'text' => $number]));
    }

    private function dataTable(ExportJobExpenseRequest $request)
    {
        $base = $this->filteredQuery($request);

        $totals = $this->applySearch(clone $base, $request)
            ->selectRaw('SUM(expense_amount) as amount, COUNT(*) as line_count, COUNT(DISTINCT job_id) as job_count')
            ->first();

        $table = DataTables::query($base)
            ->addIndexColumn()
            ->editColumn('branch_name', fn (object $row) => $row->branch_name ?? '—')
            ->editColumn('job_no', fn (object $row) => $row->job_no ?? '—')
            ->editColumn('party_name', fn (object $row) => $row->party_name ?? '—')
            ->editColumn('expense_date', fn (object $row) => $row->expense_date ? Carbon::parse($row->expense_date)->format('d M Y') : '—')
            ->editColumn('expense_by', fn (object $row) => $row->expense_by ?? '—')
            ->editColumn('expense_category', fn (object $row) => $row->expense_category ?? '—')
            ->editColumn('expense_head', fn (object $row) => $row->expense_head ?? '—')
            ->addColumn('receiptable_badge', fn (object $row) => $row->receiptable === 'Yes'
                ? '<span class="badge-yes">Yes</span>'
                : '<span class="badge-no">No</span>')
            ->editColumn('expense_amount', fn (object $row) => number_format((float) $row->expense_amount, 2))
            ->rawColumns(['receiptable_badge'])
            ->filter(fn (Builder $query) => $this->applySearch($query, $request))
            ->orderColumn('receiptable_badge', 'receiptable $1')
            // Lines often share a job and a date: the id keeps them in place from page to page.
            ->orderColumn('expense_date', 'expense_date $1, id $1')
            ->with([
                'total_expense' => number_format((float) $totals->amount, 2),
                'total_rows'    => (int) $totals->line_count,
                'total_jobs'    => (int) $totals->job_count,
            ]);

        // applySearch() is the only search rule: this stops DataTables adding its own per column.
        foreach (array_keys(self::SEARCH_COLUMNS) as $name) {
            $table->filterColumn($name, fn () => null);
        }

        return $table->make(true);
    }

    /**
     * The rows of the active branch within the top filters. No filter gives no rows.
     */
    private function filteredQuery(ExportJobExpenseRequest $request): Builder
    {
        return DB::table(self::VIEW)
            ->where('branch_id', session('nas_freights_branch_id'))
            ->when(! $this->hasFilters($request), fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->when($request->filled('from_date'), fn (Builder $query) => $query->whereDate('expense_date', '>=', $request->from_date))
            ->when($request->filled('to_date'), fn (Builder $query) => $query->whereDate('expense_date', '<=', $request->to_date))
            ->when($request->filled('job_no'), fn (Builder $query) => $query->where('job_no', 'like', '%'.$request->job_no.'%'));
    }

    private function hasFilters(Request $request): bool
    {
        return $request->anyFilled(['from_date', 'to_date', 'job_no']);
    }

    /**
     * The search box and the column searches. The table, its totals and the print all use this.
     */
    private function applySearch(Builder $query, Request $request): Builder
    {
        $everywhere = trim((string) $request->input('search.value'));

        if ($everywhere !== '') {
            $dates = $this->matchingDates(clone $query, $everywhere);

            $query->where(function (Builder $any) use ($everywhere, $dates) {
                foreach (self::SEARCH_COLUMNS as [$column]) {
                    $column === 'expense_date'
                        ? $any->orWhereIn($column, $dates)
                        : $any->orWhere($column, 'like', $this->like($everywhere));
                }
            });
        }

        foreach ($this->searches($request) as $name => $keyword) {
            [$column] = self::SEARCH_COLUMNS[$name];

            $column === 'expense_date'
                ? $query->whereIn($column, $this->matchingDates(clone $query, $keyword))
                : $query->where($column, 'like', $this->like($keyword));
        }

        return $query;
    }

    /**
     * @return array<string, string> table column name => what was typed under its heading
     */
    private function searches(Request $request): array
    {
        return collect((array) $request->input('columns', []))
            ->mapWithKeys(fn (array $column) => [$column['name'] ?? $column['data'] ?? '' => trim((string) ($column['search']['value'] ?? ''))])
            ->filter(fn (string $keyword, string $name) => $keyword !== '' && isset(self::SEARCH_COLUMNS[$name]))
            ->all();
    }

    /**
     * The expense dates the keyword finds, as the table shows them ("25 Nov 2026") or as saved.
     *
     * @return array<int, string>
     */
    private function matchingDates(Builder $query, string $keyword): array
    {
        return $query->distinct()->pluck('expense_date')
            ->filter(fn (?string $date) => $date !== null
                && (str_contains($date, $keyword) || Str::contains(Carbon::parse($date)->format('d M Y'), $keyword, ignoreCase: true)))
            ->values()
            ->all();
    }

    /** Any run of spaces matches: saved names can hold double spaces the screen hides. */
    private function like(string $keyword): string
    {
        return '%'.preg_replace('/\s+/', '%', trim($keyword)).'%';
    }
}
