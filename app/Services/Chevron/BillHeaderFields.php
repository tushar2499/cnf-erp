<?php

namespace App\Services\Chevron;

use App\Helpers\NumberHelper;
use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronJob;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * The information the headers of the bill prints show (context/plans/040): the one list of those fields, which of
 * the 16 prints (General and the 15 formats) show each one, and the check that says what a bill would print blank.
 *
 * A bill keeps no copy of its job's values (context/plans/131). The prints read them live: by the bill's own names
 * (`source` bill, see ChevronBill::FROM_JOB, with the OPC/IV/BC/IC and HS Code that are typed on the bill), or from the
 * job itself (`source` job). The party name and address come from the bill's customer, else the job (`source` party,
 * context/plans/043). `tests/Feature/Chevron/BillHeaderFieldsTest` reads the print views and fails when this list and
 * the views differ.
 */
final class BillHeaderFields
{
    /** The end of a part job's number, which an HBL/HAWB No copied from the parent job can carry. */
    private const PART_SUFFIX = '/_PJ\d*$/i';

    /** The job columns a bill reads, which a partial job takes from its parent when its own is blank (context/plans/094). */
    private const JOB_FROM_PARENT = [
        'supplier_id'                => 'number',
        'goods_name'                 => 'text',
        'mate_code'                  => 'text',
        'po_no'                      => 'text',
        'pack_quantity'              => 'number',
        'gross_weight'               => 'number',
        'net_weight'                 => 'number',
        'chargeable_weight'          => 'number',
        'lc_no'                      => 'text',
        'lca_no'                     => 'text',
        'be_no'                      => 'text',
        'be_date'                    => 'date',
        'hbi_hawb_no'                => 'text',
        'invoice_no'                 => 'text',
        'invoice_date'               => 'date',
        'bl_no'                      => 'text',
        'mbl_mawb_no'                => 'text',
        'bl_date'                    => 'date',
        'delivery_date'              => 'date',
        'assessable_value'           => 'number',
        'invoice_value_1'            => 'number',
        'invoice_value_2'            => 'number',
        'currency_type'              => 'text',
        'currency_rate'              => 'number',
        'copy_doc_received_date'     => 'date',
        'original_doc_received_date' => 'date',
        'etb_date'                   => 'date',
        'arrived_date'               => 'date',
        'berthing_date'              => 'date',
        'no_of_container'            => 'text',
        'duty_amount'                => 'number',
    ];

    /**
     * A blank column stays blank when this other one, printed in its place, is filled: the own number or date of the
     * part job must not be hidden by the parent's.
     */
    private const JOB_STAND_INS = [
        'bl_no'         => 'mbl_mawb_no',
        'mbl_mawb_no'   => 'bl_no',
        'berthing_date' => 'etb_date',
    ];

    /** The unit column that goes with a value taken over. */
    private const UNITS = [
        'pack_quantity' => 'pack_unit',
        'gross_weight'  => 'gross_weight_unit',
    ];

