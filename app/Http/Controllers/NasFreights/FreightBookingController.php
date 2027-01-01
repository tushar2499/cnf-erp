<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\BillActivityEnum;
use App\Enums\Activity\BookingActivityEnum;
use App\Enums\Activity\BookingExpenseActivityEnum;
use App\Enums\Activity\RfqActivityEnum;
use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Enums\NasFreights\FreightJobSourceEnum;
use App\Http\Controllers\Controller;
use App\Http\Controllers\NasFreights\Concerns\HandlesShipmentForm;
use App\Http\Controllers\NasFreights\Concerns\LogsImportBookingBill;
use App\Http\Controllers\NasFreights\Concerns\LogsImportExpense;
use App\Http\Controllers\NasFreights\Concerns\TotalsListColumns;
use App\Http\Requests\NasFreights\FreightImportBooking\CreateFreightImportBookingRequest;
use App\Http\Requests\NasFreights\FreightImportBooking\DestroyFreightImportBookingRequest;
use App\Http\Requests\NasFreights\FreightImportBooking\EditFreightImportBookingRequest;
use App\Http\Requests\NasFreights\FreightImportBooking\IndexFreightImportBookingRequest;
use App\Http\Requests\NasFreights\FreightImportBooking\ShowFreightImportBookingRequest;
use App\Http\Requests\NasFreights\FreightImportBooking\StoreFreightImportBookingRequest;
use App\Http\Requests\NasFreights\FreightImportBooking\StorePartialFreightImportBookingRequest;
use App\Http\Requests\NasFreights\FreightImportBooking\UpdateFreightImportBookingRequest;
use App\Models\Employee;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\NasFreights\NasFreightsFreightBooking;
use App\Models\NasFreights\NasFreightsFreightBookingExpense;
use App\Models\NasFreights\NasFreightsFreightImportBookingBill;
use App\Models\NasFreights\NasFreightsImportMoneyReceiptAllocation;
use App\Models\NasFreights\NasFreightsOverseasAgent;
use App\Models\NasFreights\NasFreightsRfq;
use App\Models\NasFreights\NasFreightsRfqRate;
use App\Models\NasFreights\NasFreightsShippingCarrier;
use App\Services\ActivityLogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class FreightBookingController extends Controller
{
    use HandlesShipmentForm;
    use LogsImportBookingBill;
    use LogsImportExpense;
    use TotalsListColumns;

    public function __construct(private ActivityLogService $activityLogService) {}

    /**
     * Everything the create and edit form shows. The source and RFQ of a saved job are shown above the form.
     *
     * @return array<string, mixed>
     */
    private function formData(?NasFreightsFreightBooking $freightBooking, string $jobSource, ?NasFreightsRfq $rfq): array
    {
        $rates = fn (string $type, string $field): array => session()->hasOldInput()
            ? array_values((array) old($field, []))
            : ($freightBooking?->exists ? $freightBooking->rates->where('type', $type)->values()->map->only(['company_name', 'amount'])->all() : []);

        return $this->shipmentFormData($freightBooking) + [
            'formBuyRates'  => $rates(NasFreightsRfqRate::BUY, 'buy_rates'),
            'formSellRates' => $rates(NasFreightsRfqRate::SELL, 'sell_rates'),
            'jobSource'     => $jobSource,
            'rfq'           => $rfq,
            // The customer of an RFQ job is the RFQ's, unless the RFQ has none.
            'lockCustomer' => $jobSource === FreightJobSourceEnum::RFQ->value && $rfq?->customer_id !== null,
            'isNewJob'     => ! $freightBooking?->exists,
        ];
    }

    public function index(IndexFreightImportBookingRequest $request)
    {
        if ($request->ajax()) {
            $fromDate = $request->input('from_date');
            $toDate = $request->input('to_date');

            $user = $request->user();

            $query = NasFreightsFreightBooking::with(['customer', 'shippingCarrier', 'bills:id,freight_booking_id,total_bdt_amount,vat_amount_bdt'])
                ->withSum('expenses as expense_total', 'total_expense_amount')
                ->withExists('expenses')
                ->where('branch_id', session('nas_freights_branch_id'))
                ->when($request->status_filter, fn ($q, $s) => $q->where('status', $s))
                ->when($fromDate, fn ($q) => $q->whereDate('booking_date', '>=', $fromDate))
                ->when($toDate, fn ($q) => $q->whereDate('booking_date', '<=', $toDate))
                ->latest();

            return DataTables::of($query)
                ->addIndexColumn()
                ->editColumn('booking_date', fn ($r) => $r->booking_date?->format('d M Y') ?? '—')
                ->editColumn('service_type', fn ($r) => implode(' · ', array_filter([$r->service_type, $r->cargo_service_type])))
                ->addColumn('customer_name', fn ($r) => $r->customer?->name ?? '—')
                // An RFQ job shows the number of its RFQ; every other job is a CFR job.
                ->addColumn('source', fn ($r) => $r->rfq_id && $r->rfq_no
                    ? '<a href="'.route('nas-freights.rfqs.show', $r->rfq_id).'">'.e($r->rfq_no).'</a>'
                    : '<span class="badge bg-secondary">CFR</span>')
                ->addColumn('route', fn ($r) => ($r->pol ?? '—').' → '.($r->pod ?? '—'))
                ->addColumn('carrier', fn ($r) => $r->shippingCarrier?->name ?? '—')
                ->addColumn('bill_amount', function ($r) {
                    $total = $r->bills->sum(fn ($bill) => $bill->totalWithVatBdt());

                    return $total > 0 ? number_format($total, 2) : '—';
                })
                ->addColumn('expense_amount', fn ($r) => $r->expense_total > 0 ? number_format($r->expense_total, 2) : '—')
                ->addColumn('status_badge', fn ($r) => match ($r->status) {
                    'Confirmed'   => '<span class="badge bg-success">Confirmed</span>',
                    'In-Transit'  => '<span class="badge bg-info text-dark">In-Transit</span>',
                    'Delivered'   => '<span class="badge bg-primary">Delivered</span>',
                    'Cancelled'   => '<span class="badge bg-danger">Cancelled</span>',
                    default       => '<span class="badge bg-secondary">Draft</span>',
                })
                ->addColumn('action', fn ($r) => ($user->hasPermission(NasFreightsFreightBooking::expensePermission((bool) $r->expenses_exists))
                    ? '<a href="'.route('nas-freights.freight-import-bookings.expense.edit', $r->id).'" class="btn btn-sm btn-outline-success py-0 px-1" title="Expense" aria-label="Expense"><i class="fa fa-receipt"></i></a>'
                    : '').'
                    <a href="'.route('nas-freights.freight-import-bookings.show', $r->id).'" class="btn btn-sm btn-outline-info py-0 px-1" title="View"><i class="fa fa-eye"></i></a>
                    <a href="'.route('nas-freights.freight-import-bookings.edit', $r->id).'" class="btn btn-sm btn-outline-primary py-0 px-1" title="Edit"><i class="fa fa-edit"></i></a>
                    <button class="btn btn-sm btn-outline-danger py-0 px-1 btn-delete"
                        data-note="'.$this->deleteNote($r).'"
                        data-url="'.route('nas-freights.freight-import-bookings.destroy', $r->id).'"
                        data-name="'.e($r->freight_booking_no).'"><i class="fa fa-trash"></i></button>')
                ->filterColumn('customer_name', fn ($q, $k) => $q->whereHas('customer', fn ($s) => $s->where('name', 'like', "%{$k}%")))
                ->filterColumn('service_type', fn ($q, $k) => $q->where(fn ($s) => $s->where('service_type', 'like', "%{$k}%")->orWhere('cargo_service_type', 'like', "%{$k}%")))
                ->filterColumn('source', fn ($q, $k) => $q->where(fn ($s) => $s->where('rfq_no', 'like', "%{$k}%")
                    ->when(str_contains('cfr', strtolower(trim($k))), fn ($cfr) => $cfr->orWhereNull('rfq_id'))))
                ->rawColumns(['source', 'status_badge', 'action'])
                ->withQuery('totals', fn (Builder $filtered) => $this->amountTotals($filtered))
                ->make(true);
        }

        return view('nas-freights.freight-import-bookings.index');
    }

    /**
     * A CFR job starts blank. An RFQ job starts filled from its RFQ and is not saved here.
     */
    public function create(CreateFreightImportBookingRequest $request, ?NasFreightsRfq $rfq = null)
    {
        if (! $rfq) {
            return view('nas-freights.freight-import-bookings.create', $this->formData(null, FreightJobSourceEnum::CFR->value, null));
        }

        return $this->refuseRfq($rfq)
            ?? view('nas-freights.freight-import-bookings.create', $this->formData($rfq->draftBookingJob(), FreightJobSourceEnum::RFQ->value, $rfq));
    }

    public function store(StoreFreightImportBookingRequest $request, ?NasFreightsRfq $rfq = null)
    {
        if ($rfq && $refusal = $this->refuseRfq($rfq)) {
            return $refusal;
        }

        $input = $request->validated();

        $freightBooking = DB::transaction(function () use ($input, $rfq) {
            // An RFQ job starts from the RFQ, so what the form does not send is copied too.
            $draft = $rfq?->draftBookingJob();
            $freightBooking = $draft ?? new NasFreightsFreightBooking;
            $freightBooking->fill(array_merge($this->prepareData($input, $draft), [
                'freight_booking_no' => NasFreightsFreightBooking::generateFreightBookingNo(),
                'branch_id'          => session('nas_freights_branch_id'),
                'job_source'         => ($rfq ? FreightJobSourceEnum::RFQ : FreightJobSourceEnum::CFR)->value,
                'created_by'         => auth()->id(),
                'updated_by'         => auth()->id(),
            ]));
            // The RFQ's customer stays, whatever was sent.
            $freightBooking->customer_id = $rfq?->customer_id ?? $freightBooking->customer_id;
            $freightBooking->save();

            $this->saveShipmentItems($freightBooking, $input['items'] ?? []);
            $this->saveOtherCosts($freightBooking, $input['other_costs'] ?? []);
            $this->savePaymentRefs($freightBooking, $input['payment_refs'] ?? []);
            $this->saveRates($freightBooking, NasFreightsRfqRate::BUY, $input['buy_rates'] ?? []);
            $this->saveRates($freightBooking, NasFreightsRfqRate::SELL, $input['sell_rates'] ?? []);

            $this->logActivity($freightBooking, BookingActivityEnum::CREATE, ['attributes' => $this->activitySnapshot($freightBooking)]);
            if ($rfq) {
                $this->logConversion($rfq, $freightBooking);
            }

            return $freightBooking;
        });

        if ($rfq) {
            return redirect()->route('nas-freights.rfqs.show', $rfq->id)
                ->with('success', 'Freight Import Booking/Job '.$freightBooking->freight_booking_no.' created from RFQ '.$rfq->rfq_no.'.');
        }

        return redirect()->route('nas-freights.freight-import-bookings.index')
            ->with('success', 'Freight Import Booking/Job created successfully.');
    }

    public function storePartial(StorePartialFreightImportBookingRequest $request, NasFreightsFreightBooking $freightBooking)
    {
        $this->ensureInActiveBranch($freightBooking);

        if ($freightBooking->isPartial()) {
            return redirect()->route('nas-freights.freight-import-bookings.show', $freightBooking)
                ->with('error', 'Booking/Job '.$freightBooking->freight_booking_no.' is already a partial job. Create the partial from its parent job.');
        }

        $partial = DB::transaction(function () use ($freightBooking) {
            $partial = $freightBooking->createPartial();

            $this->logActivity($partial, BookingActivityEnum::CREATE, [
                'attributes' => $this->activitySnapshot($partial) + ['parent_job' => $freightBooking->freight_booking_no],
            ]);

            return $partial;
        }, 3);

        $count = $freightBooking->partials()->count();
        $destination = $request->user()->hasPermission('freight.import-booking.edit')
            ? route('nas-freights.freight-import-bookings.edit', $partial)
            : route('nas-freights.freight-import-bookings.index');

        return redirect($destination)->with('success', 'Partial job '.$partial->freight_booking_no.' created. '
            .$freightBooking->freight_booking_no.' now has '.$count.' '.Str::plural('partial job', $count).'. Review and adjust the cargo.');
    }

    public function show(ShowFreightImportBookingRequest $request, NasFreightsFreightBooking $freightBooking)
    {
        $this->ensureInActiveBranch($freightBooking);

        $freightBooking->load(['parent', 'partials', 'customer', 'salesperson', 'overseasAgent', 'shippingCarrier', 'rfq', 'items', 'otherCosts', 'rates', 'bills', 'expenses.items.expenseHead']);

        return view('nas-freights.freight-import-bookings.show', compact('freightBooking'));
    }

    public function edit(EditFreightImportBookingRequest $request, NasFreightsFreightBooking $freightBooking)
    {
        $this->ensureInActiveBranch($freightBooking);

        $freightBooking->load(['parent', 'partials', 'items', 'otherCosts', 'rates', 'rfq', 'bills', 'expenses.items.expenseHead']);

        // What was just submitted, so a refused save shows the choice again.
        $rfqId = session()->hasOldInput() ? old('rfq_id') : $freightBooking->rfq_id;
        $selectedRfq = is_numeric($rfqId) ? NasFreightsRfq::with('customer')->find($rfqId) : null;

        return view('nas-freights.freight-import-bookings.create', $this->formData($freightBooking, $freightBooking->job_source ?? FreightJobSourceEnum::CFR->value, $freightBooking->rfq)
            + [
                'selectedRfq'   => $selectedRfq ? $this->rfqOption($selectedRfq) : null,
                'savedCustomer' => $this->customerOption($freightBooking->customer),
            ]);
    }

    public function update(UpdateFreightImportBookingRequest $request, NasFreightsFreightBooking $freightBooking)
    {
        $this->ensureInActiveBranch($freightBooking);

        $input = $request->validated();

        DB::transaction(function () use ($input, $freightBooking) {
            $before = $this->activitySnapshot($freightBooking);

            $freightBooking->update($this->rfqLink($input, $freightBooking) + $this->prepareData($input, $freightBooking) + ['updated_by' => auth()->id()]);
            // Rows or lists may be all that changed: the shown "last updated" date must still move.
            $freightBooking->touch();
            $freightBooking->items()->delete();
            $this->saveShipmentItems($freightBooking, $input['items'] ?? []);
            $freightBooking->otherCosts()->delete();
            $this->saveOtherCosts($freightBooking, $input['other_costs'] ?? []);
            $freightBooking->paymentRefs()->delete();
            $this->savePaymentRefs($freightBooking, $input['payment_refs'] ?? []);
            $freightBooking->rates()->delete();
            $this->saveRates($freightBooking, NasFreightsRfqRate::BUY, $input['buy_rates'] ?? []);
            $this->saveRates($freightBooking, NasFreightsRfqRate::SELL, $input['sell_rates'] ?? []);

            $this->logActivity($freightBooking, BookingActivityEnum::UPDATE, $this->activityLogService->difference($before, $this->activitySnapshot($freightBooking)));
        });

        return back()->with('success', 'Freight Import Booking/Job '.$freightBooking->freight_booking_no.' updated.');
    }

    public function destroy(DestroyFreightImportBookingRequest $request, NasFreightsFreightBooking $freightBooking)
    {
        if (NasFreightsImportMoneyReceiptAllocation::where('booking_id', $freightBooking->id)->exists()) {
            return response()->json(['message' => 'This booking/job has money receipts, so it cannot be deleted.'], 422);
        }

        $this->ensureInActiveBranch($freightBooking);

        $partials = $freightBooking->partials()->count();
        if ($partials > 0) {
            return response()->json(['message' => 'This booking/job has '.$partials.' '.Str::plural('partial job', $partials).', so it cannot be deleted. Delete the partial jobs first.'], 422);
        }

        DB::transaction(function () use ($freightBooking) {
            $this->logActivity($freightBooking, BookingActivityEnum::DELETE, ['old' => $this->activitySnapshot($freightBooking)]);

            // Bills and expense are part of the job: no screen could reach them without the job.
            foreach ($freightBooking->bills as $bill) {
                $this->logBillActivity($bill, BillActivityEnum::DELETE, ['old' => $this->billSnapshot($bill)]);
                $bill->delete();
            }

            foreach ($freightBooking->expenses as $expense) {
                $this->logExpenseActivity($expense, BookingExpenseActivityEnum::DELETE, ['old' => $this->expenseSnapshot($expense)]);
                $expense->delete();
            }

            $freightBooking->delete();
        });

        return response()->json(['message' => 'Freight Import Booking/Job '.$freightBooking->freight_booking_no.' deleted.']);
    }

    /**
     * Billed and expense totals of the bookings the list matches, counted as the cells count them.
     *
     * @return array<string, string>
     */
    private function amountTotals(Builder $filtered): array
    {
        $ids = fn () => $this->unpagedQuery($filtered)->select('nas_freights_freight_bookings.id');

        $billed = NasFreightsFreightImportBookingBill::whereIn('freight_booking_id', $ids())->sum(DB::raw('total_bdt_amount + vat_amount_bdt'));
        $spent = NasFreightsFreightBookingExpense::where('booking_type', 'import')->whereIn('booking_id', $ids())->sum('total_expense_amount');

        return [
            'bill_amount'    => number_format((float) $billed, 2),
            'expense_amount' => number_format((float) $spent, 2),
        ];
    }

    /**
     * What the delete confirmation says goes with the job.
     */
    private function deleteNote(NasFreightsFreightBooking $freightBooking): string
    {
        $expense = (bool) $freightBooking->expenses_exists;
        $bills = $freightBooking->bills->isNotEmpty();

        return match (true) {
            $expense && $bills => 'Its expense and bills are deleted too.',
            $expense           => 'Its expense is deleted too.',
            $bills             => 'Its bills are deleted too.',
            default            => '',
        };
    }

    public function searchCustomers(Request $request)
    {
        $q = $request->get('q', '');

        return response()->json(
            NasFreightsCustomer::forBusiness(CustomerBusinessTypeEnum::IMPORT)
                ->where(fn ($query) => $query->where('name', 'like', '%'.$q.'%')->orWhere('customer_id', 'like', '%'.$q.'%'))
                ->limit(20)
                ->select(['id', 'name', 'customer_id', 'address'])
                ->get()
                ->map(fn ($c) => ['id' => $c->id, 'text' => $c->customer_id.' — '.$c->name, 'name' => $c->name, 'address' => $c->address])
        );
    }

    /**
     * Win import RFQs of the active branch, by RFQ number or customer.
     */
    public function searchRfqs(Request $request)
    {
        abort_unless($request->user()->hasPermission('freight.import-booking.edit'), 403);

        $q = $request->get('q', '');

        return response()->json(
            NasFreightsRfq::winImport((int) session('nas_freights_branch_id'))
                ->where(fn ($query) => $query->where('rfq_no', 'like', '%'.$q.'%')
                    ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', '%'.$q.'%')
                        ->orWhere('customer_id', 'like', '%'.$q.'%')))
                ->with('customer:id,customer_id,name')
                ->latest('id')
                ->limit(20)
                ->get()
                ->map(fn (NasFreightsRfq $rfq) => $this->rfqOption($rfq))
        );
    }

    public function searchEmployees(Request $request)
    {
        $q = $request->get('q', '');

        return response()->json(
            Employee::where('name', 'like', '%'.$q.'%')
                ->where('is_active', true)
                ->limit(20)
                ->select(['id', 'name', 'code'])
                ->get()
                ->map(fn ($e) => ['id' => $e->id, 'text' => $e->name])
        );
    }

    public function searchOverseasAgents(Request $request)
    {
        $q = $request->get('q', '');

        return response()->json(
            NasFreightsOverseasAgent::where('is_active', true)
                ->where(fn ($query) => $query->where('name', 'like', '%'.$q.'%')
                    ->orWhere('agent_code', 'like', '%'.$q.'%')
                    ->orWhere('country', 'like', '%'.$q.'%'))
                ->limit(20)
                ->get(['id', 'agent_code', 'name', 'country', 'city'])
                ->map(fn ($a) => ['id' => $a->id, 'text' => $a->agent_code.' — '.$a->name.' ('.$a->country.')'])
        );
    }

    public function searchShippingCarriers(Request $request)
    {
        $q = $request->get('q', '');

        return response()->json(
            NasFreightsShippingCarrier::where('is_active', true)
                ->where(fn ($query) => $query->where('name', 'like', '%'.$q.'%')
                    ->orWhere('carrier_code', 'like', '%'.$q.'%')
                    ->orWhere('scac_code', 'like', '%'.$q.'%'))
                ->limit(20)
                ->get(['id', 'carrier_code', 'name', 'scac_code'])
                ->map(fn ($c) => ['id' => $c->id, 'text' => $c->carrier_code.' — '.$c->name.($c->scac_code ? ' ('.$c->scac_code.')' : '')])
        );
    }

    /**
     * Only a Win import RFQ of the active branch makes a job. Returns the way back when it may not.
     */
    private function refuseRfq(NasFreightsRfq $rfq): ?RedirectResponse
    {
        abort_unless((int) $rfq->branch_id === (int) session('nas_freights_branch_id'), 404);

        $error = match (true) {
            $rfq->status !== 'Win'  => 'Only Win RFQs can be converted to a freight import booking.',
            $rfq->type !== 'import' => 'Only import RFQs can be converted to a freight import booking. Use export conversion for export RFQs.',
            default                 => null,
        };

        return $error ? redirect()->route('nas-freights.rfqs.show', $rfq->id)->with('error', $error) : null;
    }

    /**
     * An RFQ as the RFQ picker takes it: its label, and the customer the job takes with it.
     *
     * @return array{id: int, text: string, customer: ?array{id: int, text: string}}
     */
    private function rfqOption(NasFreightsRfq $rfq): array
    {
        $customer = $rfq->customer;

        return [
            'id'   => $rfq->id,
            'text' => $rfq->rfq_no.' — '.implode(' · ', array_filter([
                $customer?->name ?? 'No customer', $rfq->service_type, $rfq->rfq_date?->format('d M Y'),
            ])),
            'customer' => $this->customerOption($customer),
        ];
    }

    /**
     * @return array{id: int, text: string}|null
     */
    private function customerOption(?NasFreightsCustomer $customer): ?array
    {
        return $customer ? ['id' => $customer->id, 'text' => $customer->customer_id.' — '.$customer->name] : null;
    }

    /**
     * The RFQ columns, only when the link changes: a job whose RFQ was deleted keeps that RFQ's number.
     * The job takes the customer of its new RFQ.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function rfqLink(array $input, NasFreightsFreightBooking $freightBooking): array
    {
        if (! array_key_exists('rfq_id', $input) || (int) $input['rfq_id'] === (int) $freightBooking->rfq_id) {
            return [];
        }

        $rfq = $input['rfq_id'] ? NasFreightsRfq::findOrFail($input['rfq_id']) : null;

        return [
            'rfq_id'     => $rfq?->id,
            'rfq_no'     => $rfq?->rfq_no,
            'job_source' => ($rfq ? FreightJobSourceEnum::RFQ : FreightJobSourceEnum::CFR)->value,
        ] + ($rfq?->customer_id ? ['customer_id' => $rfq->customer_id] : []);
    }

    private function logConversion(NasFreightsRfq $rfq, NasFreightsFreightBooking $freightBooking): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_RFQ,
            description: RfqActivityEnum::CONVERT->value.': '.$rfq->rfq_no,
            subject: $rfq,
            additionalProperties: ['attributes' => ['freight_booking' => $freightBooking->freight_booking_no]],
            event: RfqActivityEnum::CONVERT->name,
        );
    }

    private function ensureInActiveBranch(NasFreightsFreightBooking $freightBooking): void
    {
        abort_unless((int) $freightBooking->branch_id === (int) session('nas_freights_branch_id'), 404);
    }

    /**
     * The booking columns from the validated form: the shipment form's own, plus the job's.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function prepareData(array $input, ?NasFreightsFreightBooking $existing = null): array
    {
        return [
            'customer_id'  => $input['customer_id'] ?? $existing?->customer_id,
            'booking_date' => $input['booking_date'],
            'status'       => ($input['status'] ?? null) ?: 'Draft',
        ] + $this->shipmentHeaderData($input, $existing);
    }

    /**
     * The saved document with its rows, for the activity log.
     *
     * @return array<string, mixed>
     */
    private function activitySnapshot(NasFreightsFreightBooking $document): array
    {
        $document = $document->fresh();

        return $this->activityLogService->values($document)
            + ['rows' => $this->activityLogService->lines($document->items()->get(), [
                'item_type'    => '', 'container_size' => '', 'container_no' => '', 'seal_no' => 'seal', 'vehicle_size' => 'vehicle',
                'package_type' => '', 'quantity' => 'qty', 'net_weight' => 'net', 'gross_weight' => 'weight',
            ])]
            + array_filter([
                'other_costs' => $this->activityLogService->lines($document->otherCosts()->get(), ['description' => '', 'amount_bdt' => '']),
                'rates'       => $this->activityLogService->lines($document->rates()->get(), ['type' => '', 'company_name' => '', 'amount' => '']),
            ]);
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function logActivity(NasFreightsFreightBooking $document, BookingActivityEnum $event, array $properties): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::NAS_FREIGHTS_IMPORT_BOOKING,
            description: $event->value.': '.$document->freight_booking_no,
            subject: $document,
            additionalProperties: $properties,
            event: $event->name,
        );
    }
}
