<?php

namespace App\Http\Requests\NasFreights\FreightImportBookingBill;

use Illuminate\Foundation\Http\FormRequest;

class EditFreightImportBookingBillRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('freight.import-booking-bill.edit');
    }

    public function rules(): array
    {
        return [];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to edit import booking/job bills.');
    }
}
