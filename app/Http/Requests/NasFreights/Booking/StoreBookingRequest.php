<?php

namespace App\Http\Requests\NasFreights\Booking;

use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Models\NasFreights\NasFreightsCustomer;
use Illuminate\Foundation\Http\FormRequest;

class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('freight.booking.create');
    }

    public function rules(): array
    {
        return [
            'booking_prefix'        => ['required'],
            'sales_type'            => ['required'],
            'job_date'              => ['required', 'date'],
            'customer_id'           => ['required', NasFreightsCustomer::existsForBusiness(CustomerBusinessTypeEnum::TRANSPORT)],
            'delivery_date'         => ['required', 'date'],
            'cover_van_no'          => ['required', 'string'],
            'items'                 => ['required', 'array', 'min:1'],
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
        abort(403, 'You do not have permission to create bookings.');
    }
}
