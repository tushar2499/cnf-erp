<?php

namespace App\Http\Controllers\NasFreights;

use App\Http\Controllers\Controller;
use App\Http\Controllers\NasFreights\Concerns\TotalsListColumns;
use App\Http\Requests\NasFreights\SupplierPayment\CreateSupplierPaymentRequest;
use App\Http\Requests\NasFreights\SupplierPayment\DestroySupplierPaymentRequest;
use App\Http\Requests\NasFreights\SupplierPayment\EditSupplierPaymentRequest;
use App\Http\Requests\NasFreights\SupplierPayment\IndexSupplierPaymentRequest;
use App\Http\Requests\NasFreights\SupplierPayment\LookupSupplierPaymentRequest;
use App\Http\Requests\NasFreights\SupplierPayment\PrintSupplierPaymentRequest;
use App\Http\Requests\NasFreights\SupplierPayment\ShowSupplierPaymentRequest;
use App\Http\Requests\NasFreights\SupplierPayment\StoreSupplierPaymentRequest;
use App\Http\Requests\NasFreights\SupplierPayment\UpdateSupplierPaymentRequest;
use App\Models\Company;
use App\Models\NasFreights\NasFreightsSupplierPayment as Payment;
use App\Models\User;
use App\Services\NasFreights\SupplierPaymentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

/**
 * Payments of transport supplier bills (context/plans/083).
 */
class SupplierPaymentController extends Controller
{
    use TotalsListColumns;

    public function __construct(private SupplierPaymentService $payments) {}

    public function index(IndexSupplierPaymentRequest $request)
    {
        if (! $request->ajax()) {
            return view('nas-freights.supplier-payments.index');
        }

        $query = $this->payments->listQuery($this->branchId(), $request->input('payment_for'), $request->input('from_date'), $request->input('to_date'))
            // Newest first, until a column header is clicked.
            ->when(! $request->filled('order'), fn ($q) => $q->orderByDesc('id'));

        return DataTables::of($query)
            ->addIndexColumn()
            ->editColumn('payment_date', fn (Payment $p) => $p->payment_date?->format('d M Y') ?? '—')
            ->editColumn('supplier_mr_date', fn (Payment $p) => $p->supplier_mr_date?->format('d M Y') ?? '—')
            ->editColumn('amount_paid', fn (Payment $p) => number_format((float) $p->amount_paid, 2))
            ->addColumn('reference', fn (Payment $p) => $this->payments->referenceLabel($p))
            ->filterColumn('reference', fn ($q, string $keyword) => $this->payments->filterByReference($q, $keyword))
            ->addColumn('pay_types', fn (Payment $p) => $p->items->pluck('payment_type')->unique()->implode(', ') ?: '—')
            ->filterColumn('pay_types', fn ($q, string $keyword) => $q->whereHas('items', fn ($item) => $item->where('payment_type', 'like', "%{$keyword}%")))
            ->addColumn('type_badge', fn (Payment $p) => '<span class="badge '.($p->payment_for === Payment::TYPE_ADVANCE ? 'bg-info text-dark' : 'bg-success').'">'.e($p->payment_for).'</span>')
            ->addColumn('action', fn (Payment $p) => $this->actionButtons($p, $request->user()))
            ->removeColumn('items', 'allocations')
            ->rawColumns(['action', 'type_badge'])
            ->withQuery('totals', fn (Builder $filtered) => $this->listTotals($filtered, ['amount_paid' => 'amount_paid']))
            ->make(true);
    }

    public function create(CreateSupplierPaymentRequest $request)
    {
        return view('nas-freights.supplier-payments.create', $this->payments->formData(null, $request->integer('bill_id') ?: null));
    }

    public function store(StoreSupplierPaymentRequest $request)
    {
        $payment = $this->payments->save($request->validated(), $this->branchId());

        return redirect()->route('nas-freights.supplier-payments.index')->with('success', "Supplier payment {$payment->payment_no} created successfully.");
    }

    public function edit(EditSupplierPaymentRequest $request, Payment $supplierPayment)
    {
        $this->guardBranch($supplierPayment);

        return view('nas-freights.supplier-payments.create', $this->payments->formData($supplierPayment));
    }

