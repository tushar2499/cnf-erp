<?php

namespace App\Http\Requests\NasFreights\FreightImportBookingExpense;

use App\Models\NasFreights\NasFreightsFreightBooking;
use Illuminate\Foundation\Http\FormRequest;

class EditFreightImportBookingExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $booking = $this->route('freightBooking');

        return (bool) $this->user()?->hasPermission(
            NasFreightsFreightBooking::expensePermission($booking->expenses()->exists())
        );
    }

    public function rules(): array
    {
        return [];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to manage import booking/job expenses.');
    }
}