    /** The fields the check looks at, in the order of the General header table, then the fields only other formats print. */
    public static function fields(): array
    {
        return [
            ['key' => 'party_name', 'label' => 'Party Name', 'source' => 'party', 'kind' => 'text', 'jobLabel' => 'Party Name', 'printedBy' => self::every()],
            ['key' => 'party_address', 'label' => 'Address', 'source' => 'party', 'kind' => 'text', 'jobLabel' => 'Party Address', 'printedBy' => self::every(), 'wide' => true],
            ['key' => 'lc_no', 'label' => 'L.C No', 'source' => 'bill', 'kind' => 'text', 'jobLabel' => 'LC No', 'printedBy' => self::every(), 'extra' => 'lc_ref'],
            ['key' => 'goods_description', 'label' => 'Description of Goods', 'source' => 'bill', 'kind' => 'text', 'jobLabel' => 'Goods Name', 'printedBy' => self::every(), 'wide' => true],
            ['key' => 'po_no', 'label' => 'P/O No', 'source' => 'bill', 'kind' => 'text', 'jobLabel' => 'PO No', 'printedBy' => ['general', 'bat', 'padma', 'syngenta']],
            ['key' => 'original_doc_received_date', 'label' => 'Origin. Doc. Rec Date', 'source' => 'job', 'kind' => 'date', 'jobLabel' => 'Original Doc. Received Date', 'printedBy' => ['general', 'healthcare-group']],
            ['key' => 'mate_code', 'label' => 'Mate Code', 'source' => 'bill', 'kind' => 'text', 'jobLabel' => 'Mate Code', 'printedBy' => ['general', 'padma', 'syngenta']],
            ['key' => 'etb_date', 'label' => 'ETB Date', 'source' => 'job', 'kind' => 'date', 'jobLabel' => 'ETB Date', 'printedBy' => ['general', 'aristopharma', 'dbl-pharma', 'healthcare-group', 'nevian', 'syngenta']],
            ['key' => 'quantity', 'label' => 'Quantity', 'source' => 'bill', 'kind' => 'number', 'jobLabel' => 'Pack Quantity', 'printedBy' => self::every(), 'unit' => 'quantity_unit', 'unitDefault' => ''],
            ['key' => 'delivery_date', 'label' => 'Delivery Date', 'source' => 'bill', 'kind' => 'date', 'jobLabel' => 'Delivery Date', 'printedBy' => self::except(['bat', 'dhaka-ice-cream', 'everest', 'padma', 'radiant', 'reckitt', 'renata', 'smc'])],
            ['key' => 'gross_weight', 'label' => 'Weight', 'source' => 'bill', 'kind' => 'number', 'jobLabel' => 'Gross Weight', 'printedBy' => self::except(['smc']), 'unit' => 'gross_weight_unit', 'unitDefault' => 'KG'],
            ['key' => 'invoice_no', 'label' => 'Invoice No', 'source' => 'bill', 'kind' => 'text', 'jobLabel' => 'Invoice No', 'printedBy' => self::every()],
            ['key' => 'bl_no', 'label' => 'MAWB. B.L No', 'source' => 'bill', 'kind' => 'text', 'jobLabel' => 'B/L No', 'printedBy' => self::every(), 'fallback' => 'bl_ref'],
            ['key' => 'invoice_date', 'label' => 'Invoice Date', 'source' => 'bill', 'kind' => 'date', 'jobLabel' => 'Invoice Date', 'printedBy' => self::except(['beximco', 'nuvista'])],
            ['key' => 'be_no', 'label' => 'B.E No', 'source' => 'bill', 'kind' => 'text', 'jobLabel' => 'B/E No', 'printedBy' => self::every()],
            ['key' => 'invoice_value', 'label' => 'Invoice Value', 'source' => 'bill', 'kind' => 'number', 'jobLabel' => 'Invoice Value', 'printedBy' => self::except(['aristopharma', 'dhaka-ice-cream', 'padma', 'radiant', 'reckitt'])],
            ['key' => 'be_date', 'label' => 'B.E Date', 'source' => 'bill', 'kind' => 'date', 'jobLabel' => 'B/E Date', 'printedBy' => self::every()],
            ['key' => 'currency_type', 'label' => 'Currency', 'source' => 'bill', 'kind' => 'text', 'jobLabel' => 'Currency', 'printedBy' => ['general', 'bat', 'beximco', 'dbl-pharma', 'everest', 'healthcare-group', 'nevian', 'nuvista', 'renata', 'smc', 'syngenta']],
            ['key' => 'currency_rate', 'label' => 'Currency Rate', 'source' => 'bill', 'kind' => 'number', 'jobLabel' => 'Exchange Rate', 'printedBy' => ['general', 'dbl-pharma', 'everest', 'healthcare-group', 'nevian', 'renata', 'smc', 'syngenta'], 'rate' => true],
            ['key' => 'assessable_value', 'label' => 'Assessable Value', 'source' => 'bill', 'kind' => 'number', 'jobLabel' => 'Assessable Value', 'printedBy' => self::except(['bat'])],
            ['key' => 'invoice_value_bdt', 'label' => 'Invoice Value BDT', 'source' => 'bill', 'kind' => 'number', 'jobLabel' => 'Exchange Rate', 'printedBy' => self::except(['bat', 'beximco', 'everest', 'nuvista'])],
            ['key' => 'net_weight', 'label' => 'Net Weight', 'source' => 'job', 'kind' => 'number', 'jobLabel' => 'Net Weight', 'printedBy' => ['beximco', 'nuvista', 'smc'], 'unit' => 'gross_weight_unit', 'unitDefault' => 'KG'],
            ['key' => 'no_of_container', 'label' => 'No. of Containers', 'source' => 'job', 'kind' => 'text', 'jobLabel' => 'No of Container', 'printedBy' => ['bat', 'beximco', 'nuvista', 'syngenta']],
            // Typed on the bill form only, so a missing one points there (context/plans/051)
            ['key' => 'opc_iv_bc_ic', 'label' => 'OPC/IV/BC/IC', 'source' => 'bill', 'kind' => 'text', 'jobLabel' => null, 'formLabel' => 'OPC/IV/BC/IC', 'printedBy' => ['beximco', 'nuvista']],
            ['key' => 'hs_code', 'label' => 'HS Code', 'source' => 'bill', 'kind' => 'text', 'jobLabel' => null, 'formLabel' => 'HS Code', 'printedBy' => ['beximco', 'nuvista']],
            ['key' => 'lca_no', 'label' => 'L.C.A.F No', 'source' => 'job', 'kind' => 'text', 'jobLabel' => 'LCA No', 'printedBy' => ['beximco', 'nuvista']],
            ['key' => 'duty_amount', 'label' => 'Customs Duty BDT', 'source' => 'job', 'kind' => 'number', 'jobLabel' => 'Duty/CD @', 'printedBy' => ['beximco', 'nuvista']],
            ['key' => 'copy_doc_received_date', 'label' => 'Origin. Doc. Rec Date', 'source' => 'job', 'kind' => 'date', 'jobLabel' => 'Copy Doc. Received Date', 'printedBy' => ['aristopharma', 'dbl-pharma', 'nevian', 'syngenta']],
            ['key' => 'arrived_date', 'label' => 'Arrived Date', 'source' => 'job', 'kind' => 'date', 'jobLabel' => 'Arrived Date', 'printedBy' => ['dbl-pharma', 'healthcare-group', 'nevian']],
            ['key' => 'berthing_date', 'label' => 'Berthing Date', 'source' => 'job', 'kind' => 'date', 'jobLabel' => 'Berthing Date', 'printedBy' => ['nevian', 'syngenta'], 'fallback' => 'etb_date'],
            // The Healthcare shipment reference (context/plans/152). Beximco names a supplier only when the job has one,
            // so a blank one is not missing there (context/plans/113).
            ['key' => 'supplier', 'label' => 'Supplier/Export Name', 'source' => 'job', 'kind' => 'text', 'jobLabel' => 'Supplier', 'printedBy' => ['beximco', 'healthcare-group'], 'optionalFor' => ['beximco']],
            // The job form has no B/L Date box, so a missing one points nowhere
            ['key' => 'bl_date', 'label' => 'B.L Date', 'source' => 'bill', 'kind' => 'date', 'jobLabel' => null, 'printedBy' => ['healthcare-group']],
            ['key' => 'chargeable_weight', 'label' => 'Chargeable Weight', 'source' => 'job', 'kind' => 'number', 'jobLabel' => 'Chargeable Weight', 'printedBy' => ['healthcare-group'], 'unit' => 'gross_weight_unit', 'unitDefault' => 'KG'],
        ];
    }

