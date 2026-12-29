<?php

namespace App\Services\Chevron;

use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronJob;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The information the headers of the bill prints show (context/plans/040): the one list of those fields, which of
 * the 15 prints (General and the 14 formats) show each one, and the check that says what a bill would print blank.
 *
 * The prints read the bill in three ways. Most fields come from the bill's own saved values, copied from the job or
 * typed on the bill form (`source` bill). Eight come live from the job (`source` job) and are not in the bill form at
 * all. The party name and address come live from the bill's customer, else the job (`source` party,
 * context/plans/043). The General print takes some `bill` fields from the job first (context/plans/053).
 * `tests/Feature/Chevron/BillHeaderFieldsTest` reads the print views and fails when this list and the views differ.
 */
final class BillHeaderFields
{
    /**
     * The bill columns the General print takes from the job when the job has a value (context/plans/053), each with
     * the kind of value that says whether the job's is blank. Else the bill's saved value stays: an imported bill
     * often holds what its job does not.
     */
    private const FROM_JOB = [
        'po_no'             => 'text',
        'mate_code'         => 'text',
        'gross_weight'      => 'number',
        'bl_no'             => 'text',
        'bl_ref'            => 'text',
        'be_no'             => 'text',
        'delivery_date'     => 'date',
        'invoice_no'        => 'text',
        'invoice_date'      => 'date',
        'invoice_value'     => 'number',
        'invoice_value_bdt' => 'number',
    ];

    /**
     * The columns a format also takes from the job. Renata's M.A.W. number is the job's MBL/MAWB No. PADMA takes its
     * whole shipment box (context/plans/098), and the LC No and LCA No of the bill head.
     */
    private const FORMAT_FROM_JOB = [
        'padma' => [
            'po_no', 'mate_code', 'quantity', 'gross_weight', 'bl_no', 'bl_ref', 'be_no', 'be_date',
            'invoice_no', 'invoice_date', 'lc_no', 'lc_ref',
        ],
        'renata' => ['bl_ref'],
    ];

    /** The column every print takes from the job when the job has a value: Description of Goods is the job's Goods Name. */
    private const EVERY_PRINT_FROM_JOB = [
        'goods_description' => 'text',
    ];

    /** The kinds of the columns only a format takes from the job: General prints these from the bill. */
    private const FORMAT_ONLY_KINDS = [
        'quantity' => 'number',
        'be_date'  => 'date',
        'lc_no'    => 'text',
        'lc_ref'   => 'text',
    ];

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

    /** The bill columns a saved bill of a partial job prints from the job when its own is blank (context/plans/094). */
    private const BILL_FROM_PARENT = [
        'goods_description' => 'text',
        'mate_code'         => 'text',
        'po_no'             => 'text',
        'quantity'          => 'number',
        'gross_weight'      => 'number',
        'lc_no'             => 'text',
        'lc_ref'            => 'text',
        'be_no'             => 'text',
        'be_date'           => 'date',
        'invoice_no'        => 'text',
        'invoice_date'      => 'date',
        'bl_no'             => 'text',
        'bl_ref'            => 'text',
        'delivery_date'     => 'date',
        'assessable_value'  => 'number',
        'invoice_value'     => 'number',
        'invoice_value_bdt' => 'number',
        'currency_type'     => 'text',
        'currency_rate'     => 'number',
    ];

    /**
     * A blank column stays blank when this other one, printed in its place, is filled: the own number or date of the
     * part job or of the bill must not be hidden by the parent's.
     */
    private const JOB_STAND_INS = [
        'bl_no'         => 'mbl_mawb_no',
        'mbl_mawb_no'   => 'bl_no',
        'berthing_date' => 'etb_date',
    ];

    private const BILL_STAND_INS = [
        'bl_no'  => 'bl_ref',
        'bl_ref' => 'bl_no',
    ];

    /** The unit column that goes with a value taken over. */
    private const UNITS = [
        'pack_quantity' => 'pack_unit',
        'quantity'      => 'quantity_unit',
        'gross_weight'  => 'gross_weight_unit',
    ];

