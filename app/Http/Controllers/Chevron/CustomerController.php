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
use App\Http\Requests\Chevron\Customer\SuggestPrefixCustomerRequest;
use App\Http\Requests\Chevron\Customer\UpdateCustomerRequest;
use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronBranch;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronExpenseCategory;
use App\Models\Chevron\ChevronExpenseHead;
use App\Services\ActivityLogService;
use App\Services\Chevron\BillFormats;
use App\Services\Chevron\CustomerBillingRules;
use App\Services\Chevron\CustomerPrefix;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class CustomerController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService, private CustomerBillingRules $billingRules) {}

    public function index(IndexCustomerRequest $request)
    {
        if ($request->ajax()) {
            return DataTables::of(ChevronCustomer::with('branch')->withCount(['billRules', 'commissionRules', 'headAmounts']))
                ->addIndexColumn()
                ->addColumn('branch_name', fn ($r) => $r->branch?->name ?? '-')
                ->addColumn('bill_format_name', fn ($r) => $r->bill_format
                    ? e(BillFormats::name($r->bill_format))
                    : '<span class="text-muted">General</span>')
                ->filterColumn('bill_format_name', function ($query, $keyword) {
                    $codes = collect(BillFormats::assignable())
                        ->filter(fn (string $name) => stripos($name, $keyword) !== false)
                        ->keys();

                    $query->when(
                        stripos('General', $keyword) !== false,
                        fn ($q) => $q->where(fn ($q) => $q->whereNull('bill_format')->orWhereIn('bill_format', $codes)),
                        fn ($q) => $q->whereIn('bill_format', $codes),
                    );
                })
                ->orderColumn('bill_format_name', 'bill_format $1')
                ->editColumn('advance_balance', fn ($r) => number_format((float) $r->advance_balance, 2))
                ->addColumn('bill_rules', fn ($r) => $this->ruleTotal($r) > 0
                    ? '<span class="badge cus-rules-badge" title="'.$this->ruleTotal($r).' bill '.($this->ruleTotal($r) === 1 ? 'rule' : 'rules').'">'.$this->ruleTotal($r).'</span>'
                    : '<span class="text-muted">0</span>')
                ->orderColumn('bill_rules', '(bill_rules_count + commission_rules_count + head_amounts_count) $1')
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
                ->rawColumns(['status_badge', 'action', 'bill_rules', 'bill_format_name'])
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

        $billHeads = ChevronExpenseHead::where('is_active', true)->where('is_bill', true)->orderBy('name')->get(['id', 'name', 'expense_category_id']);

        // The categories of those heads, for the category box that narrows the head box of a fixed charge.
        $billCategories = ChevronExpenseCategory::whereIn('id', $billHeads->pluck('expense_category_id')->unique())
            ->orderBy('name')
            ->get(['id', 'name']);

        $billFormats = BillFormats::assignable();

        return view('chevron.stakeholders.customers.index', compact('branches', 'chargeSuggestions', 'billHeads', 'billCategories', 'billFormats'));
    }

    /**
     * Every kind of bill rule the customer has: notes, commission rows and fixed charges.
     */
    private function ruleTotal(ChevronCustomer $customer): int
    {
        return (int) $customer->bill_rules_count + (int) $customer->commission_rules_count + (int) $customer->head_amounts_count;
    }

    /**
     * Customers that have bill rules of any kind, for the "copy from customer" box of the bill rules tab. The customer being edited is left out.
     */
    public function billRuleSources(IndexCustomerRequest $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));

        $customers = ChevronCustomer::query()
            ->where(fn ($query) => $query->whereHas('billRules')->orWhereHas('commissionRules')->orWhereHas('headAmounts'))
            ->withCount(['billRules', 'commissionRules', 'headAmounts'])
            ->when($request->filled('exclude'), fn ($query) => $query->whereKeyNot($request->integer('exclude')))
            ->when($term !== '', fn ($query) => $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name']);

        return response()->json([
            'results' => $customers->map(fn (ChevronCustomer $customer) => [
                'id'   => $customer->id,
                'text' => $customer->name.' ('.$this->ruleTotal($customer).')',
            ])->all(),
        ]);
    }

    /**
     * The rules of one customer without their ids, so the form adds them to another customer as new rows.
     * `rules` are the notes, `commission_rules` the commission rows and `head_amounts` the fixed charges.
     */
    public function billRulesOf(IndexCustomerRequest $request, ChevronCustomer $customer): JsonResponse
    {
        return response()->json([
            'rules' => $customer->billRules->map(fn ($rule) => [
                'charge'       => $rule->charge,
                'applies_when' => $rule->applies_when,
                'instruction'  => $rule->instruction,
            ])->all(),
            'commission_rules' => $customer->commissionRules->map(fn ($rule) => [
                'case_label'   => $rule->case_label,
                'base'         => $rule->base,
                'up_to'        => $rule->up_to,
                'rate'         => $rule->rate,
                'fixed_amount' => $rule->fixed_amount,
                'min_amount'   => $rule->min_amount,
                'is_sliced'    => (bool) $rule->is_sliced,
            ])->all(),
            'head_amounts' => $customer->headAmounts()->with('expenseHead:id,name,expense_category_id', 'expenseHead.expenseCategory:id,name')->get()->map(fn ($charge) => [
                'expense_head_id' => $charge->expense_head_id,
                'expense_head'    => $charge->expenseHead ? [
                    'id'                  => $charge->expenseHead->id,
                    'name'                => $charge->expenseHead->name,
                    'expense_category_id' => $charge->expenseHead->expense_category_id,
                    'expense_category'    => $charge->expenseHead->expenseCategory
                        ? ['id' => $charge->expenseHead->expenseCategory->id, 'name' => $charge->expenseHead->expenseCategory->name]
                        : null,
                ] : null,
                'case_label'      => $charge->case_label,
                'amount'          => $charge->amount,
                'charge_basis'    => $charge->charge_basis,
                'free_containers' => $charge->free_containers,
                'vat_rate'        => $charge->vat_rate,
                'note'            => $charge->note,
            ])->all(),
        ]);
    }

    public function nextId(NextIdCustomerRequest $request)
    {
        $prefix = $request->input('prefix', 'CUS-');

        return response()->json(['customer_id' => ChevronCustomer::generateCustomerId($prefix)]);
    }

    /**
     * A free prefix made from the name, for the customer form. `except` is the customer being edited.
     */
    public function suggestPrefix(SuggestPrefixCustomerRequest $request): JsonResponse
    {
        return response()->json(['prefix' => CustomerPrefix::unique($request->validated('name'), $request->integer('except') ?: null)]);
    }

    public function show(ShowCustomerRequest $request, ChevronCustomer $customer)
    {
        return response()->json($customer->load('branch', 'billRules', 'commissionRules', 'headAmounts.expenseHead:id,name,expense_category_id', 'headAmounts.expenseHead.expenseCategory:id,name'));
    }

    public function store(StoreCustomerRequest $request)
    {
        DB::transaction(function () use ($request) {
            $customer = ChevronCustomer::create([
                'id_prefix'              => $request->id_prefix,
                'customer_id'            => ChevronCustomer::generateCustomerId($request->id_prefix),
                'prefix'                 => $request->prefix,
                'bill_format'            => $request->bill_format ?: null,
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
                'created_by'             => auth()->id(),
                'updated_by'             => auth()->id(),
                ...$this->roundingAttributes($request),
            ]);

            $this->activityLogService->log(
                logName: ActivityLogNameEnum::CHEVRON_CUSTOMER,
                description: CustomerActivityEnum::CREATE->value.': '.$customer->name,
                subject: $customer,
                additionalProperties: ['attributes' => $this->activityLogService->values($customer)],
                event: CustomerActivityEnum::CREATE->name,
            );

            $this->saveBillRules($request, $customer);
            $this->saveBillingRules($request, $customer);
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
     * The bill types whose amount is rounded for the customer (context/plans/134), null for none. A request without
     * the field changes nothing.
     *
     * @return array{round_bill_types?: list<string>|null}
     */
    private function roundingAttributes(StoreCustomerRequest|UpdateCustomerRequest $request): array
    {
        if (! $request->has('round_bill_types')) {
            return [];
        }

        $types = array_intersect(ChevronBill::billTypes(), (array) $request->input('round_bill_types'));

        return ['round_bill_types' => array_values($types) ?: null];
    }

    /**
     * Saves the customer, its bill rules and their log entries. Runs inside one transaction, so a bill rule that
     * fails to save does not leave the customer half updated.
     */
    private function updateCustomer(UpdateCustomerRequest $request, ChevronCustomer $customer): void
    {
        $original = $customer->getRawOriginal();

        $customer->update([
            'prefix'                 => $request->prefix,
            'bill_format'            => $request->has('bill_format') ? ($request->bill_format ?: null) : $customer->bill_format,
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
            'updated_by'             => auth()->id(),
            ...$this->roundingAttributes($request),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_CUSTOMER,
            description: CustomerActivityEnum::UPDATE->value.': '.$customer->name,
            subject: $customer,
            additionalProperties: $this->activityLogService->changes($customer, $original),
            event: CustomerActivityEnum::UPDATE->name,
        );

        $this->saveBillRules($request, $customer);
        $this->saveBillingRules($request, $customer);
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

    /**
     * Makes the customer's commission rules and fixed head amounts match the form, and logs the old and new text when
     * they differ (context/plans/025). A request that does not send the matching `..._present` flag leaves that kind as it is.
     */
    private function saveBillingRules(StoreCustomerRequest|UpdateCustomerRequest $request, ChevronCustomer $customer): void
    {
        if ($request->boolean('commission_rules_present')) {
            $before = $this->commissionRuleLines($customer);

            if ($customer->syncCommissionRules($request->validated('commission_rules', []))) {
                $this->logBillingRules($customer, CustomerActivityEnum::COMMISSION_RULES, 'commission_rules', $before, $this->commissionRuleLines($customer));
            }
        }

        if ($request->boolean('head_amounts_present')) {
            $before = $this->headAmountLines($customer);

            if ($customer->syncHeadAmounts($request->validated('head_amounts', []))) {
                $this->logBillingRules($customer, CustomerActivityEnum::HEAD_AMOUNTS, 'head_amounts', $before, $this->headAmountLines($customer));
            }
        }
    }

    private function logBillingRules(ChevronCustomer $customer, CustomerActivityEnum $event, string $key, string $before, string $after): void
    {
        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_CUSTOMER,
            description: $event->value.': '.$customer->name,
            subject: $customer,
            additionalProperties: ['attributes' => [$key => $after], 'old' => [$key => $before]],
            event: $event->name,
        );
    }

    /**
     * The commission lines as one readable line for each case, for the activity log.
     */
    private function commissionRuleLines(ChevronCustomer $customer): string
    {
        return $this->billingRules->groups($customer->commissionRules()->get())
            ->map(fn ($rows) => ($rows->first()->case_label ?? 'General').': '.$this->billingRules->describe($rows))
            ->implode('; ');
    }

    private function headAmountLines(ChevronCustomer $customer): string
    {
        return $customer->headAmounts()->with('expenseHead:id,name')->get()
            ->map(fn ($row) => collect([
                $row->expenseHead?->name,
                filled($row->case_label) ? 'case '.$row->case_label : null,
                'amount '.number_format((float) $row->amount, 2),
                $row->basisText(),
                $row->vat_rate !== null ? 'VAT '.(float) $row->vat_rate.'%' : null,
                filled($row->note) ? 'note '.$row->note : null,
            ])->filter()->implode(', '))
            ->implode('; ');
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
