<?php

namespace App\Http\Requests\NasFreights\FreightExportBooking;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFreightExportBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('freight.export-booking.edit');
    }

    public function rules(): array
    {
        return [
            'customer_id'           => ['required', 'exists:nas_freights_customers,id'],
            'booking_date'          => ['required', 'date'],
            'service_type'          => ['required'],
            'currency'              => ['nullable', 'string', 'max:10'],
            'exchange_rate'         => [
                Rule::requiredIf(fn () => ($this->input('currency') ?: 'BDT') !== 'BDT'),
                'nullable', 'numeric', 'decimal:0,3', 'min:0.001', 'max:9999999999.999',
            ],
            'export_booking_no'     => [
                'sometimes', 'required', 'string', 'max:255',
                Rule::unique('nas_freights_freight_export_bookings', 'export_booking_no')
                    ->ignore($this->route('exportBooking')),
            ],
            'party_bill_ref_no'     => ['nullable', 'string', 'max:255'],
            'party_bill_date'       => ['nullable', 'date'],
            'party_invoices'        => ['nullable', 'array', 'max:50'],
            'party_invoices.*.no'   => ['nullable', 'string', 'max:255', 'required_with:party_invoices.*.date'],
            'party_invoices.*.date' => ['nullable', 'date'],
            'export_bls'            => ['nullable', 'array', 'max:50'],
            'export_bls.*.no'       => ['nullable', 'string', 'max:255'],
            'export_bls.*.date'     => ['nullable', 'date'],
            'hawb_hbls'             => ['nullable', 'array', 'max:50'],
            'hawb_hbls.*.no'        => ['nullable', 'string', 'max:255'],
            'hawb_hbls.*.date'      => ['nullable', 'date'],
            'exps'                  => ['nullable', 'array', 'max:50'],
            'exps.*.no'             => ['nullable', 'string', 'max:255'],
            'exps.*.date'           => ['nullable', 'date'],
            'shipping_bills'        => ['nullable', 'array', 'max:50'],
            'shipping_bills.*.no'   => ['nullable', 'string', 'max:255'],
            'shipping_bills.*.date' => ['nullable', 'date'],
            'lc_no'                 => ['nullable', 'string', 'max:255'],
            'hs_codes'              => ['nullable', 'array', 'max:50'],
            'hs_codes.*'            => ['nullable', 'string', 'max:50'],
            'items.*.package_qty'   => ['nullable', 'integer', 'min:1', 'max:9999999'],
            'items.*.package_unit'  => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'export_booking_no'     => 'Booking/Job No',
            'exchange_rate'         => 'Exchange Rate',
            'party_bill_ref_no'     => 'Party Bill Ref No',
            'party_bill_date'       => 'Party Bill Ref Date',
            'party_invoices.*.no'   => 'Party Invoice No',
            'party_invoices.*.date' => 'Party Invoice Date',
            'export_bls.*.no'       => 'Export B/L No',
            'export_bls.*.date'     => 'Export B/L Date',
            'hawb_hbls.*.no'        => 'HAWB/HBL No',
            'hawb_hbls.*.date'      => 'HAWB/HBL Date',
            'exps.*.no'             => 'EXP No',
            'exps.*.date'           => 'EXP Date',
            'shipping_bills.*.no'   => 'S.B. No',
            'shipping_bills.*.date' => 'S.B. Date',
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to edit freight export booking/jobs.');
    }
}
