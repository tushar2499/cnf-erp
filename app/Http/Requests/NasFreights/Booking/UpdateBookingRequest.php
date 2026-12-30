<?php

namespace App\Http\Requests\NasFreights\Booking;

use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Models\NasFreights\NasFreightsCustomer;
use Illuminate\Foundation\Http\FormRequest;

class UpdateBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('freight.booking.edit');
    }

    public function rules(): array
    {
        // Rejected and refunded vans are not posted, so a booking may be saved with none left to post.
        $hasBlockedVan = $this->route('booking')->items()->get()->contains->isBlocked();

        return [
            'booking_prefix'        => ['required'],
            'sales_type'            => ['required'],
            'job_date'              => ['required', 'date'],
            'customer_id'           => ['required', NasFreightsCustomer::existsForBusiness(CustomerBusinessTypeEnum::TRANSPORT)],
            'delivery_date'         => ['required', 'date'],
            'cover_van_no'          => ['required', 'string'],
            'items'                 => $hasBlockedVan ? ['nullable', 'array'] : ['required', 'array', 'min:1'],
            'products'              => ['nullable', 'array'],
            'products.*.goods_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return ['customer_id.exists' => 'The selected customer does not belong to Transport.'];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to edit bookings.');
    }
}
