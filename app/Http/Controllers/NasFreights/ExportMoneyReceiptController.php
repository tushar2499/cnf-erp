<?php

namespace App\Http\Controllers\NasFreights;

use App\Http\Controllers\Controller;
use App\Http\Controllers\NasFreights\Concerns\TotalsListColumns;
use App\Http\Requests\NasFreights\ExportMoneyReceipt\CreateExportMoneyReceiptRequest;
use App\Http\Requests\NasFreights\ExportMoneyReceipt\DestroyExportMoneyReceiptRequest;
use App\Http\Requests\NasFreights\ExportMoneyReceipt\EditExportMoneyReceiptRequest;
use App\Http\Requests\NasFreights\ExportMoneyReceipt\IndexExportMoneyReceiptRequest;
use App\Http\Requests\NasFreights\ExportMoneyReceipt\LookupExportMoneyReceiptRequest;
use App\Http\Requests\NasFreights\ExportMoneyReceipt\PrintExportMoneyReceiptRequest;
use App\Http\Requests\NasFreights\ExportMoneyReceipt\ShowExportMoneyReceiptRequest;
use App\Http\Requests\NasFreights\ExportMoneyReceipt\StoreExportMoneyReceiptRequest;
use App\Http\Requests\NasFreights\ExportMoneyReceipt\UpdateExportMoneyReceiptRequest;
use App\Models\Company;
use App\Models\NasFreights\NasFreightsExportMoneyReceipt as Receipt;
use App\Models\User;
use App\Services\NasFreights\ExportMoneyReceiptService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

/**
 * Money receipts of freight export bills (context/plans/069).
 */
class ExportMoneyReceiptController extends Controller
{
    use TotalsListColumns;

    public function __construct(private ExportMoneyReceiptService $receipts) {}

    public function index(IndexExportMoneyReceiptRequest $request)
    {
        if (! $request->ajax()) {
            return view('nas-freights.export-money-receipts.index');
        }

        $query = $this->receipts->listQuery($this->branchId(), $request->input('receipt_type'), $request->input('from_date'), $request->input('to_date'));

        return DataTables::of($query)
            ->addIndexColumn()
            ->editColumn('receipt_date', fn (Receipt $r) => $r->receipt_date?->format('d M Y') ?? '—')
            ->editColumn('total_amount', fn (Receipt $r) => number_format((float) $r->total_amount, 2))
            ->addColumn('reference', fn (Receipt $r) => $this->receipts->referenceLabel($r))
            ->filterColumn('reference', fn ($q, string $keyword) => $this->receipts->filterByReference($q, $keyword))
            ->addColumn('pay_types', fn (Receipt $r) => $r->items->pluck('payment_type')->unique()->implode(', ') ?: '—')
            ->filterColumn('pay_types', fn ($q, string $keyword) => $q->whereHas('items', fn ($item) => $item->where('payment_type', 'like', "%{$keyword}%")))
            ->addColumn('type_badge', fn (Receipt $r) => '<span class="badge '.($r->receipt_type === Receipt::TYPE_ADVANCE ? 'bg-info text-dark' : 'bg-success').'">'.e($r->receipt_type).'</span>')
            ->addColumn('action', fn (Receipt $r) => $this->actionButtons($r, $request->user()))
            ->removeColumn('items', 'allocations')
            ->rawColumns(['action', 'type_badge'])
            ->withQuery('totals', fn (Builder $filtered) => $this->listCurrencyTotals($filtered, ['total_amount' => 'total_amount']))
            ->make(true);
    }

    public function create(CreateExportMoneyReceiptRequest $request)
    {
        return view('nas-freights.export-money-receipts.create', $this->receipts->formData(null));
    }

    public function store(StoreExportMoneyReceiptRequest $request)
    {
        $receipt = $this->receipts->save($request->validated(), $this->branchId());

        return redirect()->route('nas-freights.export-money-receipts.index')->with('success', "Money receipt {$receipt->receipt_no} created successfully.");
    }

    public function edit(EditExportMoneyReceiptRequest $request, Receipt $exportReceipt)
    {
        $this->guardBranch($exportReceipt);

        return view('nas-freights.export-money-receipts.create', $this->receipts->formData($exportReceipt));
    }

