<?php

namespace App\Http\Controllers\NasFreights;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\CustomerActivityEnum;
use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\NasFreights\Customer\DestroyCustomerRequest;
use App\Http\Requests\NasFreights\Customer\IndexCustomerRequest;
use App\Http\Requests\NasFreights\Customer\ShowCustomerRequest;
use App\Http\Requests\NasFreights\Customer\StoreCustomerRequest;
use App\Http\Requests\NasFreights\Customer\UpdateCustomerRequest;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class CustomerController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexCustomerRequest $request)
    {
        // "none" is the tab of old customers without a type. Any other unknown value shows every customer.
        $requested = $request->query('business_type');
        $businessType = is_string($requested) ? CustomerBusinessTypeEnum::tryFrom($requested) : null;
        $tab = $businessType?->value ?? ($requested === 'none' ? 'none' : null);

        if ($request->ajax()) {
            $customers = NasFreightsCustomer::where('branch_id', session('nas_freights_branch_id'))
                ->when($businessType, fn ($query) => $query->where('business_type', $businessType->value))
                ->when($tab === 'none', fn ($query) => $query->whereNull('business_type'));

            return DataTables::of($customers)
                ->addIndexColumn()
                ->addColumn('business_type_badge', fn ($r) => $r->business_type
                    ? '<span class="badge bg-primary-subtle text-primary-emphasis border">'.e($r->business_type->label()).'</span>'
                    : '<span class="badge bg-secondary-subtle text-secondary-emphasis border">Not set</span>')
                ->addColumn('status_badge', fn ($r) => $r->status === 'Active'
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-danger">Inactive</span>')
                ->addColumn('action', fn ($r) => '
                    <div class="d-flex gap-1 text-nowrap">
                        <button class="btn btn-sm btn-outline-primary btn-edit py-0 px-1" data-id="'.$r->id.'" title="Edit" aria-label="Edit">
                            <i class="fa fa-edit"></i>
                        </button>
                        <button class="btn btn-sm btn-outline-danger btn-delete py-0 px-1"
                            data-url="'.route('nas-freights.stakeholders.customers.destroy', $r->id).'"
                            data-name="'.e($r->name).'" title="Delete" aria-label="Delete">
                            <i class="fa fa-trash"></i>
                        </button>
                    </div>')
                ->rawColumns(['business_type_badge', 'status_badge', 'action'])
                ->make(true);
        }

        return view('nas-freights.stakeholders.customers.index', [
            'customerGroups' => NasFreightsCustomer::customerGroups(),
            'businessTypes'  => CustomerBusinessTypeEnum::cases(),
            'tab'            => $tab,
        ]);
    }

    public function nextId(Request $request)
    {
        $prefix = $request->input('prefix', 'CUS-');

        return response()->json(['customer_id' => NasFreightsCustomer::generateCustomerId($prefix)]);
    }

    public function show(ShowCustomerRequest $request, NasFreightsCustomer $customer)
    {
        return response()->json($customer);
    }

    public function store(StoreCustomerRequest $request)
    {
        $customer = DB::transaction(function () use ($request) {
            $customer = NasFreightsCustomer::create([
                'branch_id'              => session('nas_freights_branch_id'),
                'business_type'          => $request->business_type,
                'id_prefix'              => $request->id_prefix,
                'customer_group'         => $request->customer_group,
                'customer_id'            => NasFreightsCustomer::generateCustomerId($request->id_prefix),
                'name'                   => $request->name,
                'mushak_customer_name'   => $request->mushak_customer_name ?: null,
                'owner_name'             => $request->owner_name,
                'address'                => $request->address,
                'mushak_address'         => $request->mushak_address ?: null,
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
                logName: ActivityLogNameEnum::NAS_FREIGHTS_CUSTOMER,
                description: CustomerActivityEnum::CREATE->value.': '.$customer->name,
                subject: $customer,
                additionalProperties: ['attributes' => $this->activityLogService->values($customer)],
                event: CustomerActivityEnum::CREATE->name,
            );

            return $customer;
        });

        // `id` and `text` let a "quick add" modal pick the new record in its dropdown.
        return response()->json([
            'message' => 'Customer created successfully.',
            'id'      => $customer->id,
            'text'    => $customer->customer_id.' — '.$customer->name,
        ]);
    }

    public function update(UpdateCustomerRequest $request, NasFreightsCustomer $customer)
    {
        $original = $customer->getRawOriginal();

        $customer->update([
            'business_type'          => $request->business_type ?: $customer->business_type,
            'customer_group'         => $request->customer_group,
            'name'                   => $request->name,
            'mushak_customer_name'   => $request->mushak_customer_name ?: null,
            'owner_name'             => $request->owner_name,
            'address'                => $request->address,
            'mushak_address'         => $request->mushak_address ?: null,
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
            logName: ActivityLogNameEnum::NAS_FREIGHTS_CUSTOMER,
            description: CustomerActivityEnum::UPDATE->value.': '.$customer->name,
            subject: $customer,
            additionalProperties: $this->activityLogService->changes($customer, $original),
            event: CustomerActivityEnum::UPDATE->name,
        );

        return response()->json(['message' => 'Customer updated successfully.']);
    }

    public function destroy(DestroyCustomerRequest $request, NasFreightsCustomer $customer)
    {
        DB::transaction(function () use ($customer) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::NAS_FREIGHTS_CUSTOMER,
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