    /**
     * The job as a bill reads it: a copy of a partial job with the parent's values where its own are blank. Any other
     * job comes back as it is. The copy is for showing only and is never saved.
     */
    public static function jobWithParentValues(ChevronJob $job): ChevronJob
    {
        if (! $job->isPartial() || ! $job->parent) {
            return $job;
        }

        $shown = clone $job;
        $parent = $job->parent->getAttributes();

        foreach (self::JOB_FROM_PARENT as $column => $kind) {
            $standIn = self::JOB_STAND_INS[$column] ?? null;

            if (! self::isBlank($kind, $job->{$column}) || self::isBlank($kind, $parent[$column] ?? null)) {
                continue;
            }

            if ($standIn && ! self::isBlank($kind, $job->{$standIn})) {
                continue;
            }

            $shown->{$column} = $parent[$column];

            if (isset(self::UNITS[$column])) {
                $shown->{self::UNITS[$column]} = $parent[self::UNITS[$column]] ?? null;
            }
        }

        return $shown;
    }

    /**
     * The bill as a print shows it: a copy that reads the job of this print, with the parent's values on a partial job
     * and the B/L number and address the format prints. The copy is for showing only and is never saved.
     */
    public static function forPrint(ChevronBill $bill, string $format = BillFormats::GENERAL): ChevronBill
    {
        $shown = clone $bill;

        if ($bill->job) {
            $job = clone self::jobWithParentValues($bill->job);
            $job->bl_no = self::printedBlNo($job, $format);
            $shown->setRelation('job', $job);
        }

        // Reckitt prints the address typed on the job, as one customer can have several (context/plans/152).
        // Null leaves the customer's.
        $shown->printAddress = $format === 'reckitt' ? $shown->jobAddress() : null;

        return $shown;
    }