    public function update(UpdateExportMoneyReceiptRequest $request, Receipt $exportReceipt)
    {
        $this->guardBranch($exportReceipt);
        $this->receipts->save($request->validated(), $this->branchId(), $exportReceipt);

        return redirect()->route('nas-freights.export-money-receipts.index')->with('success', 'Money receipt updated successfully.');
    }

    public function destroy(DestroyExportMoneyReceiptRequest $request, Receipt $exportReceipt): JsonResponse
    {
        $this->guardBranch($exportReceipt);

        try {
            $this->receipts->delete($exportReceipt);
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->validator->errors()->first()], 422);
        }

        return response()->json(['message' => 'Money receipt deleted.']);
    }

    public function show(ShowExportMoneyReceiptRequest $request, Receipt $exportReceipt)
    {
        $this->guardBranch($exportReceipt);

        return view('nas-freights.export-money-receipts.show', $this->receipts->documentData($exportReceipt) + [
            'canEdit' => (bool) $request->user()->hasPermission('freight.export-money-receipt.edit'),
        ]);
    }

    public function printView(PrintExportMoneyReceiptRequest $request, Receipt $exportReceipt)
    {
        $this->guardBranch($exportReceipt);

        return view('nas-freights.export-money-receipts.print', $this->receipts->documentData($exportReceipt) + [
            'company' => Company::where('slug', 'nas-freights')->first(),
        ]);
    }

    public function searchParties(LookupExportMoneyReceiptRequest $request): JsonResponse
    {
        return response()->json(['results' => $this->receipts->searchParties((string) $request->input('party_type'), (string) $request->input('q', ''))]);
    }

    public function partyBills(LookupExportMoneyReceiptRequest $request): JsonResponse
    {
        $partyId = $request->integer('party_id');
        $bills = $partyId
            ? $this->receipts->partyBills($this->branchId(), (string) $request->input('party_type'), $partyId, (string) $request->input('currency'), $request->integer('receipt_id') ?: null)
            : [];

        return response()->json(['bills' => $bills]);
    }

    public function partyAdvance(LookupExportMoneyReceiptRequest $request): JsonResponse
    {
        $partyId = $request->integer('party_id');
        $balance = $partyId
            ? $this->receipts->advanceBalance($this->branchId(), (string) $request->input('party_type'), $partyId, (string) $request->input('currency'), $request->integer('receipt_id') ?: null)
            : 0;

        return response()->json(['balance' => $balance]);
    }

    public function partyBookings(LookupExportMoneyReceiptRequest $request): JsonResponse
    {
        return response()->json($this->receipts->partyBookings(
            $this->branchId(), (string) $request->input('party_type'), $request->integer('party_id'), trim((string) $request->input('q')), max(1, $request->integer('page', 1)),
        ));
    }

    private function actionButtons(Receipt $receipt, User $user): string
    {
        $name = e($receipt->receipt_no);
        $link = fn (string $route, string $style, string $icon, string $title, string $extra = '') => '<a href="'.route('nas-freights.export-money-receipts.'.$route, $receipt->id)
            .'" class="btn btn-sm btn-outline-'.$style.' py-0 px-1" title="'.$title.'" aria-label="'.$title.' receipt '.$name.'"'.$extra.'><i class="fa fa-'.$icon.'" aria-hidden="true"></i></a> ';
        $html = '';

        if ($user->hasPermission('freight.export-money-receipt.view')) {
            $html .= $link('show', 'info', 'eye', 'View');
        }
        if ($user->hasPermission('freight.export-money-receipt.print')) {
            $html .= $link('print', 'dark', 'print', 'Print', ' target="_blank" rel="noopener"');
        }
        if ($user->hasPermission('freight.export-money-receipt.edit')) {
            $html .= $link('edit', 'primary', 'edit', 'Edit');
        }
        if ($user->hasPermission('freight.export-money-receipt.delete')) {
            $html .= '<button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 btn-delete" data-url="'.route('nas-freights.export-money-receipts.destroy', $receipt->id)
                .'" data-name="'.$name.'" title="Delete" aria-label="Delete receipt '.$name.'"><i class="fa fa-trash" aria-hidden="true"></i></button>';
        }

        return $html;
    }

    private function branchId(): int
    {
        return (int) session('nas_freights_branch_id');
    }

    private function guardBranch(Receipt $receipt): void
    {
        abort_unless((int) $receipt->branch_id === $this->branchId(), 404);
    }
}