    /** The fields the check looks at, in the order of the General header table, then the fields only other formats print. */
    public static function fields(): array
    {
        return [
            ['key' => 'party_name', 'label' => 'Party Name', 'source' => 'party', 'kind' => 'text', 'jobLabel' => 'Party Name', 'printedBy' => self::every()],
            ['key' => 'party_address', 'label' => 'Address', 'source' => 'party', 'kind' => 'text', 'jobLabel' => 'Party Address', 'printedBy' => self::every(), 'wide' => true],
            ['key' => 'lc_no', 'label' => 'L.C No', 'source' => 'bill', 'kind' => 'text', 'jobLabel' => 'LC No', 'printedBy' => self::every(), 'extra' => 'lc_ref'],
            ['key' => 'goods_description', 'label' => 'Description of Goods', 'source' => 'bill', 'kind' => 'text', 'jobLabel' => 'Goods Name', 'printedBy' => self::every(), 'copyKey' => 'goods_name', 'wide' => true],
            ['key' => 'po_no', 'label' => 'P/O No', 'source' => 'bill', 'kind' => 'text', 'jobLabel' => 'PO No', 'printedBy' => ['general', 'bat', 'padma', 'syngenta']],
            ['key' => 'original_doc_received_date', 'label' => 'Origin. Doc. Rec Date', 'source' => 'job', 'kind' => 'date', 'jobLabel' => 'Original Doc. Received Date', 'printedBy' => ['general', 'healthcare-group']],
            ['key' => 'mate_code', 'label' => 'Mate Code', 'source' => 'bill', 'kind' => 'text', 'jobLabel' => 'Mate Code', 'printedBy' => ['general', 'padma', 'syngenta']],
            ['key' => 'etb_date', 'label' => 'ETB Date', 'source' => 'job', 'kind' => 'date', 'jobLabel' => 'ETB Date', 'printedBy' => ['general', 'aristopharma', 'dbl-pharma', 'healthcare-group', 'nevian', 'syngenta']],
            ['key' => 'quantity', 'label' => 'Quantity', 'source' => 'bill', 'kind' => 'number', 'jobLabel' => 'Pack Quantity', 'printedBy' => self::every(), 'unit' => 'quantity_unit', 'unitDefault' => ''],
            ['key' => 'delivery_date', 'label' => 'Delivery Date', 'source' => 'bill', 'kind' => 'date', 'jobLabel' => 'Delivery Date', 'printedBy' => self::except(['dhaka-ice-cream', 'everest', 'padma', 'radiant', 'reckitt', 'renata', 'smc'])],
            ['key' => 'gross_weight', 'label' => 'Weight', 'source' => 'bill', 'kind' => 'number', 'jobLabel' => 'Gross Weight', 'printedBy' => self::except(['smc']), 'unit' => 'gross_weight_unit', 'unitDefault' => 'KG'],
            ['key' => 'invoice_no', 'label' => 'Invoice No', 'source' => 'bill', 'kind' => 'text', 'jobLabel' => 'Invoice No', 'printedBy' => self::every()],
            ['key' => 'bl_no', 'label' => 'MAWB. B.L No', 'source' => 'bill', 'kind' => 'text', 'jobLabel' => 'B/L No', 'printedBy' => self::every(), 'fallback' => 'bl_ref'],
            ['key' => 'invoice_date', 'label' => 'Invoice Date', 'source' => 'bill', 'kind' => 'date', 'jobLabel' => 'Invoice Date', 'printedBy' => self::except(['beximco', 'nuvista'])],
            ['key' => 'be_no', 'label' => 'B.E No', 'source' => 'bill', 'kind' => 'text', 'jobLabel' => 'B/E No', 'printedBy' => self::every()],
            ['key' => 'invoice_value', 'label' => 'Invoice Value', 'source' => 'bill', 'kind' => 'number', 'jobLabel' => 'Invoice Value', 'printedBy' => self::except(['aristopharma', 'dhaka-ice-cream', 'padma', 'radiant', 'reckitt'])],
            ['key' => 'be_date', 'label' => 'B.E Date', 'source' => 'bill', 'kind' => 'date', 'jobLabel' => 'B/E Date', 'printedBy' => self::every()],
            ['key' => 'currency_type', 'label' => 'Currency', 'source' => 'bill', 'kind' => 'text', 'jobLabel' => 'Currency', 'printedBy' => ['general', 'bat', 'beximco', 'dbl-pharma', 'everest', 'healthcare-group', 'nevian', 'nuvista', 'renata', 'smc', 'syngenta']],
            ['key' => 'currency_rate', 'label' => 'Currency Rate', 'source' => 'bill', 'kind' => 'number', 'jobLabel' => 'Exchange Rate', 'printedBy' => ['general', 'dbl-pharma', 'everest', 'healthcare-group', 'nevian', 'renata', 'smc', 'syngenta']],
            ['key' => 'assessable_value', 'label' => 'Assessable Value', 'source' => 'bill', 'kind' => 'number', 'jobLabel' => 'Assessable Value', 'printedBy' => self::except(['bat'])],
            ['key' => 'invoice_value_bdt', 'label' => 'Invoice Value BDT', 'source' => 'bill', 'kind' => 'number', 'jobLabel' => 'Exchange Rate', 'printedBy' => self::except(['bat', 'beximco', 'everest', 'nuvista'])],
            ['key' => 'net_weight', 'label' => 'Net Weight', 'source' => 'job', 'kind' => 'number', 'jobLabel' => 'Net Weight', 'printedBy' => ['beximco', 'nuvista', 'smc'], 'unit' => 'gross_weight_unit', 'unitDefault' => 'KG'],
            ['key' => 'no_of_container', 'label' => 'No. of Containers', 'source' => 'job', 'kind' => 'text', 'jobLabel' => 'No of Container', 'printedBy' => ['bat', 'beximco', 'nuvista', 'syngenta']],
            // Typed on the bill form only, so a missing one points there (context/plans/051)
            ['key' => 'opc_iv_bc_ic', 'label' => 'OPC/IV/BC/IC', 'source' => 'bill', 'kind' => 'text', 'jobLabel' => null, 'formLabel' => 'OPC/IV/BC/IC', 'printedBy' => ['beximco', 'nuvista']],
            ['key' => 'hs_code', 'label' => 'HS Code', 'source' => 'bill', 'kind' => 'text', 'jobLabel' => null, 'formLabel' => 'HS Code', 'printedBy' => ['beximco', 'nuvista']],
            ['key' => 'lca_no', 'label' => 'L.C.A.F No', 'source' => 'job', 'kind' => 'text', 'jobLabel' => 'LCA No', 'printedBy' => ['beximco', 'nuvista']],
            ['key' => 'duty_amount', 'label' => 'Customs Duty BDT', 'source' => 'job', 'kind' => 'number', 'jobLabel' => 'Duty/CD @', 'printedBy' => ['beximco', 'nuvista']],
            ['key' => 'copy_doc_received_date', 'label' => 'Origin. Doc. Rec Date', 'source' => 'job', 'kind' => 'date', 'jobLabel' => 'Copy Doc. Received Date', 'printedBy' => ['aristopharma', 'bat', 'dbl-pharma', 'nevian', 'syngenta']],
            ['key' => 'arrived_date', 'label' => 'Arrived Date', 'source' => 'job', 'kind' => 'date', 'jobLabel' => 'Arrived Date', 'printedBy' => ['bat', 'dbl-pharma', 'healthcare-group', 'nevian']],
            ['key' => 'berthing_date', 'label' => 'Berthing Date', 'source' => 'job', 'kind' => 'date', 'jobLabel' => 'Berthing Date', 'printedBy' => ['nevian', 'syngenta'], 'fallback' => 'etb_date'],
        ];
    }

