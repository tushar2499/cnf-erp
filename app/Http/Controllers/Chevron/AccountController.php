<?php

namespace App\Http\Controllers\Chevron;

use App\Enums\Activity\AccountActivityEnum;
use App\Enums\Activity\ActivityLogNameEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chevron\Account\DestroyAccountRequest;
use App\Http\Requests\Chevron\Account\IndexAccountRequest;
use App\Http\Requests\Chevron\Account\StoreAccountRequest;
use App\Http\Requests\Chevron\Account\UpdateAccountRequest;
use App\Models\Chevron\ChevronAccount;
use App\Services\ActivityLogService;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class AccountController extends Controller
{
    public function __construct(private ActivityLogService $activityLogService) {}

    public function index(IndexAccountRequest $request)
    {
        if ($request->ajax()) {
            return DataTables::of(ChevronAccount::query())
                ->addIndexColumn()
                ->addColumn('status_badge', fn ($r) => $r->is_active
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-danger">Inactive</span>')
                ->addColumn('action', function ($r) use ($request) {
                    $html = '';

                    if ($request->user()->hasPermission('cnf.account.edit')) {
                        $html .= '<button class="btn btn-sm btn-outline-primary btn-edit"
                            data-id="'.$r->id.'"
                            data-account_no="'.e($r->account_no).'"
                            data-account_name="'.e($r->account_name).'"
                            data-bank_name="'.e($r->bank_name).'"
                            data-branch_name="'.e($r->branch_name).'"
                            data-account_type="'.e($r->account_type).'"
                            data-is_active="'.(int) $r->is_active.'">
                            <i class="fa fa-edit"></i>
                        </button> ';
                    }

                    if ($request->user()->hasPermission('cnf.account.delete')) {
                        $html .= '<button class="btn btn-sm btn-outline-danger btn-delete"
                            data-url="'.route('chevron.settings.accounts.destroy', $r->id).'"
                            data-name="'.e($r->account_no).' — '.e($r->account_name).'">
                            <i class="fa fa-trash"></i>
                        </button>';
                    }

                    return $html;
                })
                ->rawColumns(['status_badge', 'action'])
                ->make(true);
        }

        return view('chevron.settings.accounts.index', [
            'accountTypes' => ChevronAccount::accountTypes(),
        ]);
    }

    public function store(StoreAccountRequest $request)
    {
        $account = ChevronAccount::create([
            'account_no'   => $request->account_no,
            'account_name' => $request->account_name,
            'bank_name'    => $request->bank_name,
            'branch_name'  => $request->branch_name,
            'account_type' => $request->account_type,
            'is_active'    => $request->boolean('is_active', true),
            'created_by'   => auth()->id(),
            'updated_by'   => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_ACCOUNT,
            description: AccountActivityEnum::CREATE->value.': '.$account->account_name,
            subject: $account,
            additionalProperties: ['attributes' => $this->activityLogService->values($account)],
            event: AccountActivityEnum::CREATE->name,
        );

        return response()->json(['message' => 'Account created successfully.']);
    }

    public function update(UpdateAccountRequest $request, ChevronAccount $account)
    {
        $original = $account->getRawOriginal();

        $account->update([
            'account_no'   => $request->account_no,
            'account_name' => $request->account_name,
            'bank_name'    => $request->bank_name,
            'branch_name'  => $request->branch_name,
            'account_type' => $request->account_type,
            'is_active'    => $request->boolean('is_active', true),
            'updated_by'   => auth()->id(),
        ]);

        $this->activityLogService->log(
            logName: ActivityLogNameEnum::CHEVRON_ACCOUNT,
            description: AccountActivityEnum::UPDATE->value.': '.$account->account_name,
            subject: $account,
            additionalProperties: $this->activityLogService->changes($account, $original),
            event: AccountActivityEnum::UPDATE->name,
        );

        return response()->json(['message' => 'Account updated successfully.']);
    }

    public function destroy(DestroyAccountRequest $request, ChevronAccount $account)
    {
        DB::transaction(function () use ($account) {
            $this->activityLogService->log(
                logName: ActivityLogNameEnum::CHEVRON_ACCOUNT,
                description: AccountActivityEnum::DELETE->value.': '.$account->account_name,
                subject: $account,
                additionalProperties: ['old' => $this->activityLogService->values($account)],
                event: AccountActivityEnum::DELETE->name,
            );

            $account->delete();
        });

        return response()->json(['message' => 'Account deleted.']);
    }
}