    /**
     * A print shows one number: the B/L No, else the MBL/MAWB No. Renata's M.A.W. row takes the MBL/MAWB No first,
     * Beximco's Bill of Lading No takes the HBL/HAWB No first. PADMA takes the HBL/HAWB No when there is no other
     * (context/plans/098).
     */
    private static function printedBlNo(ChevronJob $job, string $format): ?string
    {
        return match ($format) {
            'renata'  => $job->mbl_mawb_no ?: $job->bl_no,
            'beximco' => self::houseNumber($job) ?: $job->bl_no,
            'padma'   => $job->bl_no ?: ($job->mbl_mawb_no ?: (self::houseNumber($job) ?: null)),
            default   => $job->bl_no,
        };
    }

    /**
     * The job's HBL/HAWB No. A number ending "_PJ" is a part job's: the parent job's number shows in its place, and
     * when there is none the number shows without that end.
     */
    private static function houseNumber(ChevronJob $job): string
    {
        $number = trim((string) self::jobWithParentValues($job)->hbi_hawb_no);

        if (preg_match(self::PART_SUFFIX, $number)) {
            $number = trim((string) $job->parent?->hbi_hawb_no) ?: $number;
        }

        return (string) preg_replace(self::PART_SUFFIX, '', $number);
    }

    /**
     * What the headers would print for this job on a bill, saved or new: one entry for each field, in print order.
     * `customer_label` names the customer form field that fills a party field, `form_label` the bill form field that
     * fills a field the job does not have.
     *
     * @return list<array{key: string, label: string, source: string, wide: bool, printed_by: list<string>, value: ?string, filled: bool, job_label: ?string, form_label: ?string, customer_label: ?string}>
     */
    public static function check(ChevronJob $job, ?ChevronBill $bill, ?ChevronCustomer $customer = null): array
    {
        $billOfJob = $bill && (int) $bill->job_id === (int) $job->id
            ? clone $bill
            : (new ChevronBill)->forceFill(['job_id' => $job->id, 'customer_id' => $customer?->id])->setRelation('customer', $customer);
        $format = BillFormats::printedCode($customer?->bill_format);
        $shown = self::forPrint($billOfJob->setRelation('job', $job), $format);

        return array_map(function (array $field) use ($shown, $format): array {
            $printed = self::read($field, $shown);

            return [
                'key'        => $field['key'],
                'label'      => $field['label'],
                'source'     => $field['source'],
                'wide'       => $field['wide'] ?? false,
                'printed_by' => $printed['filled'] ? $field['printedBy'] : array_values(array_diff($field['printedBy'], $field['optionalFor'] ?? [])),
                'value'      => $printed['value'],
                'filled'     => $printed['filled'],
                'job_label'  => $field['jobLabel'],
                'form_label' => $field['formLabel'] ?? null,

                // A party field is filled on the customer form, but not an address the print takes from the job
                'customer_label' => $field['source'] === 'party' && $shown->customer && ! ($field['key'] === 'party_address' && $format === 'reckitt') ? $field['label'] : null,
            ];
        }, self::fields());
    }

