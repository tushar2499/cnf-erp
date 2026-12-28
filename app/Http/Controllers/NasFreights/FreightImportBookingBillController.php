<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\Activity\BillActivityEnum;
use App\Helpers\CollectionCell;
use App\Http\Controllers\Controller;
use App\Http\Controllers\NasFreights\Concerns\LogsImportBookingBill;
use App\Http\Controllers\NasFreights\Concerns\SearchesListColumns;
use App\Http\Controllers\NasFreights\Concerns\TotalsListColumns;
use App\Http\Requests\NasFreights\FreightImportBookingBill\CreateFreightImportBookingBillRequest;
use App\Http\Requests\NasFreights\FreightImportBookingBill\DestroyFreightImportBookingBillRequest;
use App\Http\Requests\NasFreights\FreightImportBookingBill\EditFreightImportBookingBillRequest;
use App\Http\Requests\NasFreights\FreightImportBookingBill\IndexFreightImportBookingBillRequest;
use App\Http\Requests\NasFreights\FreightImportBookingBill\PrintFreightImportBookingBillRequest;
use App\Http\Requests\NasFreights\FreightImportBookingBill\ShowFreightImportBookingBillRequest;
use App\Http\Requests\NasFreights\FreightImportBookingBill\StoreFreightImportBookingBillRequest;
use App\Http\Requests\NasFreights\FreightImportBookingBill\UpdateFreightImportBookingBillRequest;
use App\Models\Accounting\AccFund;
use App\Models\NasFreights\NasFreightsBillItemDescription;
use App\Models\NasFreights\NasFreightsFreightBooking;
use App\Models\NasFreights\NasFreightsFreightImportBookingBill;
use App\Services\ActivityLogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

