<?php

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Accounting\Mapping\FundLedgersRequest;
use App\Models\Accounting\AccPartyControlHead;
use App\Models\Company;
use App\Services\Accounting\PartyLedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

/**
 * Read-only page listing the ledgers created for a company's Cash or Bank accounts, including their contra ledgers.
 * The same action answers the page and its table data.
 */
class FundLedgerController extends Controller
{
    public function index(FundLedgersRequest $request, PartyLedgerService $partyLedgers)
    {
        $company = Company::where('slug', $request->companySlug())->firstOrFail();
        $role = $request->roleKey();

        if ($request->ajax() || $request->expectsJson()) {
            return $this->table($company, $role);
        }

        $overview = $partyLedgers->overview($company, AccPartyControlHead::TYPE_FUND);
        $overview['roles'] += $partyLedgers->overview($company, AccPartyControlHead::TYPE_FUND_CONTRA)['roles'];

        return view('admin.accounting.fund-ledgers.index', [
            'company'  => $company,
            'role'     => $role,
            'roles'    => AccPartyControlHead::FUND_ROLES + AccPartyControlHead::CONTRA_ROLES,
            'overview' => $overview,
        ]);
    }

    private function table(Company $company, string $role): JsonResponse
    {
        $query = DB::table('acc_party_ledgers as l')
            ->join('acc_accounts as a', 'a.id', '=', 'l.account_id')
            ->leftJoin('chevron_accounts as f', 'f.id', '=', 'l.party_id')
            ->where('l.company_id', $company->id)
            ->where('l.party_type', $role === AccPartyControlHead::ROLE_CONTRA ? AccPartyControlHead::TYPE_FUND_CONTRA : AccPartyControlHead::TYPE_FUND)
            ->where('l.role', $role)
            ->select('l.id', 'a.code', 'a.name', 'a.is_active', 'f.account_no', 'f.account_name', 'f.bank_name');

        return DataTables::query($query)
            ->addIndexColumn()
            ->addColumn('account', fn ($row) => $row->account_name === null
                ? '<span class="text-muted">The account no longer exists</span>'
                : '<span class="fw-semibold">'.e($row->account_name).'</span><div class="small text-muted">'.e($row->account_no).($row->bank_name ? ' · '.e($row->bank_name) : '').'</div>')
            ->addColumn('status_badge', fn ($row) => $row->is_active
                ? '<span class="badge bg-success-subtle text-success-emphasis border"><i class="fa fa-circle-check me-1" aria-hidden="true"></i>Active</span>'
                : '<span class="badge bg-secondary-subtle text-secondary-emphasis border"><i class="fa fa-ban me-1" aria-hidden="true"></i>Inactive</span>')
            ->filterColumn('code', fn ($q, $keyword) => $q->where('a.code', 'like', "{$keyword}%"))
            ->filterColumn('name', fn ($q, $keyword) => $q->where('a.name', 'like', "%{$keyword}%"))
            ->filterColumn('account', fn ($q, $keyword) => $q->where(fn ($w) => $w->where('f.account_name', 'like', "%{$keyword}%")->orWhere('f.account_no', 'like', "%{$keyword}%")->orWhere('f.bank_name', 'like', "%{$keyword}%")))
            ->orderColumn('code', 'LENGTH(a.code) $1, a.code $1')
            ->orderColumn('name', 'a.name $1')
            ->orderColumn('account', 'f.account_name $1')
            ->orderColumn('status_badge', 'a.is_active $1')
            ->rawColumns(['account', 'status_badge'])
            ->make(true);
    }
}
