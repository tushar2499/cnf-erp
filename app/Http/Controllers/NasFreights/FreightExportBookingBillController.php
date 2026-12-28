<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\BillActivityEnum;
use App\Helpers\CollectionCell;
use App\Http\Controllers\Controller;
use App\Http\Controllers\NasFreights\Concerns\SearchesListColumns;
use App\Http\Controllers\NasFreights\Concerns\TotalsListColumns;
use App\Http\Requests\NasFreights\FreightExportBookingBill\CreateFreightExportBookingBillRequest;
use App\Http\Requests\NasFreights\FreightExportBookingBill\DestroyFreightExportBookingBillRequest;
use App\Http\Requests\NasFreights\FreightExportBookingBill\EditFreightExportBookingBillRequest;
use App\Http\Requests\NasFreights\FreightExportBookingBill\IndexFreightExportBookingBillRequest;
use App\Http\Requests\NasFreights\FreightExportBookingBill\PrintFreightExportBookingBillRequest;
use App\Http\Requests\NasFreights\FreightExportBookingBill\ShowFreightExportBookingBillRequest;
use App\Http\Requests\NasFreights\FreightExportBookingBill\StoreFreightExportBookingBillRequest;
use App\Http\Requests\NasFreights\FreightExportBookingBill\UpdateFreightExportBookingBillRequest;
use App\Models\Accounting\AccFund;
use App\Models\NasFreights\NasFreightsBillItemDescription;
use App\Models\NasFreights\NasFreightsFreightExportBooking;
use App\Models\NasFreights\NasFreightsFreightExportBookingBill;
use App\Models\NasFreights\NasFreightsFreightExportBookingBillItem;
use App\Services\ActivityLogService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