class FreightImportBookingBillController extends Controller
{
    use LogsImportBookingBill;
    use SearchesListColumns;
    use TotalsListColumns;

    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexFreightImportBookingBillRequest $request)
    {
        if (! $request->ajax()) {
            return view('nas-freights.freight-import-booking-bills.index');
        }

        $user = $request->user();
        $canView = $user->hasPermission('freight.import-booking-bill.view');
        $canViewBooking = $user->hasPermission('freight.import-booking.view');
        $canPrint = $user->hasPermission('freight.import-booking-bill.print');
        $canEdit = $user->hasPermission('freight.import-booking-bill.edit');
        $canDelete = $user->hasPermission('freight.import-booking-bill.delete');

        $query = NasFreightsFreightImportBookingBill::with('freightBooking.customer')
            ->where('branch_id', session('nas_freights_branch_id'))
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
            ->addColumn('customer_name', fn ($r) => $r->freightBooking?->customer?->name ?? '—')
            ->addColumn('status_badge', fn ($r) => $r->status === 'Confirmed'
                ? '<span class="badge bg-success">CONFIRMED</span>'
                : '<span class="badge bg-secondary">DRAFT</span>')
            ->addColumn('action', function ($r) use ($canView, $canViewBooking, $canPrint, $canEdit, $canDelete) {
                $link = fn (string $url, string $style, string $icon, string $title, string $extra = '') => '<a href="'.$url.'" class="btn btn-sm btn-outline-'.$style.'" title="'.$title.'" aria-label="'.$title.'"'.$extra.'><i class="fa fa-'.$icon.'" aria-hidden="true"></i></a> ';
                $actions = '';

                if ($canViewBooking) {
                    $actions .= $link(route('nas-freights.freight-import-bookings.show', $r->freight_booking_id), 'secondary', 'ship', 'Go to Booking/Job');
                }

                if ($canView) {
                    $actions .= $link(route('nas-freights.freight-import-booking-bills.show', $r->id), 'info', 'eye', 'View');
                }

                if ($canPrint) {
                    $actions .= $link(route('nas-freights.freight-import-booking-bills.print', $r->id), 'success', 'print', 'Print', ' target="_blank" rel="noopener"');
                }

                if ($canEdit) {
                    $actions .= $link(route('nas-freights.freight-import-booking-bills.edit', $r->id), 'primary', 'edit', 'Edit');
                }

                if ($canDelete) {
                    $actions .= '<button type="button" class="btn btn-sm btn-outline-danger btn-delete" title="Delete" aria-label="Delete" data-url="'.route('nas-freights.freight-import-booking-bills.destroy', $r->id).'" data-name="'.e($r->bill_no).'"><i class="fa fa-trash" aria-hidden="true"></i></button>';
                }

                return $actions;
            })
            ->filterColumn('bill_date', fn ($q, $k) => $this->whereShownDate($q, 'bill_date', $k))
            ->filterColumn('booking_no', function ($q, $k) {
                $jobRefNo = 'CONCAT(freight_booking_no, COALESCE('.$q->qualifyColumn('bill_prefix_job').", ''))";

                $q->whereHas('freightBooking', fn ($s) => $this->whereJobNo($s, $jobRefNo, $k));
            })
            ->filterColumn('customer_name', fn ($q, $k) => $q->whereHas('freightBooking.customer', fn ($s) => $this->whereName($s, 'name', $k)))
            ->rawColumns(['received_html', 'balance_html', 'status_badge', 'action'])
            ->withQuery('totals', fn (Builder $filtered) => $this->billTotals($filtered))
            ->make(true);
    }

    public function create(CreateFreightImportBookingBillRequest $request)
    {
        $booking = $request->booking_id ? $this->branchBooking((int) $request->booking_id) : null;

        return view('nas-freights.freight-import-booking-bills.create', $this->formData($request, $booking));
    }

    public function store(StoreFreightImportBookingBillRequest $request)
    {
        $input = $request->validated();

        DB::transaction(function () use ($input) {
            $rows = $this->itemRows($input);

            $bill = NasFreightsFreightImportBookingBill::create($this->billData($input, $rows) + [
                'bill_no'    => NasFreightsFreightImportBookingBill::generateBillNo(),
                'branch_id'  => session('nas_freights_branch_id'),
                'status'     => 'Draft',
                'created_by' => auth()->id(),
            ]);
            $bill->items()->createMany($rows);

            $this->logBillActivity($bill, BillActivityEnum::CREATE, ['attributes' => $this->billSnapshot($bill)]);
        });

        return redirect()->route('nas-freights.freight-import-booking-bills.index')
            ->with('success', 'Import booking/job bill created successfully.');
    }

    public function show(ShowFreightImportBookingBillRequest $request, NasFreightsFreightImportBookingBill $freightImportBookingBill)
    {
        $this->ensureInActiveBranch($freightImportBookingBill);

        $bill = $freightImportBookingBill->load(['freightBooking.customer', 'freightBooking.overseasAgent', 'freightBooking.shippingCarrier', 'freightBooking.bills', 'freightBooking.expenses.items.expenseHead', 'items', 'bank']);

        return view('nas-freights.freight-import-booking-bills.show', compact('bill'));
    }

    public function edit(EditFreightImportBookingBillRequest $request, NasFreightsFreightImportBookingBill $freightImportBookingBill)
    {
        $this->ensureInActiveBranch($freightImportBookingBill);

        $bill = $freightImportBookingBill->load('items');
        $booking = $this->branchBooking((int) $bill->freight_booking_id);

        return view('nas-freights.freight-import-booking-bills.create', $this->formData($request, $booking, $bill->fund_id) + compact('bill'));
    }

    public function update(UpdateFreightImportBookingBillRequest $request, NasFreightsFreightImportBookingBill $freightImportBookingBill)
    {
        $this->ensureInActiveBranch($freightImportBookingBill);

        $bill = $freightImportBookingBill;
        $input = $request->validated();

        DB::transaction(function () use ($input, $bill) {
            // Receipts take the same row lock, so the collected amounts cannot move while this saves.
            $locked = NasFreightsFreightImportBookingBill::lockForUpdate()->findOrFail($bill->id);
            $before = $this->billSnapshot($bill);
            $rows = $this->itemRows($input);
            $data = $this->billData($input, $rows);
            $problem = $locked->receiptedChangeProblem($data['currency'], (float) $data['total_amount'] + (float) $data['vat_amount']);

            if (! $problem && $locked->allocations()->exists() && $data['freight_booking_id'] !== (int) $locked->freight_booking_id) {
                $problem = ['freight_booking_id', 'This bill has money receipts, so its booking/job cannot change.'];
            }

            if ($problem) {
                throw ValidationException::withMessages([$problem[0] => $problem[1]]);
            }

            $bill->items()->delete();
            $bill->items()->createMany($rows);
            $bill->update($data);
            // Rows may be all that changed: the shown "last updated" date must still move.
            $bill->touch();

            $this->logBillActivity($bill, BillActivityEnum::UPDATE, $this->activityLogService->difference($before, $this->billSnapshot($bill)));
        });

        // The "Save" button sends save_action=stay: keep working on the same bill. Anything else goes to the list.
        $destination = $request->input('save_action') === 'stay'
            ? route('nas-freights.freight-import-booking-bills.edit', $bill->id)
            : route('nas-freights.freight-import-booking-bills.index');

        return redirect($destination)->with('success', 'Bill updated successfully.');
    }

    public function printView(PrintFreightImportBookingBillRequest $request, NasFreightsFreightImportBookingBill $freightImportBookingBill)
    {
        $this->ensureInActiveBranch($freightImportBookingBill);

        $bill = $freightImportBookingBill->load([
            'freightBooking.customer', 'freightBooking.items', 'freightBooking.paymentRefs', 'freightBooking.shippingCarrier',
            'freightBooking.overseasAgent',
            'items', 'bank', 'branch',
        ]);

        return view('nas-freights.freight-import-booking-bills.print', compact('bill'));
    }

    public function destroy(DestroyFreightImportBookingBillRequest $request, NasFreightsFreightImportBookingBill $freightImportBookingBill)
    {
        $this->ensureInActiveBranch($freightImportBookingBill);

        if ($freightImportBookingBill->allocations()->exists()) {
            return response()->json(['message' => 'This bill has money receipts, so it cannot be deleted.'], 422);
        }

        DB::transaction(function () use ($freightImportBookingBill) {
            $this->logBillActivity($freightImportBookingBill, BillActivityEnum::DELETE, ['old' => $this->billSnapshot($freightImportBookingBill)]);

            $freightImportBookingBill->delete();
        });

        return response()->json(['message' => 'Bill deleted.']);
    }

    public function searchBookings(Request $request)
    {
        $user = $request->user();

        abort_unless($user->hasPermission('freight.import-booking-bill.create') || $user->hasPermission('freight.import-booking-bill.edit'), 403);

        $q = $request->input('q', '');

        return response()->json(
            NasFreightsFreightBooking::with('customer')
                ->where('branch_id', session('nas_freights_branch_id'))
                ->where(fn ($query) => $query
                    ->where('freight_booking_no', 'like', "%{$q}%")
                    ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', "%{$q}%"))
                )
                ->latest()
                ->limit(20)
                ->get()
                ->map(fn ($b) => ['id' => $b->id, 'text' => $b->freight_booking_no.($b->customer ? ' — '.$b->customer->name : '')])
        );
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

        $covered = '('.NasFreightsFreightImportBookingBill::COVERED_SQL.')';

        return $this->listTotals($filtered, [
            'total_amount'     => 'total_bdt_amount',
            'total_bdt_amount' => 'total_bdt_amount',
            'received_amount'  => "ROUND(received_amount * {$rate}, 2)",
            'balance'          => "CASE WHEN {$covered} = 0 THEN total_bdt_amount + vat_amount_bdt "
                ."ELSE ROUND((total_amount + vat_amount - {$covered}) * {$rate}, 2) END",
        ]);
    }

    private function branchBooking(int $id): NasFreightsFreightBooking
    {
        return NasFreightsFreightBooking::with(['customer', 'overseasAgent', 'shippingCarrier', 'items', 'bills', 'expenses.items.expenseHead'])
            ->where('branch_id', session('nas_freights_branch_id'))
            ->findOrFail($id);
    }

    private function ensureInActiveBranch(NasFreightsFreightImportBookingBill $bill): void
    {
        abort_unless((int) $bill->branch_id === (int) session('nas_freights_branch_id'), 404);
    }

    /**
     * What the create and edit form shows.
     *
     * @return array<string, mixed>
     */
    private function formData(Request $request, ?NasFreightsFreightBooking $booking, ?int $selectedBankId = null): array
    {
        return [
            'booking'           => $booking,
            'descriptions'      => NasFreightsBillItemDescription::active()->pluck('name'),
            'canAddDescription' => $request->user()->hasPermission('freight.bill-item-description.create'),
            'banks'             => $this->bankOptions($selectedBankId),
        ];
    }

    /**
     * Banks offered in the bill form: active ones, plus the bank already saved on the bill (even if it was
     * deactivated later) so editing never silently drops it.
     *
     * @return Collection<int, AccFund>
     */
    private function bankOptions(?int $selectedBankId): Collection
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

    /**
     * A BDT bill has no exchange rate of its own.
     *
     * @param  array<string, mixed>  $input
     */
    private function exchangeRate(array $input): float
    {
        return $input['currency'] === 'BDT' ? 1.0 : (float) $input['exchange_rate'];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<array{name: string, note: ?string, quantity: float, rate: float, amount: float, amount_bdt: float, sort_order: int}>
     */
    private function itemRows(array $input): array
    {
        $exchangeRate = $this->exchangeRate($input);

        return collect($input['items'])->values()->map(function (array $item, int $i) use ($exchangeRate) {
            // Rounded as the columns store them, so the saved amount is always saved quantity × saved rate.
            $quantity = round((float) $item['quantity'], 3);
            $rate = round((float) $item['rate'], 2);
            $amount = round($quantity * $rate, 2);

            return [
                'name'       => $item['name'],
                'note'       => $item['note'] ?? null,
                'quantity'   => $quantity,
                'rate'       => $rate,
                'amount'     => $amount,
                'amount_bdt' => round($amount * $exchangeRate, 2),
                'sort_order' => $i,
            ];
        })->all();
    }

    /**
     * The bill header, with the totals of its rows.
     *
     * @param  array<string, mixed>  $input
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function billData(array $input, array $rows): array
    {
        $rate = $this->exchangeRate($input);
        $vatAmount = round((float) ($input['vat_amount'] ?? 0), 2);

        return [
            'freight_booking_id' => (int) $input['freight_booking_id'],
            'bill_prefix_ref'    => $input['bill_prefix_ref'] ?? null,
            'bill_prefix_job'    => $input['bill_prefix_job'] ?? null,
            'bill_date'          => $input['bill_date'],
            'attention'          => $input['attention'] ?? null,
            'designation'        => $input['designation'] ?? null,
            'fund_id'            => $input['fund_id'] ?? null,
            'currency'           => $input['currency'],
            'exchange_rate'      => $rate,
            'remarks'            => $input['remarks'] ?? null,
            'vat_title'          => $input['vat_title'] ?? null,
            'vat_amount'         => $vatAmount,
            'vat_amount_bdt'     => round($vatAmount * $rate, 2),
            'total_amount'       => round(array_sum(array_column($rows, 'amount')), 2),
            'total_bdt_amount'   => round(array_sum(array_column($rows, 'amount_bdt')), 2),
            'updated_by'         => auth()->id(),
        ];
    }
}
