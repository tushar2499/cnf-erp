<?php

namespace App\Http\Requests\Shared\Fund;

class DestroyFundRequest extends FundRequest
{
    protected function ability(): string
    {
        return 'delete';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $this->ownFund();

        return [];
    }
}