    public function update(UpdateSupplierPaymentRequest $request, Payment $supplierPayment)
    {
        $this->guardBranch($supplierPayment);
        $this->payments->save($request->validated(), $this->branchId(), $supplierPayment);

        return redirect()->route('nas-freights.supplier-payments.index')->with('success', 'Supplier payment updated successfully.');
    }

    public function destroy(DestroySupplierPaymentRequest $request, Payment $supplierPayment): JsonResponse
    {
        $this->guardBranch($supplierPayment);

        try {
            $this->payments->delete($supplierPayment);
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->validator->errors()->first()], 422);
        }

        return response()->json(['message' => 'Supplier payment deleted.']);
    }

    public function show(ShowSupplierPaymentRequest $request, Payment $supplierPayment)
    {
        $this->guardBranch($supplierPayment);

        return view('nas-freights.supplier-payments.show', $this->payments->documentData($supplierPayment) + [
            'canEdit' => (bool) $request->user()->hasPermission('freight.supplier-payment.edit'),
        ]);
    }

    public function printView(PrintSupplierPaymentRequest $request, Payment $supplierPayment)
    {
        $this->guardBranch($supplierPayment);

        return view('nas-freights.supplier-payments.print', $this->payments->documentData($supplierPayment) + [
            'company' => Company::where('slug', 'nas-freights')->first(),
        ]);
    }

    public function searchParties(LookupSupplierPaymentRequest $request): JsonResponse
    {
        return response()->json(['results' => $this->payments->searchParties($this->branchId(), (string) $request->input('q', ''))]);
    }

    public function partyBills(LookupSupplierPaymentRequest $request): JsonResponse
    {
        $partyId = $request->integer('party_id');
        $bills = $partyId
            ? $this->payments->partyBills($this->branchId(), $partyId, $request->integer('payment_id') ?: null)
            : [];

        return response()->json(['bills' => $bills]);
    }

    public function partyAdvance(LookupSupplierPaymentRequest $request): JsonResponse
    {
        $partyId = $request->integer('party_id');
        $balance = $partyId
            ? $this->payments->advanceBalance($this->branchId(), $partyId, $request->integer('payment_id') ?: null)
            : 0;

        return response()->json(['balance' => $balance]);
    }

    public function partyBookings(LookupSupplierPaymentRequest $request): JsonResponse
    {
        return response()->json($this->payments->partyBookings(
            $this->branchId(), $request->integer('party_id'), trim((string) $request->input('q')), max(1, $request->integer('page', 1)),
        ));
    }

    private function actionButtons(Payment $payment, User $user): string
    {
        $name = e($payment->payment_no);
        $link = fn (string $route, string $style, string $icon, string $title, string $extra = '') => '<a href="'.route('nas-freights.supplier-payments.'.$route, $payment->id)
            .'" class="btn btn-sm btn-outline-'.$style.' py-0 px-1" title="'.$title.'" aria-label="'.$title.' payment '.$name.'"'.$extra.'><i class="fa fa-'.$icon.'" aria-hidden="true"></i></a> ';
        $html = '';

        if ($user->hasPermission('freight.supplier-payment.view')) {
            $html .= $link('show', 'info', 'eye', 'View');
        }
        if ($user->hasPermission('freight.supplier-payment.print')) {
            $html .= $link('print', 'dark', 'print', 'Print', ' target="_blank" rel="noopener"');
        }
        if ($user->hasPermission('freight.supplier-payment.edit')) {
            $html .= $link('edit', 'primary', 'edit', 'Edit');
        }
        if ($user->hasPermission('freight.supplier-payment.delete')) {
            $html .= '<button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 btn-delete" data-url="'.route('nas-freights.supplier-payments.destroy', $payment->id)
                .'" data-name="'.$name.'" title="Delete" aria-label="Delete payment '.$name.'"><i class="fa fa-trash" aria-hidden="true"></i></button>';
        }

        return $html;
    }

    private function branchId(): int
    {
        return (int) session('nas_freights_branch_id');
    }

    private function guardBranch(Payment $payment): void
    {
        abort_unless((int) $payment->branch_id === $this->branchId(), 404);
    }
}
