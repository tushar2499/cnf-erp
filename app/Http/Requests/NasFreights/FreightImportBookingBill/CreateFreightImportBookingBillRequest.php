<?php

namespace App\Http\Requests\NasFreights\FreightImportBookingBill;

use Illuminate\Foundation\Http\FormRequest;

class CreateFreightImportBookingBillRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        // The edit page loads another job's details from the create page.
        return $user && ($user->hasPermission('freight.import-booking-bill.create')
            || ($this->ajax() && $user->hasPermission('freight.import-booking-bill.edit')));
    }

    public function rules(): array
    {
        return [];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create import booking/job bills.');
    }
}
