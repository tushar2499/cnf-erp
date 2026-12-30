<?php

namespace App\Http\Requests\NasFreights\Booking;

use Illuminate\Foundation\Http\FormRequest;

class CorrectBookingItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('freight.booking.correct');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'customer_rate'        => ['required', 'numeric', 'min:0'],
            'supplier_rate'        => ['required', 'numeric', 'min:0'],
            'demurrage_days'       => ['required', 'integer', 'min:0'],
            'cus_demurrage_charge' => ['required', 'numeric', 'min:0'],
            'sup_demurrage_charge' => ['required', 'numeric', 'min:0'],
            'challan_no'           => ['nullable', 'string', 'max:255'],
            'reason'               => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['reason.required' => 'Write the reason.'];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to correct a billed cover van.');
    }
}
