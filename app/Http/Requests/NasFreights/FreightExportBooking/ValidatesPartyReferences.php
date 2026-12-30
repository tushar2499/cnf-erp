<?php

namespace App\Http\Requests\NasFreights\FreightExportBooking;

use App\Models\NasFreights\NasFreightsFreightExportBooking;
use App\Models\NasFreights\NasFreightsFreightExportBookingPartyInvoice;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\NestedRules;
use Illuminate\Validation\Rule;

/**
 * A Party Bill Ref No and a Party Invoice No are used once. A value the edited booking/job already
 * holds is not checked again, so duplicates saved before this rule still save while unchanged.
 * A parent job and its partial jobs may hold the same values.
 */
trait ValidatesPartyReferences
{
    /**
     * @return array<int, mixed>
     */
    protected function partyBillRefNoRules(?NasFreightsFreightExportBooking $booking = null): array
    {
        $rules = ['nullable', 'string', 'max:255'];
        $number = $this->comparableNumber($this->input('party_bill_ref_no'));

        if ($number !== $this->comparableNumber($booking?->party_bill_ref_no)) {
            $rules[] = Rule::unique(NasFreightsFreightExportBooking::class, 'party_bill_ref_no')
                ->ignore($booking)
                ->whereNotIn('id', $booking?->familyIds() ?? []);
        }

        return $rules;
    }

    /**
     * Party Documents that are identical in every field are saved once, so they count as one use.
     */
    protected function partyInvoiceNoRules(?NasFreightsFreightExportBooking $booking = null): NestedRules
    {
        $typed = $this->invoiceNumberCounts(
            collect((array) $this->input('party_documents', []))
                ->unique(fn (mixed $partyDocument) => json_encode($partyDocument))
                ->map(fn (mixed $partyDocument) => data_get($partyDocument, 'party_invoice.no'))
        );
        $saved = $booking && $typed->isNotEmpty()
            ? $this->invoiceNumberCounts($booking->partyInvoices->pluck('invoice_no'))
            : collect();
        $familyIds = $booking?->familyIds() ?? [];

        return Rule::forEach(function (mixed $value) use ($familyIds, $saved, $typed): array {
            $rules = ['nullable', 'string', 'max:255', 'required_with:party_documents.*.party_invoice.date'];
            $number = $this->comparableNumber($value);

            if ($number === '') {
                return $rules;
            }

            $timesSaved = $saved->get($number, 0);

            if ($timesSaved === 0) {
                $rules[] = Rule::unique(NasFreightsFreightExportBookingPartyInvoice::class, 'invoice_no')
                    ->whereNotIn('export_booking_id', $familyIds);
            }

            if ($typed->get($number, 0) > max(1, $timesSaved)) {
                $rules[] = fn (string $attribute, mixed $value, Closure $fail) => $fail(':attribute ":input" is repeated in this booking/job.');
            }

            return $rules;
        });
    }

    /**
     * @return array<string, string>
     */
    protected function partyReferenceMessages(): array
    {
        return [
            'party_bill_ref_no.unique'                  => 'Party Bill Ref No ":input" is already used.',
            'party_documents.*.party_invoice.no.unique' => ':attribute ":input" is already used.',
        ];
    }

    /**
     * @return Collection<string, int>
     */
    private function invoiceNumberCounts(Collection $numbers): Collection
    {
        return $numbers->map(fn (mixed $number) => $this->comparableNumber($number))->filter()->countBy();
    }

    /**
     * Trimmed and lower case, the way the database collation compares.
     */
    private function comparableNumber(mixed $number): string
    {
        return is_scalar($number) ? mb_strtolower(Str::trim((string) $number)) : '';
    }
}
