<?php

namespace App\Http\Requests\NasFreights\Rfq;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRfqRequest extends FormRequest
{
    use ValidatesRfq;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('freight.rfq.edit');
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to edit RFQs.');
    }
}
