<?php

namespace App\Http\Requests\NasFreights\FreightImportBookingBill;

use Illuminate\Foundation\Http\FormRequest;

class PrintFreightImportBookingBillRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('freight.import-booking-bill.print');
    }

    public function rules(): array
    {
        return [];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to print import booking/job bills.');
    }
}
