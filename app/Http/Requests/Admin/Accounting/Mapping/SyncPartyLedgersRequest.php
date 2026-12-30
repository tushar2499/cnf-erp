<?php

namespace App\Http\Requests\Admin\Accounting\Mapping;

use App\Services\Accounting\PartyLedgerService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncPartyLedgersRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('admin.accounting.mapping.edit');
    }

    /**
     * "after_id" is the last customer of the previous batch; empty starts from the oldest customer. "business" is only
     * for a company that is split into businesses.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $businesses = array_keys(PartyLedgerService::businessTypes((string) $this->input('company')));

        return [
            'company'  => ['required', 'string', Rule::in(PartyLedgerService::companySlugs('customer'))],
            'business' => $businesses === [] ? ['prohibited'] : ['required', 'string', Rule::in($businesses)],
            'after_id' => ['nullable', 'integer', 'min:0'],
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to edit transaction mappings.');
    }
}
