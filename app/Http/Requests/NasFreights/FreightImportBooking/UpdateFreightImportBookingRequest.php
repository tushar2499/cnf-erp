<?php

namespace App\Http\Requests\NasFreights\FreightImportBooking;

use App\Models\NasFreights\NasFreightsImportMoneyReceiptAllocation;
use App\Models\NasFreights\NasFreightsRfq;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateFreightImportBookingRequest extends FormRequest
{
    use ValidatesFreightImportBooking {
        rules as jobRules;
    }

    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('freight.import-booking.edit');
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to edit freight import bookings.');
    }

    public function rules(): array
    {
        return $this->jobRules() + ['rfq_id' => $this->rfqRules()];
    }

    /**
     * A new link must be a Win import RFQ of the active branch. The saved link stays, whatever its RFQ became since.
     *
     * @return list<mixed>
     */
    private function rfqRules(): array
    {
        $rules = ['bail', 'nullable', 'integer'];

        if ($this->changesRfq()) {
            $rules[] = function (string $attribute, mixed $value, Closure $fail): void {
                if (! NasFreightsRfq::winImport((int) session('nas_freights_branch_id'))->whereKey($value)->exists()) {
                    $fail('Select a Win import RFQ.');
                }
            };
        }

        return $rules;
    }

    /**
     * Bills and money receipts follow the job's customer, so changing the RFQ never moves such a job to another one.
     *
     * @return list<Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $this->changesRfq()) {
                return;
            }

            $job = $this->route('freightBooking');
            // The customer the save would leave: the new RFQ's, or else the one sent.
            $customer = NasFreightsRfq::whereKey($this->integer('rfq_id'))->value('customer_id') ?? $this->integer('customer_id');

            if ((int) $customer !== (int) $job->customer_id
                && ($job->bills()->exists() || NasFreightsImportMoneyReceiptAllocation::where('booking_id', $job->id)->exists())) {
                $validator->errors()->add('rfq_id', 'This job has a bill or money receipt, so its customer cannot change.');
            }
        }];
    }

    private function changesRfq(): bool
    {
        return $this->has('rfq_id') && (int) $this->input('rfq_id') !== (int) $this->route('freightBooking')->rfq_id;
    }
}