class FreightExportBookingBillController extends Controller
{
    use SearchesListColumns;
    use TotalsListColumns;

    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexFreightExportBookingBillRequest $request)
    {

        if ($request->ajax()) {
            $canView = $request->user()->hasPermission('freight.export-booking-bill.view');
            $canViewBooking = $request->user()->hasPermission('freight.export-booking.view');
            $canPrint = $request->user()->hasPermission('freight.export-booking-bill.print');
            $canEdit = $request->user()->hasPermission('freight.export-booking-bill.edit');
            $canDelete = $request->user()->hasPermission('freight.export-booking-bill.delete');

            $query = NasFreightsFreightExportBookingBill::with('exportBooking')
                ->where('branch_id', session('nas_freights_branch_id'))
                ->when($request->bill_type, fn ($q) => $q->where('bill_type', $request->bill_type))
                ->when($request->from_date, fn ($q) => $q->whereDate('bill_date', '>=', $request->from_date))
                ->when($request->to_date, fn ($q) => $q->whereDate('bill_date', '<=', $request->to_date))
                ->latest();

            return DataTables::of($query)
                ->addIndexColumn()
                ->editColumn('bill_date', fn ($r) => $r->bill_date?->format('d M Y') ?? '—')
                ->editColumn('total_amount', fn ($r) => number_format($r->total_amount, 2).' '.$r->currency)
                ->editColumn('total_bdt_amount', fn ($r) => number_format($r->total_bdt_amount, 2))
                ->addColumn('booking_no', fn ($r) => $r->jobRefNo() ?? '—')
                ->addColumn('received_html', fn ($r) => CollectionCell::received($r))
                ->addColumn('balance_html', fn ($r) => CollectionCell::balance($r))
                ->addColumn('customer_name', fn ($r) => $r->exportBooking?->customer?->name ?? '—')
                ->addColumn('status_badge', fn ($r) => $r->status === 'Confirmed'
                    ? '<span class="badge bg-success">CONFIRMED</span>'
                    : '<span class="badge bg-secondary">DRAFT</span>')
                ->addColumn('action', function ($r) use ($canView, $canViewBooking, $canPrint, $canEdit, $canDelete) {
                    $actions = '';

                    if ($canViewBooking) {
                        $actions .= '<a href="'.route('nas-freights.freight-export-bookings.show', $r->export_booking_id).'" class="btn btn-sm btn-outline-secondary" title="Go to Booking/Job" aria-label="Go to Booking/Job"><i class="fa fa-ship"></i></a> ';
                    }

                    if ($canView) {
                        $actions .= '<a href="'.route('nas-freights.freight-export-booking-bills.show', $r->id).'" class="btn btn-sm btn-outline-info" title="View"><i class="fa fa-eye"></i></a> ';
                    }

                    if ($canPrint) {
                        $actions .= '<a href="'.route('nas-freights.freight-export-booking-bills.print', $r->id).'" target="_blank" class="btn btn-sm btn-outline-success" title="Print"><i class="fa fa-print"></i></a> ';
                    }

                    if ($canEdit) {
                        $actions .= '<a href="'.route('nas-freights.freight-export-booking-bills.edit', $r->id).'" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fa fa-edit"></i></a> ';
                    }

                    if ($canDelete) {
                        $actions .= '<button class="btn btn-sm btn-outline-danger btn-delete" data-url="'.route('nas-freights.freight-export-booking-bills.destroy', $r->id).'" data-name="'.e($r->bill_no).'"><i class="fa fa-trash"></i></button>';
                    }

                    return $actions;
                })
                ->filterColumn('bill_date', fn ($q, $k) => $this->whereShownDate($q, 'bill_date', $k))
                ->filterColumn('booking_no', function ($q, $k) {
                    $jobRefNo = 'CONCAT(export_booking_no, COALESCE('.$q->qualifyColumn('bill_prefix_job').", ''))";

                    $q->whereHas('exportBooking', fn ($s) => $this->whereJobNo($s, $jobRefNo, $k));
                })
                ->filterColumn('customer_name', fn ($q, $k) => $q->whereHas('exportBooking.customer', fn ($s) => $this->whereName($s, 'name', $k)))
                ->rawColumns(['received_html', 'balance_html', 'status_badge', 'action'])
                ->withQuery('totals', fn (Builder $filtered) => $this->billTotals($filtered))
                ->make(true);
        }

        return view('nas-freights.freight-export-booking-bills.index');
    }

    public function create(CreateFreightExportBookingBillRequest $request)
    {
        $booking = null;
        $existingBillTypes = [];

        if ($request->booking_id) {
            $booking = NasFreightsFreightExportBooking::with(['customer', 'overseasAgent', 'shippingCarrier', 'items', 'documents', 'bills', 'expense.items.expenseHead'])
                ->where('branch_id', session('nas_freights_branch_id'))
                ->findOrFail($request->booking_id);

            // Only Overseas Agent is limited to one bill per booking; Customer bills can repeat.
            $existingBillTypes = $booking->bills->where('bill_type', 'Overseas Agent')->pluck('bill_type')->values()->toArray();
        }

        $descriptions = NasFreightsBillItemDescription::active()->pluck('name');
        $canAddDescription = $request->user()->hasPermission('freight.bill-item-description.create');
        $banks = $this->bankOptions();

        return view('nas-freights.freight-export-booking-bills.create', compact('booking', 'existingBillTypes', 'descriptions', 'canAddDescription', 'banks'));
    }

    public function store(StoreFreightExportBookingBillRequest $request)
    {
        $booking = NasFreightsFreightExportBooking::where('branch_id', session('nas_freights_branch_id'))
            ->findOrFail($request->export_booking_id);

        $alreadyExists = $request->bill_type === 'Overseas Agent'
        && $booking->bills()->where('bill_type', 'Overseas Agent')->exists();

        if ($alreadyExists) {
            return back()->withErrors(['bill_type' => 'A '.$request->bill_type.' bill already exists for this booking/job.'])->withInput();
        }

        $prefixValues = $this->resolvePrefixValues($booking, $request->bill_type, $request->bill_prefix_ref, $request->bill_prefix_job);

        $exchangeRate = (float) $request->exchange_rate;

        DB::transaction(function () use ($request, $booking, $exchangeRate, $prefixValues) {
            $vatAmount = round((float) ($request->vat_amount ?? 0), 2);
            $vatAmountBdt = round($vatAmount * $exchangeRate, 2);

            $bill = NasFreightsFreightExportBookingBill::create([
                'bill_no'           => NasFreightsFreightExportBookingBill::generateBillNo(),
                'export_booking_id' => $booking->id,
                'branch_id'         => session('nas_freights_branch_id'),
                'bill_type'         => $request->bill_type,
                'bill_prefix_ref'   => $prefixValues['bill_prefix_ref'],
                'bill_prefix_job'   => $prefixValues['bill_prefix_job'],
                'bill_date'         => $request->bill_date,
                'attention'         => $this->nullIfBlank($request->attention),
                'designation'       => $this->nullIfBlank($request->designation),
                'fund_id'           => $request->filled('fund_id') ? (int) $request->fund_id : null,
                'currency'          => $request->currency,
                'exchange_rate'     => $exchangeRate,
                'remarks'           => $request->remarks,
                'vat_title'         => $request->vat_title,
                'vat_amount'        => $vatAmount,
                'vat_amount_bdt'    => $vatAmountBdt,
                'status'            => 'Draft',
                'total_amount'      => 0,
                'total_bdt_amount'  => 0,
                'created_by'        => auth()->id(),
                'updated_by'        => auth()->id(),
            ]);

            $totalAmount = 0;
            $totalBdt = 0;

            foreach ($request->items as $i => $item) {
                $amt = (float) $item['amount'];
                $amtBdt = round($amt * $exchangeRate, 2);
                $totalAmount += $amt;
                $totalBdt += $amtBdt;

                NasFreightsFreightExportBookingBillItem::create([
                    'bill_id'    => $bill->id,
                    'name'       => $item['name'],
                    'note'       => $this->nullIfBlank($item['note'] ?? null),
                    'amount'     => $amt,
                    'amount_bdt' => $amtBdt,
                    'sort_order' => $i,
                ]);
            }

            $bill->update([
                'total_amount'     => round($totalAmount, 2),
                'total_bdt_amount' => round($totalBdt, 2),
                'updated_by'       => auth()->id(),
            ]);

            $this->logActivity($bill, BillActivityEnum::CREATE, ['attributes' => $this->activitySnapshot($bill)]);
        });

        return redirect()->route('nas-freights.freight-export-booking-bills.index')
            ->with('success', 'Export booking/job bill created successfully.');
    }

    public function show(ShowFreightExportBookingBillRequest $request, NasFreightsFreightExportBookingBill $freightExportBookingBill)
    {
        $bill = $freightExportBookingBill->load(['exportBooking.customer', 'exportBooking.overseasAgent', 'exportBooking.shippingCarrier', 'exportBooking.documents', 'exportBooking.expense.items.expenseHead', 'items', 'bank']);

        return view('nas-freights.freight-export-booking-bills.show', compact('bill'));
    }

    public function edit(EditFreightExportBookingBillRequest $request, NasFreightsFreightExportBookingBill $freightExportBookingBill)
    {
        $bill = $freightExportBookingBill->load(['exportBooking.customer', 'exportBooking.overseasAgent', 'exportBooking.shippingCarrier', 'exportBooking.items', 'exportBooking.documents', 'exportBooking.expense.items.expenseHead', 'items']);
        $booking = $bill->exportBooking;
        $existingBillTypes = $booking->bills()
            ->where('id', '!=', $bill->id)
            ->where('bill_type', 'Overseas Agent')
            ->pluck('bill_type')
            ->toArray();

        $descriptions = NasFreightsBillItemDescription::active()->pluck('name');
        $canAddDescription = $request->user()->hasPermission('freight.bill-item-description.create');
        $banks = $this->bankOptions($bill->fund_id);

        return view('nas-freights.freight-export-booking-bills.create', compact('bill', 'booking', 'existingBillTypes', 'descriptions', 'canAddDescription', 'banks'));
    }

    public function update(UpdateFreightExportBookingBillRequest $request, NasFreightsFreightExportBookingBill $freightExportBookingBill)
    {
        $bill = $freightExportBookingBill;

        $newBookingId = (int) $request->export_booking_id;
        $bookingChanged = $newBookingId !== (int) $bill->export_booking_id;

        $targetBooking = $bookingChanged
        ? NasFreightsFreightExportBooking::where('branch_id', session('nas_freights_branch_id'))->findOrFail($newBookingId)
        : $bill->exportBooking;

        $alreadyExists = $request->bill_type === 'Overseas Agent'
        && $targetBooking->bills()
            ->where('bill_type', 'Overseas Agent')
            ->where('id', '!=', $bill->id)
            ->exists();

        if ($alreadyExists) {
            return back()->withErrors(['bill_type' => 'A '.$request->bill_type.' bill already exists for this booking/job.'])->withInput();
        }

        $exchangeRate = (float) $request->exchange_rate;

        $prefixValues = $this->resolvePrefixValuesForUpdate($request);

        DB::transaction(function () use ($request, $bill, $exchangeRate, $newBookingId, $bookingChanged, $prefixValues) {
            // Receipts take the same row lock, so the collected amounts cannot move while this saves.
            $locked = NasFreightsFreightExportBookingBill::lockForUpdate()->findOrFail($bill->id);
            $newTotal = round((float) collect($request->items)->sum('amount') + (float) ($request->vat_amount ?? 0), 2);
            $problem = $locked->receiptedChangeProblem((string) $request->currency, $newTotal);

            if (! $problem && $locked->allocations()->exists() && ($bookingChanged || $request->bill_type !== $locked->bill_type)) {
                $problem = ['bill_type', 'This bill has money receipts, so its booking/job and bill type cannot change.'];
            }

            if ($problem) {
                throw ValidationException::withMessages([$problem[0] => $problem[1]]);
            }

            $before = $this->activitySnapshot($bill);

            $vatAmount = round((float) ($request->vat_amount ?? 0), 2);
            $vatAmountBdt = round($vatAmount * $exchangeRate, 2);

            $bill->items()->delete();

            $totalAmount = 0;
            $totalBdt = 0;

            foreach ($request->items as $i => $item) {
                $amt = (float) $item['amount'];
                $amtBdt = round($amt * $exchangeRate, 2);
                $totalAmount += $amt;
                $totalBdt += $amtBdt;

                NasFreightsFreightExportBookingBillItem::create([
                    'bill_id'    => $bill->id,
                    'name'       => $item['name'],
                    'note'       => $this->nullIfBlank($item['note'] ?? null),
                    'amount'     => $amt,
                    'amount_bdt' => $amtBdt,
                    'sort_order' => $i,
                ]);
            }

            $bill->update([
                'export_booking_id' => $newBookingId,
                'bill_type'         => $request->bill_type,
                'bill_date'         => $request->bill_date,
                'attention'         => $this->nullIfBlank($request->attention),
                'designation'       => $this->nullIfBlank($request->designation),
                'fund_id'           => $request->filled('fund_id') ? (int) $request->fund_id : null,
                'currency'          => $request->currency,
                'exchange_rate'     => $exchangeRate,
                'remarks'           => $request->remarks,
                'vat_title'         => $request->vat_title,
                'vat_amount'        => $vatAmount,
                'vat_amount_bdt'    => $vatAmountBdt,
                'total_amount'      => round($totalAmount, 2),
                'total_bdt_amount'  => round($totalBdt, 2),
                ...$prefixValues,
                'updated_by' => auth()->id(),
            ]);
            // Rows or lists may be all that changed: the shown "last updated" date must still move.
            $bill->touch();

            $this->logActivity($bill, BillActivityEnum::UPDATE, $this->activityLogService->difference($before, $this->activitySnapshot($bill)));
        });

        // The "Save" button sends save_action=stay: keep working on the same bill. Anything else goes to the list.
        $destination = $request->input('save_action') === 'stay'
        ? route('nas-freights.freight-export-booking-bills.edit', $bill->id)
        : route('nas-freights.freight-export-booking-bills.index');

        return redirect($destination)->with('success', 'Bill updated successfully.');
    }

    public function printView(PrintFreightExportBookingBillRequest $request, NasFreightsFreightExportBookingBill $freightExportBookingBill)
    {
        $bill = $this->loadForPrint($freightExportBookingBill);

        return view('nas-freights.freight-export-booking-bills.print', compact('bill'));
    }

    public function downloadPdf(PrintFreightExportBookingBillRequest $request, NasFreightsFreightExportBookingBill $freightExportBookingBill)
    {
        $bill = $this->loadForPrint($freightExportBookingBill);

        return Pdf::loadView('nas-freights.freight-export-booking-bills.print', ['bill' => $bill, 'isPdf' => true])
            ->setPaper('a4')
            ->download('freight-invoice-'.str_replace(['/', '\\'], '-', $bill->bill_no).'.pdf');
    }

    private function loadForPrint(NasFreightsFreightExportBookingBill $bill): NasFreightsFreightExportBookingBill
    {
        return $bill->load(['exportBooking.customer', 'exportBooking.overseasAgent', 'exportBooking.items', 'exportBooking.partyInvoices', 'exportBooking.documents', 'items', 'bank']);
    }

    public function destroy(DestroyFreightExportBookingBillRequest $request, NasFreightsFreightExportBookingBill $freightExportBookingBill)
    {
        if ($freightExportBookingBill->allocations()->exists()) {
            return response()->json(['message' => 'This bill has money receipts, so it cannot be deleted.'], 422);
        }

        DB::transaction(function () use ($freightExportBookingBill) {
            $this->logActivity($freightExportBookingBill, BillActivityEnum::DELETE, ['old' => $this->activitySnapshot($freightExportBookingBill)]);

            $freightExportBookingBill->delete();
        });

        return response()->json(['message' => 'Bill deleted.']);
    }

    /**
     * One total a column, in BDT. The bill's stored BDT amounts are used where it has them, so the columns agree to the
     * paisa. What is collected, or left after a part collection, counts at the bill's own exchange rate.
     *
     * @return array<string, string>
     */
    private function billTotals(Builder $filtered): array
    {
        $rate = "(CASE WHEN currency = 'BDT' THEN 1 ELSE exchange_rate END)";

        $covered = '('.NasFreightsFreightExportBookingBill::COVERED_SQL.')';

        return $this->listTotals($filtered, [
            'total_amount'     => 'total_bdt_amount',
            'total_bdt_amount' => 'total_bdt_amount',
            'received_amount'  => "ROUND(received_amount * {$rate}, 2)",
            'balance'          => "CASE WHEN {$covered} = 0 THEN total_bdt_amount + vat_amount_bdt "
                ."ELSE ROUND((total_amount + vat_amount - {$covered}) * {$rate}, 2) END",
        ]);
    }

    /**
     * Bill Ref / Job No typed for a Customer bill are stored as-is; they are never merged into bill_no.
     * 2nd and later Customer bills of a booking must carry at least one of them.
     *
     * @return array{bill_prefix_ref: ?string, bill_prefix_job: ?string}
     *
     * @throws ValidationException
     */
    private function resolvePrefixValues(NasFreightsFreightExportBooking $booking, string $billType, ?string $billRef, ?string $jobNo): array
    {

        if ($billType !== 'Customer') {
            return ['bill_prefix_ref' => null, 'bill_prefix_job' => null];
        }

        $values = [
            'bill_prefix_ref' => $this->nullIfBlank($billRef),
            'bill_prefix_job' => $this->nullIfBlank($jobNo),
        ];

        $isFollowUpCustomerBill = $booking->bills()->where('bill_type', 'Customer')->exists();

        if ($isFollowUpCustomerBill && $values['bill_prefix_ref'] === null && $values['bill_prefix_job'] === null) {
            throw ValidationException::withMessages([
                'bill_prefix' => 'This job already has a Customer bill. Enter a Bill Ref and/or Job No for this bill.',
            ]);
        }

        return $values;
    }

    /**
     * Edit keeps a value untouched when its input was not submitted (the form disables the inputs
     * while the panel is hidden); Overseas Agent bills never carry them.
     *
     * @return array<string, ?string>
     */
    private function resolvePrefixValuesForUpdate(UpdateFreightExportBookingBillRequest $request): array
    {

        if ($request->bill_type !== 'Customer') {
            return ['bill_prefix_ref' => null, 'bill_prefix_job' => null];
        }

        $values = [];

        foreach (['bill_prefix_ref', 'bill_prefix_job'] as $field) {

            if ($request->exists($field)) {
                $values[$field] = $this->nullIfBlank($request->input($field));
            }

        }

        return $values;
    }

    /**
     * Banks offered in the bill form: active ones, plus the bank already saved on the bill (even if it was
     * deactivated later) so editing never silently drops it.
     *
     * @return Collection<int, AccFund>
     */
    private function bankOptions(?int $selectedBankId = null): Collection
    {
        return AccFund::forSlug('nas-freights')
            ->where(fn ($query) => $query
                ->where('is_active', true)
                ->when($selectedBankId, fn ($q) => $q->orWhere('id', $selectedBankId))
            )
            ->orderBy('bank_name')
            ->orderBy('account_name')
            ->get();
    }

    private function nullIfBlank(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    public function searchBookings(Request $request)
    {

        if (! $request->user()->hasPermission('freight.export-booking-bill.list') &&
            ! $request->user()->hasPermission('freight.export-booking-bill.create')) {
            abort(403);
        }

        $q = $request->input('q', '');
        $bookings = NasFreightsFreightExportBooking::with('customer')
            ->where('branch_id', session('nas_freights_branch_id'))
            ->where(fn ($query) => $query
                ->where('export_booking_no', 'like', "%{$q}%")
                ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', "%{$q}%"))
            )
            ->latest()
            ->limit(20)
            ->get();

        return response()->json($bookings->map(fn ($b) => [
            'id'   => $b->id,
            'text' => $b->export_booking_no.($b->customer ? ' — '.$b->customer->name : ''),
        ]));
    }

    /**
     * The saved document with its rows, for the activity log.
     *
     * @return array<string, mixed>
     */
    private function activitySnapshot(NasFreightsFreightExportBookingBill $document): array
    {
        $document = $document->fresh();

        return $this->activityLogService->values($document) + [
            'rows' => $this->activityLogService->lines($document->items()->get(), ['name' => '', 'amount' => 'amount', 'amount_bdt' => 'bdt', 'note' => 'note']),
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function logActivity(NasFreightsFreightExportBookingBill $document, BillActivityEnum $event, array $properties): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_EXPORT_BOOKING_BILL,
            description: $event->value.': '.$document->bill_no,
            subject: $document,
            additionalProperties: $properties,
            event: $event->name,
        );
    }
}
