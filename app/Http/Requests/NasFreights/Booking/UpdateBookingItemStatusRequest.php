<?php

namespace App\Http\Requests\NasFreights\Booking;

use App\Enums\NasFreights\BookingItemStatusEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBookingItemStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('freight.booking.reject');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(BookingItemStatusEnum::class)],
            'reason' => ['nullable', Rule::requiredIf(fn () => in_array($this->input('status'), BookingItemStatusEnum::blockedValues(), true)), 'string', 'max:500'],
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
        abort(403, 'You do not have permission to reject or refund a cover van.');
    }
}
