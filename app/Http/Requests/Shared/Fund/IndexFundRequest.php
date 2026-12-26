<?php

namespace App\Http\Requests\Shared\Fund;

use App\Models\Accounting\AccFund;
use Illuminate\Validation\Rule;

class IndexFundRequest extends FundRequest
{
    protected function ability(): string
    {
        return 'list';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'fund_type' => ['nullable', Rule::in(AccFund::TYPES)],
            'status'    => ['nullable', Rule::in(['active', 'inactive'])],
        ];
    }
}
