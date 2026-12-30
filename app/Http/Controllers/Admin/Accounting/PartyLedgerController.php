<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\Mapping\PartyLedgerCustomerRequest;
use App\Http\Requests\Admin\Accounting\Mapping\PartyLedgersRequest;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Accounting\AccPartyLedger;
use App\Models\Company;
use App\Services\Accounting\PartyDirectory;
use App\Services\Accounting\PartyLedgerService;
use App\Services\Accounting\PartyProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Yajra\DataTables\Facades\DataTables;

/**
 * Read-only page listing the ledgers of a company's customers under one role (Accounts Receivable or Advance
 * Receipts), for one business at a time when the company is split into businesses. The same action answers the page
 * and its table data.
 */
class PartyLedgerController extends Controller
{
    public function index(PartyLedgersRequest $request, PartyLedgerService $partyLedgers, PartyDirectory $directory)
    {
        $company = Company::where('slug', $request->companySlug())->firstOrFail();
        $businessType = $request->businessType();
        $partyLedgers = $partyLedgers->forBusiness($businessType);
        $role = $request->roleKey();

        $canViewCustomer = PartyLedgerCustomerRequest::allows($request->user(), $company->slug);

        if ($request->ajax() || $request->expectsJson()) {
            return $this->table($company, $role, $partyLedgers, $directory, $canViewCustomer);
        }

        return view('admin.accounting.party-ledgers.index', [
            'company'         => $company,
            'businesses'      => PartyLedgerService::businessTypes($company->slug),
            'businessType'    => $businessType,
            'setupName'       => PartyLedgerService::setupName($company, $businessType),
            'role'            => $role,
            'roles'           => AccPartyControlHead::ROLES,
            'overview'        => $partyLedgers->overview($company, 'customer'),
            'canViewCustomer' => $canViewCustomer,
        ]);
    }

    /**
     * The customer behind one ledger, for the preview panel: an allow-listed profile plus the customer's ledgers, in
     * every business it works in.
     */
    public function customer(PartyLedgerCustomerRequest $request, AccPartyLedger $ledger, PartyProfile $profile): JsonResponse
    {
        $company = Company::findOrFail($ledger->company_id);
        abort_unless($ledger->party_type === 'customer' && PartyLedgerService::isEnabled($company->slug), 404);

        $businesses = PartyLedgerService::businessTypes($company->slug);
        $ledgers = AccPartyLedger::with('account')
            ->where('company_id', $ledger->company_id)
            ->where('party_type', 'customer')
            ->where('party_id', $ledger->party_id)
            ->orderBy('id')
            ->get()
            ->map(fn (AccPartyLedger $link) => [
                'role'   => (AccPartyControlHead::ROLES[$link->role]['label'] ?? $link->role).($link->isForBusiness() ? ' – '.$businesses[$link->business_type] : ''),
                'code'   => $link->account->code,
                'name'   => $link->account->name,
                'active' => (bool) $link->account->is_active,
            ])
            ->values();

        $customer = $profile->customer($company, $ledger->party_id);

        return response()->json([
            'missing'  => $customer === null,
            'customer' => $customer,
            'ledgers'  => $ledgers,
        ]);
    }

    private function table(Company $company, string $role, PartyLedgerService $partyLedgers, PartyDirectory $directory, bool $canViewCustomer): JsonResponse
    {
        [$partyTable] = $directory->source($company->slug, 'customer');
        $reference = Schema::hasColumn($partyTable, 'customer_id') ? 'p.customer_id' : 'l.party_id';

        $query = DB::table('acc_party_ledgers as l')
            ->join('acc_accounts as a', 'a.id', '=', 'l.account_id')
            ->leftJoin("{$partyTable} as p", 'p.id', '=', 'l.party_id')
            ->where('l.role', $role)
            ->select('l.id', 'a.code', 'a.name', 'a.is_active', DB::raw("{$reference} as customer_ref"));

        foreach ($partyLedgers->scope($company, 'customer') as $column => $value) {
            $query->where("l.{$column}", $value);
        }

        return DataTables::query($query)
            ->addIndexColumn()
            ->addColumn('action', fn ($row) => $canViewCustomer
                ? '<button type="button" class="btn btn-sm btn-outline-secondary btn-customer-view" data-url="'.e(route('admin.accounting.party-ledgers.customer', $row->id)).'" data-name="'.e($row->name).'" aria-label="View customer '.e($row->name).'"><i class="fa fa-eye me-1" aria-hidden="true"></i>View</button>'
                : '')
            ->addColumn('status_badge', fn ($row) => $row->is_active
                ? '<span class="badge bg-success-subtle text-success-emphasis border"><i class="fa fa-circle-check me-1"></i>Active</span>'
                : '<span class="badge bg-secondary-subtle text-secondary-emphasis border"><i class="fa fa-ban me-1"></i>Inactive</span>')
            ->filterColumn('code', fn ($q, $keyword) => $q->where('a.code', 'like', "{$keyword}%"))
            ->filterColumn('name', fn ($q, $keyword) => $q->where('a.name', 'like', "%{$keyword}%"))
            ->filterColumn('customer_ref', fn ($q, $keyword) => $q->whereRaw("{$reference} like ?", ["%{$keyword}%"]))
            ->orderColumn('code', 'LENGTH(a.code) $1, a.code $1')
            ->orderColumn('name', 'a.name $1')
            ->orderColumn('customer_ref', "{$reference} \$1")
            ->orderColumn('status_badge', 'a.is_active $1')
            ->rawColumns(['status_badge', 'action'])
            ->make(true);
    }
}
