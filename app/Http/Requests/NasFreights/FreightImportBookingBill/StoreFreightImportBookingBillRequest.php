<?php

namespace App\Http\Requests\NasFreights\FreightImportBookingBill;

use Illuminate\Foundation\Http\FormRequest;

class StoreFreightImportBookingBillRequest extends FormRequest
{
    use ValidatesFreightImportBookingBill;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('freight.import-booking-bill.create');
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create import booking/job bills.');
    }
}