    /**
     * The values of a job as the bill form keeps them: the same keys and values the job search gives the form
     * (without `id` and `text`).
     *
     * @return array<string, mixed>
     */
    public static function copyFromJob(ChevronJob $job): array
    {
        return [
            'job_no'            => $job->job_no,
            'goods_name'        => $job->goods_name,
            'mate_code'         => $job->mate_code,
            'po_no'             => $job->po_no,
            'quantity'          => $job->pack_quantity,
            'quantity_unit'     => $job->pack_unit,
            'gross_weight'      => $job->gross_weight,
            'gross_weight_unit' => $job->gross_weight_unit,
            'lc_no'             => $job->lc_no,
            'lc_ref'            => $job->lca_no,
            'be_no'             => $job->be_no,
            'be_date'           => $job->be_date?->format('Y-m-d'),
            'invoice_no'        => $job->invoice_no,
            'invoice_ref'       => $job->hbi_hawb_no,
            'invoice_date'      => $job->invoice_date?->format('Y-m-d'),
            'bl_no'             => $job->bl_no,
            'bl_ref'            => $job->mbl_mawb_no,
            'bl_date'           => $job->bl_date?->format('Y-m-d'),
            'delivery_date'     => $job->delivery_date?->format('Y-m-d'),
            'assessable_value'  => $job->assessable_value,
            'invoice_value'     => $job->invoice_value_1,
            'invoice_value_bdt' => $job->invoice_value_2,
            'currency_type'     => $job->currency_type,
            'currency_rate'     => $job->currency_rate,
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
        self::fillBlanks($shown, $job, self::JOB_FROM_PARENT, $job->parent->getAttributes(), self::JOB_STAND_INS);

        return $shown;
    }

    /**
     * The bill as a print shows it: a copy with the job's values over the bill's saved ones, EVERY_PRINT_FROM_JOB for
     * every print, all of FROM_JOB for General, the columns of FORMAT_FROM_JOB for a format. A partial job's bill also
     * shows the job's and the parent's values where it is blank. The copy is for showing only and is never saved.
     */
    public static function withJobValues(ChevronBill $bill, ?ChevronJob $job, string $format = BillFormats::GENERAL): ChevronBill
    {
        $shown = clone $bill;

        if (! $job) {
            return self::withPrintedBlNo($shown, $format);
        }

        $jobCopy = self::copyFromJob($job);
        $jobCopy['goods_description'] = $jobCopy['goods_name'];

        $columns = [
            ...array_keys(self::EVERY_PRINT_FROM_JOB),
            ...($format === BillFormats::GENERAL ? array_keys(self::FROM_JOB) : (self::FORMAT_FROM_JOB[$format] ?? [])),
        ];

        $kinds = self::EVERY_PRINT_FROM_JOB + self::FROM_JOB + self::FORMAT_ONLY_KINDS;

        foreach ($columns as $column) {
            if (self::isBlank($kinds[$column], $jobCopy[$column])) {
                continue;
            }

            $shown->{$column} = $jobCopy[$column];

            // A weight or a quantity goes with its own unit.
            if (isset(self::UNITS[$column])) {
                $shown->{self::UNITS[$column]} = $jobCopy[self::UNITS[$column]];
            }
        }

        if ($job->isPartial()) {
            self::fillPartialBill($shown, $job);
        }

        return self::withPrintedBlNo($shown, $format, $job);
    }

    /**
     * The blank header columns of a partial job's bill, filled from the job and its parent. The job the print reads
     * beside the bill is the one with the parent's values.
     */
    private static function fillPartialBill(ChevronBill $shown, ChevronJob $job): void
    {
        $shownJob = clone self::jobWithParentValues($job);
        $source = self::copyFromJob($shownJob);
        $source['goods_description'] = $source['goods_name'];

        self::fillBlanks($shown, clone $shown, self::BILL_FROM_PARENT, $source, self::BILL_STAND_INS);

        // General prints the currency from the job: the one saved on the bill comes before the parent's.
        foreach (['currency_type' => 'text', 'currency_rate' => 'number'] as $column => $kind) {
            if (self::isBlank($kind, $job->{$column})) {
                $shownJob->{$column} = $shown->{$column};
            }
        }

        $shown->setRelation('job', $shownJob);
    }

    /**
     * Writes into `$shown` each column that `$own` leaves blank and `$source` has, with its unit.
     *
     * @param  array<string, string>  $columns  the kind of value by column
     * @param  array<string, mixed>  $source
     * @param  array<string, string>  $standIns
     */
    private static function fillBlanks(Model $shown, Model $own, array $columns, array $source, array $standIns): void
    {
        foreach ($columns as $column => $kind) {
            if (! self::isBlank($kind, $own->{$column}) || self::isBlank($kind, $source[$column] ?? null)) {
                continue;
            }

            if (isset($standIns[$column]) && ! self::isBlank($kind, $own->{$standIns[$column]})) {
                continue;
            }

            $shown->{$column} = $source[$column];

            if (isset(self::UNITS[$column])) {
                $shown->{self::UNITS[$column]} = $source[self::UNITS[$column]] ?? null;
            }
        }
    }

    /**
     * A print shows one number: the B/L No, else the MBL/MAWB No. Renata's M.A.W. row takes the MBL/MAWB No first,
     * Beximco's Bill of Lading No takes the job's HBL/HAWB No first. PADMA takes the job's MBL/MAWB No before the
     * bill's number, and the job's HBL/HAWB No when there is no other (context/plans/098).
     */
    private static function withPrintedBlNo(ChevronBill $shown, string $format, ?ChevronJob $job = null): ChevronBill
    {
        if ($format === 'renata' && filled($shown->bl_ref)) {
            $shown->bl_no = $shown->bl_ref;
        }

        if ($format === 'padma' && $job) {
            if (blank($job->bl_no) && filled($job->mbl_mawb_no)) {
                $shown->bl_no = $job->mbl_mawb_no;
            } elseif (blank($shown->bl_no) && blank($shown->bl_ref)) {
                $shown->bl_no = self::houseNumber($job) ?: null;
            }
        }

        if ($format === 'beximco' && $job && filled($houseNumber = self::houseNumber($job))) {
            $shown->bl_no = $houseNumber;
        }

        return $shown;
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
     * What the headers would print for this job on a bill: one entry for each field, in print order.
     *
     * Fields of source `bill` come from the bill's saved copy when the bill belongs to this job, else from the job
     * as a new bill would copy it. Fields of source `job` always come from the live job, as the prints read them.
     * Fields of source `party` are what the bill, saved or new, shows for `$customer` and the job.
     * `value` and `filled` are what is printed. `job_value` and `job_filled` are what the job has, so a field the
     * bill's copy lacks but the job has can be told apart from a field that is empty everywhere.
     * `customer_label` names the customer form field that fills a party field, `form_label` the bill form field that
     * fills a field the job does not have.
     *
     * @return list<array{key: string, label: string, source: string, wide: bool, printed_by: list<string>, value: ?string, filled: bool, job_value: ?string, job_filled: bool, job_label: ?string, form_label: ?string, customer_label: ?string}>
     */
    public static function check(ChevronJob $job, ?ChevronBill $bill, ?ChevronCustomer $customer = null): array
    {
        $shownJob = self::jobWithParentValues($job);
        $jobCopy = self::copyFromJob($shownJob);
        $billCopy = $bill && (int) $bill->job_id === (int) $job->id ? $bill : null;
        $format = BillFormats::printedCode($customer?->bill_format);

        if ($format === 'renata' && filled($jobCopy['bl_ref'])) {
            $jobCopy['bl_no'] = $jobCopy['bl_ref'];
        }

        if ($format === 'beximco' && filled($houseNumber = self::houseNumber($job))) {
            $jobCopy['bl_no'] = $houseNumber;
        }

        if ($format === 'padma' && blank($jobCopy['bl_no']) && blank($jobCopy['bl_ref'])) {
            $jobCopy['bl_no'] = self::houseNumber($job) ?: null;
        }

        // A print reads some of these from the job first (context/plans/053), so its check does too.
        if ($billCopy) {
            $billCopy = self::withJobValues($billCopy, $job, $format);
        }

        $party = $billCopy ?? (new ChevronBill)->forceFill(['job_id' => $job->id, 'customer_id' => $customer?->id])
            ->setRelation('job', $job)
            ->setRelation('customer', $customer);
        $hasCustomer = $party->customer !== null;

        return array_map(function (array $field) use ($shownJob, $jobCopy, $billCopy, $party, $hasCustomer): array {
            if ($field['source'] === 'party') {
                $fromJob = $printed = self::read($field, $shownJob, $jobCopy, $party);
            } else {
                $fromJob = self::read($field, $shownJob, $jobCopy, null);
                $printed = $field['source'] === 'job' || ! $billCopy
                    ? $fromJob
                    : self::read($field, $shownJob, $jobCopy, $billCopy);
            }

            return [
                'key'        => $field['key'],
                'label'      => $field['label'],
                'source'     => $field['source'],
                'wide'       => $field['wide'] ?? false,
                'printed_by' => $field['printedBy'],
                'value'      => $printed['value'],
                'filled'     => $printed['filled'],
                'job_value'  => $fromJob['value'],
                'job_filled' => $fromJob['filled'],
                'job_label'  => $field['jobLabel'],
                'form_label' => $field['formLabel'] ?? null,

                'customer_label' => $field['source'] === 'party' && $hasCustomer ? $field['label'] : null,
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
     * One field read from one place: the bill copy (when given), else the job copy or the live job.
     *
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $jobCopy
     * @return array{value: ?string, filled: bool}
     */
    private static function read(array $field, ChevronJob $job, array $jobCopy, ?ChevronBill $bill): array
    {
        $raw = self::raw($field, $field['key'], $job, $jobCopy, $bill);

        // A field with no value of its own prints its fallback: the ETB Date for Berthing Date, the MBL/MAWB No for B/L No.
        if (isset($field['fallback']) && self::isBlank($field['kind'], $raw)) {
            $raw = self::raw($field, $field['fallback'], $job, $jobCopy, $bill);
        }

        if (self::isBlank($field['kind'], $raw)) {
            return ['value' => null, 'filled' => false];
        }

        return ['value' => self::show($field, $raw, $job, $jobCopy, $bill), 'filled' => true];
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $jobCopy
     */
    private static function raw(array $field, string $column, ChevronJob $job, array $jobCopy, ?ChevronBill $bill): mixed
    {
        if ($field['source'] === 'job') {
            return $job->{$column};
        }

        if ($bill) {
            return $bill->{$column};
        }

        return $jobCopy[$field['copyKey'] ?? $column] ?? null;
    }

    /**
     * The value as the print shows it: dates `d M Y`, numbers with two decimals and their unit, a reference after a slash.
     *
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $jobCopy
     */
    private static function show(array $field, mixed $raw, ChevronJob $job, array $jobCopy, ?ChevronBill $bill): string
    {
        if ($field['kind'] === 'date') {
            return ($raw instanceof CarbonInterface ? $raw : Carbon::parse($raw))->format('d M Y');
        }

        if ($field['kind'] === 'number') {
            $unit = isset($field['unit'])
                ? trim((string) (self::raw($field, $field['unit'], $job, $jobCopy, $bill) ?: $field['unitDefault']))
                : '';

            return trim(number_format((float) $raw, 2).' '.$unit);
        }

        $text = trim((string) $raw);

        if (isset($field['extra'])) {
            $extra = trim((string) self::raw($field, $field['extra'], $job, $jobCopy, $bill));
            $text .= $extra !== '' ? ' / '.$extra : '';
        }

        return $text;
    }

    /**
     * Every print: General and the 14 formats.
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
