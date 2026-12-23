<?php

namespace App\Http\Requests\NasFreights\FreightImportBooking;

use Illuminate\Foundation\Http\FormRequest;

class CreateFreightImportBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        // A job made from an RFQ also needs the right to convert RFQs.
        return $user && $user->hasPermission('freight.import-booking.create')
            && (! $this->route('rfq') || $user->hasPermission('freight.rfq.convert'));
    }

    public function rules(): array
    {
        return [];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create freight import bookings.');
    }
}
