<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\MoneyReceiptActivityEnum;
use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\NasFreights\MoneyReceipt\CreateMoneyReceiptRequest;
use App\Http\Requests\NasFreights\MoneyReceipt\IndexMoneyReceiptRequest;
use App\Http\Requests\NasFreights\MoneyReceipt\PrintMoneyReceiptRequest;
use App\Http\Requests\NasFreights\MoneyReceipt\ShowMoneyReceiptRequest;
use App\Http\Requests\NasFreights\MoneyReceipt\StoreMoneyReceiptRequest;
use App\Models\Company;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\NasFreights\NasFreightsCustomerBill;
use App\Models\NasFreights\NasFreightsMoneyReceipt;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class MoneyReceiptController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexMoneyReceiptRequest $request)
    {
        if ($request->ajax()) {
            $fromDate = $request->input('from_date');
            $toDate = $request->input('to_date');

            $query = NasFreightsMoneyReceipt::where('branch_id', session('nas_freights_branch_id'))
                ->when($fromDate, fn ($q) => $q->whereDate('receipt_date', '>=', $fromDate))
                ->when($toDate, fn ($q) => $q->whereDate('receipt_date', '<=', $toDate))
                ->latest();

            return DataTables::of($query)
                ->addIndexColumn()
                ->editColumn('receipt_date', fn ($r) => $r->receipt_date?->format('d M Y') ?? '—')
                ->editColumn('bill_amount', fn ($r) => number_format($r->bill_amount, 2))
                ->editColumn('amount_received', fn ($r) => number_format($r->amount_received, 2))
                ->addColumn('action', fn ($r) => '<a href="'.route('nas-freights.money-receipts.show', $r->id).'" class="btn btn-sm btn-outline-info" title="View"><i class="fa fa-eye"></i></a> '.
                    '<a href="'.route('nas-freights.money-receipts.print', $r->id).'" target="_blank" class="btn btn-sm btn-outline-dark" title="Print"><i class="fa fa-print"></i></a>')
                ->rawColumns(['action'])
                ->make(true);
        }

        return view('nas-freights.money-receipts.index');
    }

    public function create(CreateMoneyReceiptRequest $request)
    {
        return view('nas-freights.money-receipts.create', [
            'paymentModes' => NasFreightsMoneyReceipt::paymentModes(),
        ]);
    }

    public function getBills(Request $request)
    {
        $query = NasFreightsCustomerBill::where('status', 'Approved');
        if ($request->customer_id) {
            $query->where('customer_id', $request->customer_id);
        }

        return response()->json(
            $query->orderBy('bill_date')->get(['id', 'bill_no', 'customer_name', 'total_amount'])
                ->map(fn ($b) => [
                    'id'            => $b->id,
                    'text'          => $b->bill_no.' — '.$b->customer_name,
                    'bill_no'       => $b->bill_no,
                    'total_amount'  => $b->total_amount,
                    'customer_name' => $b->customer_name,
                ])
        );
    }

    public function store(StoreMoneyReceiptRequest $request)
    {

        DB::transaction(function () use ($request) {
            $bill = NasFreightsCustomerBill::findOrFail($request->bill_id);

            $receipt = NasFreightsMoneyReceipt::create([
                'branch_id'       => session('nas_freights_branch_id'),
                'receipt_no'      => NasFreightsMoneyReceipt::generateReceiptNo(),
                'hard_copy_no'    => $request->hard_copy_no,
                'receipt_date'    => $request->receipt_date,
                'customer_id'     => $bill->customer_id,
                'customer_name'   => $bill->customer_name,
                'bill_id'         => $bill->id,
                'bill_no'         => $bill->bill_no,
                'bill_amount'     => $bill->total_amount,
                'amount_received' => $request->amount_received,
                'payment_mode'    => $request->payment_mode,
                'reference_no'    => $request->reference_no,
                'note'            => $request->note,
                'entry_by'        => Auth::user()?->name ?? 'System',
                'created_by'      => auth()->id(),
                'updated_by'      => auth()->id(),
            ]);

            $bill->update(['status' => 'Paid', 'updated_by' => auth()->id()]);

            $this->activityLogService->log(
                logName: ActivityLogNameEnum::NAS_FREIGHTS_MONEY_RECEIPT,
                description: MoneyReceiptActivityEnum::CREATE->value.': '.$receipt->receipt_no,
                subject: $receipt,
                additionalProperties: ['attributes' => $this->activityLogService->values($receipt) + ['bill_status' => 'Paid']],
                event: MoneyReceiptActivityEnum::CREATE->name,
            );
        });

        return response()->json(['message' => 'Money receipt created successfully.', 'redirect' => route('nas-freights.money-receipts.index')]);
    }

    public function show(ShowMoneyReceiptRequest $request, NasFreightsMoneyReceipt $moneyReceipt)
    {
        return view('nas-freights.money-receipts.show', compact('moneyReceipt'));
    }

    public function printView(PrintMoneyReceiptRequest $request, NasFreightsMoneyReceipt $moneyReceipt)
    {
        $company = Company::where('slug', 'nas-freights')->first();

        return view('nas-freights.money-receipts.print', compact('moneyReceipt', 'company'));
    }

    public function searchCustomers(Request $request)
    {
        $term = $request->input('q', '');
        $ids = NasFreightsCustomerBill::where('status', 'Approved')->pluck('customer_id')->unique();

        return response()->json(
            NasFreightsCustomer::whereIn('id', $ids)
                ->forBusiness(CustomerBusinessTypeEnum::TRANSPORT)
                ->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('customer_id', 'like', "%{$term}%"))
                ->limit(15)->get(['id', 'customer_id', 'name'])
                ->map(fn ($c) => ['id' => $c->id, 'text' => $c->customer_id.' | '.$c->name])
        );
    }
}
