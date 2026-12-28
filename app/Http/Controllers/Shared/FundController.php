<?php

namespace App\Http\Controllers\Shared;

use App\Http\Controllers\Controller;
use App\Http\Requests\Shared\Fund\DestroyFundRequest;
use App\Http\Requests\Shared\Fund\IndexFundRequest;
use App\Http\Requests\Shared\Fund\SaveFundRequest;
use App\Models\Accounting\AccFund;
use App\Models\Company;
use App\Services\ActivityLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

/**
 * The fund account screen of a company panel. A child only names its company in COMPANY_SLUG; all funds live
 * in acc_funds, so every query here is limited to that company.
 */
abstract class FundController extends Controller
{
    public const COMPANY_SLUG = '';

    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexFundRequest $request)
    {
        $panel = AccFund::PANELS[static::COMPANY_SLUG];

        if (! $request->ajax()) {
            return view('shared.funds.index', ['panel' => $panel, 'types' => AccFund::TYPES]);
        }

        $query = AccFund::forSlug(static::COMPANY_SLUG)
            ->when($request->validated('fund_type'), fn ($q, $type) => $q->where('fund_type', $type))
            ->when($request->validated('status') !== null, fn ($q) => $q->where('is_active', $request->validated('status') === 'active'))
            ->orderBy('fund_type')->orderBy('bank_name')->orderBy('account_name');

        $user = $request->user();
        $canEdit = ! $panel['permission'] || $user->hasPermission($panel['permission'].'.edit');
        $canDelete = ! $panel['permission'] || $user->hasPermission($panel['permission'].'.delete');

        return DataTables::of($query)
            ->addIndexColumn()
            ->addColumn('bank', fn (AccFund $fund) => implode(', ', array_filter([$fund->bank_name, $fund->branch_name])))
            ->filterColumn('bank', fn ($q, $keyword) => $q->where(fn ($w) => $w->where('bank_name', 'like', "%{$keyword}%")->orWhere('branch_name', 'like', "%{$keyword}%")))
            ->addColumn('status_badge', fn (AccFund $fund) => $fund->is_active
                ? '<span class="badge bg-success">Active</span>'
                : '<span class="badge bg-secondary">Inactive</span>')
            ->addColumn('action', fn (AccFund $fund) => $this->actions($fund, $panel, $canEdit, $canDelete))
            ->rawColumns(['status_badge', 'action'])
            ->make(true);
    }

    public function store(SaveFundRequest $request): JsonResponse
    {
        $fund = AccFund::create($request->fundData() + [
            'company_id' => Company::where('slug', static::COMPANY_SLUG)->firstOrFail()->id,
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        $this->log('CREATE', $fund, ['attributes' => $this->activityLogService->values($fund)]);

        return response()->json(['message' => $this->noun().' created.']);
    }

    public function update(SaveFundRequest $request, AccFund $fund): JsonResponse
    {
        $original = $fund->getRawOriginal();

        $fund->update($request->fundData() + ['updated_by' => auth()->id()]);

        $this->log('UPDATE', $fund, $this->activityLogService->changes($fund, $original));

        return response()->json(['message' => $this->noun().' updated.']);
    }

    public function destroy(DestroyFundRequest $request, AccFund $fund): JsonResponse
    {
        if ($fund->isUsed()) {
            return response()->json(['message' => 'This account is in use. Make it inactive instead.'], 422);
        }

        DB::transaction(function () use ($fund) {
            $this->log('DELETE', $fund, ['old' => $this->activityLogService->values($fund)]);

            $fund->delete();
        });

        return response()->json(['message' => $this->noun().' deleted.']);
    }

    /**
     * How the activity log names a fund. Each panel keeps the wording it had before the tables became one.
     */
    protected function label(AccFund $fund): string
    {
        return trim($fund->bank_name.' '.$fund->account_no);
    }

    private function noun(): string
    {
        return AccFund::PANELS[static::COMPANY_SLUG]['noun'];
    }

    /**
     * @param  'CREATE'|'UPDATE'|'DELETE'  $action
     * @param  array<string, mixed>  $properties
     */
    private function log(string $action, AccFund $fund, array $properties): void
    {
        $panel = AccFund::PANELS[static::COMPANY_SLUG];
        $event = constant($panel['events'].'::'.$action);

        $this->activityLogService->log(
            logName: $panel['log'],
            description: $event->value.': '.$this->label($fund),
            subject: $fund,
            additionalProperties: $properties,
            event: $event->name,
        );
    }

    /**
     * @param  array<string, mixed>  $panel
     */
    private function actions(AccFund $fund, array $panel, bool $canEdit, bool $canDelete): string
    {
        $html = '';

        if ($canEdit) {
            $values = $fund->only(['id', 'fund_type', 'account_name', 'account_no', 'account_category', 'bank_name', 'branch_name', 'bank_address', 'routing_number', 'swift_code'])
                + ['is_active' => (int) $fund->is_active];
            $html .= '<button type="button" class="btn btn-sm btn-outline-primary btn-edit" title="Edit" aria-label="Edit" data-fund="'.e(json_encode($values)).'">'
                .'<i class="fa fa-edit" aria-hidden="true"></i></button> ';
        }

        if ($canDelete) {
            $html .= '<button type="button" class="btn btn-sm btn-outline-danger btn-delete" title="Delete" aria-label="Delete"'
                .' data-url="'.route($panel['route'].'.destroy', $fund->id).'" data-name="'.e(trim($fund->account_name.' '.$fund->account_no)).'">'
                .'<i class="fa fa-trash" aria-hidden="true"></i></button>';
        }

        return $html;
    }
}
