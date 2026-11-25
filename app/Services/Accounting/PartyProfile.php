<?php

namespace App\Services\Accounting;

use App\Models\Chevron\ChevronCustomer;
use App\Models\Company;

/**
 * A read-only profile of the party behind a ledger, for the preview panel on the customer ledger page.
 * Every field is listed by name on purpose: the customer row also holds secrets (the portal password hash)
 * that must never be sent to the browser.
 */
class PartyProfile
{
    /**
     * Null when the customer no longer exists or the company has no profile.
     *
     * @return array{name: string, reference: ?string, status: ?string, sections: list<array{title: string, rows: list<array{label: string, value: ?string}>}>}|null
     */
    public function customer(Company $company, int $partyId): ?array
    {
        return match ($company->slug) {
            'chevron-lines' => $this->chevronCustomer($partyId),
            default         => null,
        };
    }

    /**
     * @return array{name: string, reference: ?string, status: ?string, sections: list<array{title: string, rows: list<array{label: string, value: ?string}>}>}|null
     */
    private function chevronCustomer(int $id): ?array
    {
        $customer = ChevronCustomer::find($id);
        if (! $customer) {
            return null;
        }

        $branch = $customer->branch_id ? $customer->branch?->name : null;

        return [
            'name'      => (string) $customer->name,
            'reference' => $customer->customer_id,
            'status'    => $customer->status,
            'sections'  => [
                $this->section('Contact', [
                    'Owner'          => $customer->owner_name,
                    'Contact person' => $customer->contact_person_details,
                    'Phone'          => $customer->phone,
                    'Mobile'         => $customer->mobile,
                    'Fax'            => $customer->fax,
                    'Email'          => $customer->email,
                    'Sales person'   => $customer->sales_person,
                ]),
                $this->section('Address', [
                    'Address'     => $customer->address,
                    'City'        => $customer->city,
                    'District'    => $customer->district,
                    'Division'    => $customer->division,
                    'Region'      => $customer->region,
                    'Country'     => $customer->country,
                    'Postal code' => $customer->postal_code,
                ]),
                $this->section('Tax and identity', [
                    ($customer->identity_type ?: 'TIN / BIN / NID') => $customer->tin_bin_nid,
                    'VAT ID'                                        => $customer->vat_id,
                    'Tax scope'                                     => $customer->taxscope,
                ]),
                $this->section('Credit and payment', [
                    'Branch'           => $branch,
                    'Pay type'         => $customer->pay_type,
                    'Credit limit'     => $this->money($customer->credit_limit),
                    'Limit days'       => $this->number($customer->limit_days),
                    'Maturity days'    => $this->number($customer->maturity_days),
                    'Security deposit' => $this->money($customer->security_deposit),
                    'Advance balance'  => $this->money($customer->advance_balance),
                    'Discount'         => $this->money($customer->discount),
                    'Commission'       => $this->money($customer->commission),
                ]),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $values  label => value
     * @return array{title: string, rows: list<array{label: string, value: ?string}>}
     */
    private function section(string $title, array $values): array
    {
        $rows = [];
        foreach ($values as $label => $value) {
            $rows[] = ['label' => (string) $label, 'value' => $value === null || $value === '' ? null : (string) $value];
        }

        return ['title' => $title, 'rows' => $rows];
    }

    private function money(mixed $value): ?string
    {
        return $value === null ? null : number_format((float) $value, 2);
    }

    private function number(mixed $value): ?string
    {
        return $value === null ? null : number_format((float) $value);
    }
}
