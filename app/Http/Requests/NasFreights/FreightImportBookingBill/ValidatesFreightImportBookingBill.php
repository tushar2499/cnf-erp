<?php

namespace App\Http\Requests\NasFreights\FreightImportBookingBill;

use App\Models\Accounting\AccFund;
use App\Models\NasFreights\NasFreightsFreightImportBookingBill;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The bill form, the same for a new bill and a saved one.
 */
trait ValidatesFreightImportBookingBill
{
    public function rules(): array
    {
        // An inactive bank already saved on this bill stays selectable; any other bank must be active.
        $currentBankId = $this->currentBill()?->fund_id;

        return [
            'freight_booking_id' => ['required', 'integer', Rule::exists('nas_freights_freight_bookings', 'id')->where('branch_id', session('nas_freights_branch_id'))],
            'bill_prefix_ref'    => ['nullable', 'string', 'max:100'],
            'bill_prefix_job'    => ['nullable', 'string', 'max:100'],
            'bill_date'          => ['required', 'date'],
            'remarks'            => ['nullable', 'string'],
            'attention'          => ['nullable', 'string', 'max:150'],
            'designation'        => ['nullable', 'string', 'max:150'],
            'fund_id'            => ['nullable', 'integer', AccFund::existsRule('nas-freights')->where(
                fn ($query) => $query->where('is_active', true)->when($currentBankId, fn ($q) => $q->orWhere('id', $currentBankId))
            )],
            'currency'         => ['required', 'string', 'max:10'],
            'exchange_rate'    => ['exclude_if:currency,BDT', 'required', 'numeric', 'min:0.0001'],
            'items'            => ['required', 'array', 'min:1'],
            'items.*.name'     => ['required', 'string', 'max:255', 'distinct:ignore_case'],
            'items.*.quantity' => ['required', 'numeric', 'min:0'],
            'items.*.rate'     => ['required', 'numeric', 'min:0'],
            'items.*.note'     => ['nullable', 'string', 'max:500'],
            'vat_title'        => ['nullable', 'string', 'max:255'],
            'vat_amount'       => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * Only one bill of a job may be without a Bill Ref and a Job No, on create and on edit.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->has('freight_booking_id') || $this->filled('bill_prefix_ref') || $this->filled('bill_prefix_job')) {
                    return;
                }

                $anotherPlainBill = NasFreightsFreightImportBookingBill::where('freight_booking_id', $this->input('freight_booking_id'))
                    ->whereNull('bill_prefix_ref')
                    ->whereNull('bill_prefix_job')
                    ->when($this->currentBill(), fn ($query, $bill) => $query->whereKeyNot($bill->getKey()))
                    ->exists();

                if ($anotherPlainBill) {
                    $validator->errors()->add('bill_prefix', 'This job already has a bill. Enter a Bill Ref and/or Job No for this bill.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'freight_booking_id.required' => 'Select a booking/job.',
            'freight_booking_id.exists'   => 'The selected booking/job is not in this branch.',
            'bill_prefix_ref.max'         => 'The Bill Ref may not be longer than :max characters.',
            'bill_prefix_job.max'         => 'The Job No may not be longer than :max characters.',
            'fund_id.exists'              => 'The selected bank is not available. Choose an active bank or leave it blank.',
            'items.*.name.distinct'       => 'The bill item description ":input" is used more than once. Each description can be used only once in a bill.',
        ];
    }

    public function attributes(): array
    {
        return ['items.*.quantity' => 'quantity', 'items.*.rate' => 'rate'];
    }

    private function currentBill(): ?NasFreightsFreightImportBookingBill
    {
        return $this->route('freightImportBookingBill');
    }
}
