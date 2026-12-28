<?php

namespace App\Http\Controllers\NasFreights;

use App\Http\Controllers\Controller;
use App\Http\Controllers\NasFreights\Concerns\TotalsListColumns;
use App\Http\Requests\NasFreights\TransportMoneyReceipt\CreateTransportMoneyReceiptRequest;
use App\Http\Requests\NasFreights\TransportMoneyReceipt\DestroyTransportMoneyReceiptRequest;
use App\Http\Requests\NasFreights\TransportMoneyReceipt\EditTransportMoneyReceiptRequest;
use App\Http\Requests\NasFreights\TransportMoneyReceipt\IndexTransportMoneyReceiptRequest;
use App\Http\Requests\NasFreights\TransportMoneyReceipt\LookupTransportMoneyReceiptRequest;
use App\Http\Requests\NasFreights\TransportMoneyReceipt\PrintTransportMoneyReceiptRequest;
use App\Http\Requests\NasFreights\TransportMoneyReceipt\ShowTransportMoneyReceiptRequest;
use App\Http\Requests\NasFreights\TransportMoneyReceipt\StoreTransportMoneyReceiptRequest;
use App\Http\Requests\NasFreights\TransportMoneyReceipt\UpdateTransportMoneyReceiptRequest;
use App\Models\Company;
use App\Models\NasFreights\NasFreightsTransportMoneyReceipt as Receipt;
use App\Models\User;
use App\Services\NasFreights\TransportMoneyReceiptService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

/**
 * Money receipts of transport customer bills (context/plans/069).
 */
class TransportMoneyReceiptController extends Controller
{
    use TotalsListColumns;

    public function __construct(private TransportMoneyReceiptService $receipts) {}

    public function index(IndexTransportMoneyReceiptRequest $request)
    {
        if (! $request->ajax()) {
            return view('nas-freights.transport-money-receipts.index');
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
            ->withQuery('totals', fn (Builder $filtered) => $this->listTotals($filtered, ['total_amount' => 'total_amount']))
            ->make(true);
    }

    public function create(CreateTransportMoneyReceiptRequest $request)
    {
        return view('nas-freights.transport-money-receipts.create', $this->receipts->formData(null, $request->integer('bill_id') ?: null));
    }

    public function store(StoreTransportMoneyReceiptRequest $request)
    {
        $receipt = $this->receipts->save($request->validated(), $this->branchId());

        return redirect()->route('nas-freights.transport-money-receipts.index')->with('success', "Money receipt {$receipt->receipt_no} created successfully.");
    }

    public function edit(EditTransportMoneyReceiptRequest $request, Receipt $transportReceipt)
    {
        $this->guardBranch($transportReceipt);

        return view('nas-freights.transport-money-receipts.create', $this->receipts->formData($transportReceipt));
    }

    public function update(UpdateTransportMoneyReceiptRequest $request, Receipt $transportReceipt)
    {
        $this->guardBranch($transportReceipt);
        $this->receipts->save($request->validated(), $this->branchId(), $transportReceipt);

        return redirect()->route('nas-freights.transport-money-receipts.index')->with('success', 'Money receipt updated successfully.');
    }

    public function destroy(DestroyTransportMoneyReceiptRequest $request, Receipt $transportReceipt): JsonResponse
    {
        $this->guardBranch($transportReceipt);

        try {
            $this->receipts->delete($transportReceipt);
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->validator->errors()->first()], 422);
        }

        return response()->json(['message' => 'Money receipt deleted.']);
    }

    public function show(ShowTransportMoneyReceiptRequest $request, Receipt $transportReceipt)
    {
        $this->guardBranch($transportReceipt);

        return view('nas-freights.transport-money-receipts.show', $this->receipts->documentData($transportReceipt) + [
            'canEdit' => (bool) $request->user()->hasPermission('freight.money-receipt.edit'),
        ]);
    }

    public function printView(PrintTransportMoneyReceiptRequest $request, Receipt $transportReceipt)
    {
        $this->guardBranch($transportReceipt);

        return view('nas-freights.transport-money-receipts.print', $this->receipts->documentData($transportReceipt) + [
            'company' => Company::where('slug', 'nas-freights')->first(),
        ]);
    }

    public function searchParties(LookupTransportMoneyReceiptRequest $request): JsonResponse
    {
        return response()->json(['results' => $this->receipts->searchParties((string) $request->input('q', ''))]);
    }

    public function partyBills(LookupTransportMoneyReceiptRequest $request): JsonResponse
    {
        $partyId = $request->integer('party_id');
        $bills = $partyId
            ? $this->receipts->partyBills($this->branchId(), $partyId, $request->integer('receipt_id') ?: null)
            : [];

        return response()->json(['bills' => $bills]);
    }

    public function partyAdvance(LookupTransportMoneyReceiptRequest $request): JsonResponse
    {
        $partyId = $request->integer('party_id');
        $balance = $partyId
            ? $this->receipts->advanceBalance($this->branchId(), $partyId, $request->integer('receipt_id') ?: null)
            : 0;

        return response()->json(['balance' => $balance]);
    }

    public function partyBookings(LookupTransportMoneyReceiptRequest $request): JsonResponse
    {
        return response()->json($this->receipts->partyBookings(
            $this->branchId(), $request->integer('party_id'), trim((string) $request->input('q')), max(1, $request->integer('page', 1)),
        ));
    }

    private function actionButtons(Receipt $receipt, User $user): string
    {
        $name = e($receipt->receipt_no);
        $link = fn (string $route, string $style, string $icon, string $title, string $extra = '') => '<a href="'.route('nas-freights.transport-money-receipts.'.$route, $receipt->id)
            .'" class="btn btn-sm btn-outline-'.$style.' py-0 px-1" title="'.$title.'" aria-label="'.$title.' receipt '.$name.'"'.$extra.'><i class="fa fa-'.$icon.'" aria-hidden="true"></i></a> ';
        $html = '';

        if ($user->hasPermission('freight.money-receipt.view')) {
            $html .= $link('show', 'info', 'eye', 'View');
        }
        if ($user->hasPermission('freight.money-receipt.print')) {
            $html .= $link('print', 'dark', 'print', 'Print', ' target="_blank" rel="noopener"');
        }
        if ($user->hasPermission('freight.money-receipt.edit')) {
            $html .= $link('edit', 'primary', 'edit', 'Edit');
        }
        if ($user->hasPermission('freight.money-receipt.delete')) {
            $html .= '<button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 btn-delete" data-url="'.route('nas-freights.transport-money-receipts.destroy', $receipt->id)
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
