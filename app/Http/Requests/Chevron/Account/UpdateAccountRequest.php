<?php

namespace App\Http\Requests\Chevron\Account;

use App\Models\Chevron\ChevronAccount;
use App\Models\Company;
use App\Observers\ChevronCustomerObserver;
use App\Services\Accounting\PartyLedgerService;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('cnf.account.edit');
    }

    public function rules(): array
    {
        $accountId = $this->route('account')?->id;

        return [
            'account_no'   => ['required', 'string', 'max:100', 'unique:chevron_accounts,account_no,'.$accountId],
            'account_name' => ['required', 'string', 'max:255'],
            'bank_name'    => ['nullable', 'string', 'max:255'],
            'branch_name'  => ['nullable', 'string', 'max:255'],
            'account_type' => ['required', 'string'],
            'is_active'    => ['sometimes', 'boolean'],
        ];
    }

    /**
     * A fund whose ledger already has entries keeps its type: the ledger cannot move to the other group.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $fund = $this->route('account');
            $newType = $this->input('account_type');
            if (! $fund instanceof ChevronAccount || ! is_string($newType) || $newType === $fund->account_type || $validator->errors()->has('account_type')) {
                return;
            }

            $company = Company::where('slug', ChevronCustomerObserver::COMPANY_SLUG)->first();
            $blocker = $company ? app(PartyLedgerService::class)->fundTypeChangeBlocker($company, $fund, $newType) : null;
            if ($blocker) {
                $validator->errors()->add('account_type', $blocker);
            }
        }];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to edit accounts.');
    }
}
