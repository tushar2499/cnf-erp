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
use App\Models\Chevron\ChevronExpenseHead;
use App\Services\ActivityLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class CustomerController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexCustomerRequest $request)
    {
        if ($request->ajax()) {
            return DataTables::of(ChevronCustomer::with('branch')->withCount('billRules'))
                ->addIndexColumn()
                ->addColumn('branch_name', fn ($r) => $r->branch?->name ?? '-')
                ->editColumn('advance_balance', fn ($r) => number_format((float) $r->advance_balance, 2))
                ->addColumn('bill_rules', fn ($r) => $r->bill_rules_count > 0
                    ? '<span class="badge cus-rules-badge" title="'.$r->bill_rules_count.' bill '.($r->bill_rules_count === 1 ? 'rule' : 'rules').'">'.$r->bill_rules_count.'</span>'
                    : '<span class="text-muted">0</span>')
                ->orderColumn('bill_rules', 'bill_rules_count $1')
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
                ->rawColumns(['status_badge', 'action', 'bill_rules'])
                ->make(true);
        }

        $branches = ChevronBranch::where('is_active', true)->orderBy('name')->get();
        $chargeSuggestions = ChevronExpenseHead::where('is_active', true)
            ->where('is_bill', true)
            ->orderBy('name')
            ->pluck('name')
            ->prepend('Agency commission')
            ->unique()
            ->values();

        return view('chevron.stakeholders.customers.index', compact('branches', 'chargeSuggestions'));
    }

    /**
     * Customers that have bill rules, for the "copy from customer" box of the bill rules tab. The customer being edited is left out.
     */
    public function billRuleSources(IndexCustomerRequest $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));

        $customers = ChevronCustomer::whereHas('billRules')
            ->withCount('billRules')
            ->when($request->filled('exclude'), fn ($query) => $query->whereKeyNot($request->integer('exclude')))
            ->when($term !== '', fn ($query) => $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name']);

        return response()->json([
            'results' => $customers->map(fn (ChevronCustomer $customer) => [
                'id'   => $customer->id,
                'text' => $customer->name.' ('.$customer->bill_rules_count.')',
            ])->all(),
        ]);
    }

    /**
     * The rules of one customer without their ids, so the form adds them to another customer as new rows.
     */
    public function billRulesOf(IndexCustomerRequest $request, ChevronCustomer $customer): JsonResponse
    {
        return response()->json([
            'rules' => $customer->billRules->map(fn ($rule) => [
                'charge'       => $rule->charge,
                'applies_when' => $rule->applies_when,
                'instruction'  => $rule->instruction,
            ])->all(),
        ]);
    }

    public function nextId(NextIdCustomerRequest $request)
    {
        $prefix = $request->input('prefix', 'CUS-');

        return response()->json(['customer_id' => ChevronCustomer::generateCustomerId($prefix)]);
    }

    public function show(ShowCustomerRequest $request, ChevronCustomer $customer)
    {
        return response()->json($customer->load('branch', 'billRules'));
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

            $this->saveBillRules($request, $customer);
        });

        return response()->json(['message' => 'Customer created successfully.']);
    }

    public function update(UpdateCustomerRequest $request, ChevronCustomer $customer)
    {
        DB::transaction(function () use ($request, $customer) {
            $this->updateCustomer($request, $customer);
        });

        return response()->json(['message' => 'Customer updated successfully.']);
    }

    /**
     * Saves the customer, its bill rules and their log entries. Runs inside one transaction, so a bill rule that
     * fails to save does not leave the customer half updated.
     */
    private function updateCustomer(UpdateCustomerRequest $request, ChevronCustomer $customer): void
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

        $this->saveBillRules($request, $customer);
    }

    /**
     * Makes the customer's bill rules match the form, and logs the old and new rule text when they differ. A request
     * that does not send `bill_rules_present` leaves the rules as they are.
     */
    private function saveBillRules(StoreCustomerRequest|UpdateCustomerRequest $request, ChevronCustomer $customer): void
    {
        if (! $request->boolean('bill_rules_present')) {
            return;
        }

        $fields = ['charge' => 'Charge', 'applies_when' => 'When', 'instruction' => 'Then'];
        $before = $this->activityLogService->lines($customer->billRules()->get(), $fields);

        if (! $customer->syncBillRules($request->validated('bill_rules', []))) {
            return;
        }

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_CUSTOMER,
            description: CustomerActivityEnum::BILL_RULES->value.': '.$customer->name,
            subject: $customer,
            additionalProperties: [
                'attributes' => ['bill_rules' => $this->activityLogService->lines($customer->billRules()->get(), $fields)],
                'old'        => ['bill_rules' => $before],
            ],
            event: CustomerActivityEnum::BILL_RULES->name,
        );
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