    /**
     * Whether a raw value prints as blank, by the rules of the prints: empty text, no date, a number that is empty or 0.
     */
    public static function isBlank(string $kind, mixed $raw): bool
    {
        return match ($kind) {
            'number' => $raw === null || $raw === '' || (float) $raw <= 0,
            default  => $raw === null || trim((string) $raw) === '',
        };
    }

    /**
     * One field as the print reads it.
     *
     * @param  array<string, mixed>  $field
     * @return array{value: ?string, filled: bool}
     */
    private static function read(array $field, ChevronBill $bill): array
    {
        $raw = self::raw($field, $field['key'], $bill);

        // A field with no value of its own prints its fallback: the ETB Date for Berthing Date, the MBL/MAWB No for B/L No.
        if (isset($field['fallback']) && self::isBlank($field['kind'], $raw)) {
            $raw = self::raw($field, $field['fallback'], $bill);
        }

        if (self::isBlank($field['kind'], $raw)) {
            return ['value' => null, 'filled' => false];
        }

        return ['value' => self::show($field, $raw, $bill), 'filled' => true];
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private static function raw(array $field, string $column, ChevronBill $bill): mixed
    {
        // The supplier prints by its name, which is not a column of the job
        if ($column === 'supplier') {
            return $bill->job->supplier?->name;
        }

        return $field['source'] === 'job' ? $bill->job->{$column} : $bill->{$column};
    }

    /**
     * The value as the print shows it: dates `d M Y`, numbers with two decimals and their unit, a reference after a slash.
     *
     * @param  array<string, mixed>  $field
     */
    private static function show(array $field, mixed $raw, ChevronBill $bill): string
    {
        if ($field['kind'] === 'date') {
            return ($raw instanceof CarbonInterface ? $raw : Carbon::parse($raw))->format('d M Y');
        }

        if ($field['kind'] === 'number') {
            $unit = isset($field['unit']) ? trim((string) (self::raw($field, $field['unit'], $bill) ?: $field['unitDefault'])) : '';

            $number = ($field['rate'] ?? false) ? NumberHelper::rate($raw) : number_format((float) $raw, 2);

            return trim($number.' '.$unit);
        }

        $text = trim((string) $raw);

        if (isset($field['extra'])) {
            $extra = trim((string) self::raw($field, $field['extra'], $bill));
            $text .= $extra !== '' ? ' / '.$extra : '';
        }

        return $text;
    }

    /**
     * Every print: General and the 15 formats.
     *
     * @return list<string>
     */
    private static function every(): array
    {
        return array_keys(BillFormats::options());
    }

    /**
     * Every print but the ones listed.
     *
     * @param  list<string>  $codes
     * @return list<string>
     */
    private static function except(array $codes): array
    {
        return array_values(array_diff(self::every(), $codes));
    }
}
