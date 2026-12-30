<?php

namespace App\Http\Requests\NasFreights\FreightExportBooking;

use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Enums\NasFreights\LookupTypeEnum;
use App\Models\NasFreights\NasFreightsCustomer;
use App\Models\NasFreights\NasFreightsFreightExportBooking;
use App\Models\NasFreights\NasFreightsLookup;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFreightExportBookingRequest extends FormRequest
{
    use ValidatesPartyReferences;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('freight.export-booking.edit');
    }

    public function rules(): array
    {
        return [
            'customer_id'           => ['required', NasFreightsCustomer::existsForBusiness(CustomerBusinessTypeEnum::EXPORT)],
            'booking_date'          => ['required', 'date'],
            // The booking's saved value stays valid after it left the list.
            'service_type'          => ['required', Rule::in([...NasFreightsFreightExportBooking::serviceTypes(), $this->route('exportBooking')->service_type])],
            'incoterms'             => ['nullable', 'string', Rule::in([...NasFreightsLookup::names(LookupTypeEnum::EXPORT_INCOTERM), $this->route('exportBooking')->incoterms])],
            'pol'                   => ['nullable', 'string', Rule::in([...NasFreightsLookup::names(LookupTypeEnum::EXPORT_POL), $this->route('exportBooking')->pol])],
            'pod'                   => ['nullable', 'string', Rule::in([...NasFreightsLookup::names(LookupTypeEnum::EXPORT_POD), $this->route('exportBooking')->pod])],
            'currency'              => ['nullable', 'string', 'max:10'],
            'exchange_rate'         => [
                Rule::requiredIf(fn () => ($this->input('currency') ?: 'BDT') !== 'BDT'),
                'nullable', 'numeric', 'decimal:0,3', 'min:0.001', 'max:9999999999.999',
            ],
            'export_booking_no'     => [
                'sometimes', 'required', 'string', 'max:255',
                Rule::unique('nas_freights_freight_export_bookings', 'export_booking_no')
                    ->ignore($this->route('exportBooking')),
                $this->partialNumberRule($this->route('exportBooking')),
            ],
            'party_bill_ref_no'                    => $this->partyBillRefNoRules($this->route('exportBooking')),
            'party_bill_date'                      => ['nullable', 'date'],
            'party_documents'                      => ['nullable', 'array', 'max:50'],
            'party_documents.*.party_invoice.no'   => $this->partyInvoiceNoRules($this->route('exportBooking')),
            'party_documents.*.party_invoice.date' => ['nullable', 'date'],
            'party_documents.*.export_bl.no'       => ['nullable', 'string', 'max:255'],
            'party_documents.*.export_bl.date'     => ['nullable', 'date'],
            'party_documents.*.hawb_hbl.no'        => ['nullable', 'string', 'max:255'],
            'party_documents.*.hawb_hbl.date'      => ['nullable', 'date'],
            'party_documents.*.exp.no'             => ['nullable', 'string', 'max:255'],
            'party_documents.*.exp.date'           => ['nullable', 'date'],
            'party_documents.*.shipping_bill.no'   => ['nullable', 'string', 'max:255'],
            'party_documents.*.shipping_bill.date' => ['nullable', 'date'],
            'lc_no'                                => ['nullable', 'string', 'max:255'],
            'hs_codes'                             => ['nullable', 'array', 'max:50'],
            'hs_codes.*'                           => ['nullable', 'string', 'max:50'],
            'items.*.package_qty'                  => ['nullable', 'integer', 'min:1', 'max:9999999'],
            'items.*.package_unit'                 => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return ['customer_id.exists' => 'The selected customer does not belong to Export.'] + $this->partyReferenceMessages();
    }

    /**
     * A partial job's number follows its parent's. A parent's new number must also leave a free number for
     * each of its partial jobs.
     */
    private function partialNumberRule(NasFreightsFreightExportBooking $booking): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($booking): void {
            if (! is_string($value) || $value === $booking->export_booking_no) {
                return;
            }

            if ($booking->isPartial()) {
                $fail('A partial job number cannot be changed. Change the parent job number.');

                return;
            }

            $renames = $booking->partialRenames($value);

            if ($renames->unique()->count() !== $renames->count()) {
                $fail('Two partial jobs would get the same number.');

                return;
            }

            $taken = NasFreightsFreightExportBooking::whereIn('export_booking_no', $renames->values())
                ->whereKeyNot([$booking->id, ...$renames->keys()])
                ->value('export_booking_no');

            if ($taken !== null) {
                $fail("Partial job number {$taken} is already used.");
            }
        };
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'export_booking_no'                    => 'Booking/Job No',
            'service_type'                         => 'Service Type/Mode',
            'pol'                                  => 'Port of Loading (POL)',
            'pod'                                  => 'Port of Discharge (POD)',
            'exchange_rate'                        => 'Exchange Rate',
            'party_bill_ref_no'                    => 'Party Bill Ref No',
            'party_bill_date'                      => 'Party Bill Ref Date',
            'party_documents'                      => 'Party Documents',
            'party_documents.*.party_invoice.no'   => 'Party Document :position Party Invoice No',
            'party_documents.*.party_invoice.date' => 'Party Document :position Party Invoice Date',
            'party_documents.*.export_bl.no'       => 'Party Document :position Export B/L No',
            'party_documents.*.export_bl.date'     => 'Party Document :position Export B/L Date',
            'party_documents.*.hawb_hbl.no'        => 'Party Document :position HAWB/HBL No',
            'party_documents.*.hawb_hbl.date'      => 'Party Document :position HAWB/HBL Date',
            'party_documents.*.exp.no'             => 'Party Document :position EXP No',
            'party_documents.*.exp.date'           => 'Party Document :position EXP Date',
            'party_documents.*.shipping_bill.no'   => 'Party Document :position S.B. No',
            'party_documents.*.shipping_bill.date' => 'Party Document :position S.B. Date',
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to edit freight export booking/jobs.');
    }
}
