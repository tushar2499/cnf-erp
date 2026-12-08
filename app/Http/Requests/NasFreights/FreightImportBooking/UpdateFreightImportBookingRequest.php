<?php

namespace App\Http\Requests\NasFreights\FreightImportBooking;

use Illuminate\Foundation\Http\FormRequest;

class UpdateFreightImportBookingRequest extends FormRequest
{
    use ValidatesFreightImportBooking;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('freight.import-booking.edit');
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to edit freight import bookings.');
    }
}
