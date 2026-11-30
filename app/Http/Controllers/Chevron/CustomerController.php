<?php

namespace App\Http\Controllers\Chevron;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\CustomerActivityEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chevron\Customer\DestroyCustomerRequest;
use App\Http\Requests\Chevron\Customer\IndexCustomerRequest;
use App\Http\Requests\Chevron\Customer\NextIdCustomerRequest;
use App\Http\Requests\Chevron\Customer\ShowCustomerRequest;
use App\Http\Requests\Chevron\Customer\StoreCustomerRequest;
use App\Http\Requests\Chevron\Customer\UpdateCustomerRequest;
use App\Models\Chevron\ChevronBranch;
use App\Models\Chevron\ChevronCustomer;
use App\Services\ActivityLogService;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class CustomerController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexCustomerRequest $request)
    {
        if ($request->ajax()) {
            return DataTables::of(ChevronCustomer::with('branch'))
                ->addIndexColumn()
                ->addColumn('branch_name', fn ($r) => $r->branch?->name ?? '-')
                ->editColumn('advance_balance', fn ($r) => number_format((float) $r->advance_balance, 2))
                ->addColumn('status_badge', fn ($r) => $r->status === 'Active'
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-danger">Inactive</span>')
                ->addColumn('action', function ($r) use ($request) {
                    $html = '';

                    if ($request->user()->hasPermission('cnf.customer.edit')) {
                        $html .= '<button class="btn btn-sm btn-outline-primary btn-edit" data-id="'.$r->id.'">
                            <i class="fa fa-edit"></i>
                        </button> ';
                    }

                    if ($request->user()->hasPermission('cnf.customer.delete')) {
                        $html .= '<button class="btn btn-sm btn-outline-danger btn-delete"
                            data-url="'.route('chevron.stakeholders.customers.destroy', $r->id).'"
                            data-name="'.e($r->name).'">
                            <i class="fa fa-trash"></i>
                        </button>';
                    }

                    return $html;
                })
                ->rawColumns(['status_badge', 'action'])
                ->make(true);
        }

        $branches = ChevronBranch::where('is_active', true)->orderBy('name')->get();

        return view('chevron.stakeholders.customers.index', compact('branches'));
    }

    public function nextId(NextIdCustomerRequest $request)
    {
        $prefix = $request->input('prefix', 'CUS-');

        return response()->json(['customer_id' => ChevronCustomer::generateCustomerId($prefix)]);
    }

    public function show(ShowCustomerRequest $request, ChevronCustomer $customer)
    {
        return response()->json($customer->load('branch'));
    }

    public function store(StoreCustomerRequest $request)
    {
        DB::transaction(function () use ($request) {
            $customer = ChevronCustomer::create([
                'id_prefix'              => $request->id_prefix,
                'customer_id'            => ChevronCustomer::generateCustomerId($request->id_prefix),
                'name'                   => $request->name,
                'branch_id'              => $request->branch_id ?: null,
                'owner_name'             => $request->owner_name,
                'address'                => $request->address,
                'phone'                  => $request->phone,
                'fax'                    => $request->fax,
                'mobile'                 => $request->mobile,
                'email'                  => $request->email,
                'sales_person'           => $request->sales_person,
                'customer_account'       => $request->customer_account,
                'vat_id'                 => $request->vat_id,
                'identity_type'          => $request->identity_type ?: null,
                'tin_bin_nid'            => $request->tin_bin_nid,
                'contact_person_details' => $request->contact_person_details,
                'country'                => $request->country,
                'division'               => $request->division,
                'district'               => $request->district,
                'city'                   => $request->city,
                'region'                 => $request->region,
                'customer_id_reference'  => $request->customer_id_reference,
                'postal_code'            => $request->postal_code,
                'pay_type'               => $request->pay_type ?? 'Cash',
                'portal_password'        => $request->filled('portal_password') ? bcrypt($request->portal_password) : null,
                'status'                 => $request->status ?? 'Active',
                'taxscope'               => $request->taxscope ?? 'Exempted',
                'discount'               => $request->discount ?? 0,
                'commission'             => $request->commission ?? 0,
                'credit_limit'           => $request->credit_limit ?? 0,
                'limit_days'             => $request->limit_days ?? 0,
                'security_deposit'       => $request->security_deposit ?? 0,
                'maturity_days'          => $request->maturity_days ?? 0,
                'prefix'                 => $request->prefix,
                'created_by'             => auth()->id(),
                'updated_by'             => auth()->id(),
            ]);

            $this->activityLogService->log(
                logName: ActivityLogNameEnum::CHEVRON_CUSTOMER,
                description: CustomerActivityEnum::CREATE->value.': '.$customer->name,
                subject: $customer,
                additionalProperties: ['attributes' => $this->activityLogService->values($customer)],
                event: CustomerActivityEnum::CREATE->name,
            );
        });

        return response()->json(['message' => 'Customer created successfully.']);
    }

    public function update(UpdateCustomerRequest $request, ChevronCustomer $customer)
    {
        $original = $customer->getRawOriginal();

        $customer->update([
            'name'                   => $request->name,
            'branch_id'              => $request->branch_id ?: null,
            'owner_name'             => $request->owner_name,
            'address'                => $request->address,
            'phone'                  => $request->phone,
            'fax'                    => $request->fax,
            'mobile'                 => $request->mobile,
            'email'                  => $request->email,
            'sales_person'           => $request->sales_person,
            'customer_account'       => $request->customer_account,
            'vat_id'                 => $request->vat_id,
            'identity_type'          => $request->identity_type ?: null,
            'tin_bin_nid'            => $request->tin_bin_nid,
            'contact_person_details' => $request->contact_person_details,
            'country'                => $request->country,
            'division'               => $request->division,
            'district'               => $request->district,
            'city'                   => $request->city,
            'region'                 => $request->region,
            'customer_id_reference'  => $request->customer_id_reference,
            'postal_code'            => $request->postal_code,
            'pay_type'               => $request->pay_type ?? 'Cash',
            'portal_password'        => $request->filled('portal_password') ? bcrypt($request->portal_password) : $customer->portal_password,
            'status'                 => $request->status ?? 'Active',
            'taxscope'               => $request->taxscope ?? 'Exempted',
            'discount'               => $request->discount ?? 0,
            'commission'             => $request->commission ?? 0,
            'credit_limit'           => $request->credit_limit ?? 0,
            'limit_days'             => $request->limit_days ?? 0,
            'security_deposit'       => $request->security_deposit ?? 0,
            'maturity_days'          => $request->maturity_days ?? 0,
            'prefix'                 => $request->prefix,
            'updated_by'             => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_CUSTOMER,
            description: CustomerActivityEnum::UPDATE->value.': '.$customer->name,
            subject: $customer,
            additionalProperties: $this->activityLogService->changes($customer, $original),
            event: CustomerActivityEnum::UPDATE->name,
        );

        return response()->json(['message' => 'Customer updated successfully.']);
    }

    public function destroy(DestroyCustomerRequest $request, ChevronCustomer $customer)
    {
        DB::transaction(function () use ($customer) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::CHEVRON_CUSTOMER,
                description: CustomerActivityEnum::DELETE->value.': '.$customer->name,
                subject: $customer,
                additionalProperties: ['old' => $this->activityLogService->values($customer)],
                event: CustomerActivityEnum::DELETE->name,
            );

            $customer->delete();
        });

        return response()->json(['message' => 'Customer deleted.']);
    }
}
