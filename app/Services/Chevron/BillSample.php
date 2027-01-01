<?php

namespace App\Services\Chevron;

use App\Helpers\NumberHelper;
use App\Models\Accounting\AccFund;
use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronBillItem;
use App\Models\Chevron\ChevronCargoType;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronExpenseCategory;
use App\Models\Chevron\ChevronExpenseHead;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronJobCargoLine;
use App\Models\Chevron\ChevronSupplier;
use Illuminate\Support\Carbon;

/**
 * The sample bill of the Bill Format Guide (context/plans/111): every value filled and each one different, so it can
 * be found in a print. The bill, its job, customer and lines are built in memory and never saved.
 */
final class BillSample
{
    private const DATE_FORMATS = ['d/m/Y', 'd-M-Y', 'd M Y', 'd-M-y', 'M d Y'];

    /** Why a print that shows a field can hold no value of it: the sample's case is the other one. */
    private const CONDITIONS = [
        'invoice_value_bdt' => 'printed only when Commission On is Invoice Value',
        'etb_date'          => 'printed only when the job has no Berthing Date',
    ];

    /** [category, head, amount, rate, quantity, has VAT] */
    private const LINES = [
        ['CUSTOMS', 'CUSTOMS DUTY', 612345, 0, 0, false],
        ['PORT CHARGE', 'PORT CHARGE', 8421, 0, 0, false],
        ['SHIPPING EXPENSES', 'SHIPPING LINE CHARGE', 9532, 0, 0, false],
        ['OTHERS', 'DOCUMENTATION CHARGE', 2643, 0, 0, true],
        ['OTHERS', 'LABOUR CHARGE', 2268, 126, 18, false],
        ['TRANSPORT', 'TRANSPORT CHARGE', 13754, 0, 0, false],
    ];

    /**
     * What a print view is given, the same names BillController::print() gives it.
     *
     * @return array<string, mixed>
     */
    public static function viewData(string $format): array
    {
        $customer = (new ChevronCustomer)->forceFill([
            'name'        => 'Sample Customer Ltd.',
            'address'     => '12 Sample Road, Dhaka-1212',
            'bill_format' => $format === BillFormats::GENERAL ? null : $format,
        ]);
        $job = self::job();
        $bill = self::bill($job, $customer);
        $grouped = $bill->items->groupBy(fn (ChevronBillItem $item) => $item->expenseCategory->name);
        $advance = [
            'receipt_date' => Carbon::parse('2026-01-02'),
            'receipt_no'   => 'MR-SAMPLE-0001',
            'receipt_id'   => 0,
            'amount'       => (float) $bill->advance_amount,
        ];

        return [
            'inWords'            => str_replace('BDT ', 'BDT. ', NumberHelper::amountInWords((float) $bill->due_amount)),
            'commissionLimit'    => $bill->commissionLimit(),
            'commissionValue'    => $bill->commissionValue(null),
            'bill'               => BillHeaderFields::forPrint($bill, $format),
            'grouped'            => $grouped,
            'advanceCollections' => collect([$advance]),
            'activeFormat'       => $format,
            'customerFormat'     => $format,
            'formatChosen'       => false,
            'containerSizes'     => $format === 'bat' ? $job->containerSizes() : [],
            'isSample'           => true,
        ];
    }

    /**
     * The guide table: what is on the print, the form it is typed on and the field there. A header field is listed
     * when the print shows it, any other row when the print holds its value. `values` are the texts to find in it.
     *
     * @param  string  $html  the rendered print of the sample
     * @return list<array{label: string, form: string, field: string, values: list<string>}>
     */
    public static function rows(string $format, ChevronBill $bill, string $html): array
    {
        $text = self::text($html);
        $rows = [];

        foreach (BillHeaderFields::fields() as $field) {
            if (! in_array($format, $field['printedBy'], true)) {
                continue;
            }

            [$form, $name, $values] = self::headerRow($format, $field, $bill);

            $found = self::found($text, $values);

            if ($found === [] && isset(self::CONDITIONS[$field['key']])) {
                $name .= ' ('.self::CONDITIONS[$field['key']].')';
            }

            $rows[] = ['label' => $field['label'], 'form' => $form, 'field' => $name, 'values' => $found];
        }

        $listed = array_map(fn (array $row): string => $row['form'].'|'.$row['field'], $rows);

        foreach (self::otherRows($bill) as [$label, $form, $name, $values]) {
            $found = self::found($text, $values);

            if ($found !== [] && ! in_array($form.'|'.$name, $listed, true)) {
                $rows[] = ['label' => $label, 'form' => $form, 'field' => $name, 'values' => $found];
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $field  a row of BillHeaderFields::fields()
     * @return array{string, string, list<string>}
     */
    private static function headerRow(string $format, array $field, ChevronBill $bill): array
    {
        $key = $field['key'];
        $raw = match (true) {
            $key === 'supplier'        => $bill->job->supplier?->name,
            $field['source'] === 'job' => $bill->job->{$key},
            default                    => $bill->{$key},
        };

        $values = match (true) {
            $key === 'no_of_container'  => ["{$raw}X40'", "{$raw}X40 Feet DRY", (string) $raw],
            $field['kind'] === 'date'   => self::dates($raw),
            $field['kind'] === 'number' => self::amounts($raw),
            default                     => [(string) $raw],
        };

        // Some formats print the MBL/MAWB No or the HBL/HAWB No in the B/L No box.
        if ($key === 'bl_no') {
            return ['Job form', match ($raw) {
                $bill->job->mbl_mawb_no => 'MBL/MAWB No',
                $bill->job->hbi_hawb_no => 'HBL/HAWB No',
                default                 => 'B/L No',
            }, $values];
        }

        // Beximco shows the Customs Duty charge lines of the bill, and the job's duty only without one.
        if ($key === 'duty_amount' && $format === 'beximco') {
            return ['Bill form', 'Customs Duty charge line, else job Duty/CD @', $values];
        }

        // Reckitt prints the address typed on the job (context/plans/152)
        if ($key === 'party_address' && $format === 'reckitt') {
            return ['Job form', $field['jobLabel'], $values];
        }

        return match (true) {
            $field['source'] === 'party' => ['Customer form', $key === 'party_name' ? 'Name' : 'Address', $values],
            // The job form has no box for it
            $field['jobLabel'] === null && ! isset($field['formLabel']) => ['Job form', 'Not on the job form', $values],
            $field['jobLabel'] === null                                 => ['Bill form', $field['formLabel'], $values],
            default                                                     => ['Job form', $field['jobLabel'], $values],
        };
    }

    /**
     * Everything a print can show that is not a header field: [label, form, field, values].
     *
     * @return list<array{string, string, string, list<string>}>
     */
    private static function otherRows(ChevronBill $bill): array
    {
        $words = NumberHelper::amountInWords((float) $bill->due_amount);
        $lines = $bill->items->flatMap(fn (ChevronBillItem $item) => [$item->expenseHead->name, ...self::amounts($item->amount)]);
        // Some prints share the VAT between the commission and the lines it applies to.
        $vat = $bill->items->where('apply_vat', true)->pluck('amount')
            ->push($bill->commission_amount)
            ->map(fn (mixed $base): float => ChevronBill::vatOn((float) $bill->vat_rate, (float) $base))
            ->prepend((float) $bill->vat_amount)
            // BAT adds it into the amount of the line.
            ->merge($bill->items->where('apply_vat', true)->map(fn (ChevronBillItem $item): float => (float) $item->amount + (float) $bill->vat_amount));
        $rated = $bill->items->where('rate', '>', 0)->flatMap(fn (ChevronBillItem $item) => [...self::amounts($item->rate), (string) $item->qty]);

        return [
            ['Bill No', 'Automatic', 'Given when saved', [$bill->bill_no]],
            ['Bill Date', 'Bill form', 'Bill Date', self::dates($bill->bill_date)],
            ['Job No', 'Job form', 'Job No', [$bill->job_no]],
            ['Supplier/Export Name', 'Job form', 'Supplier', [(string) $bill->job->supplier?->name]],
            ['MBL/MAWB No', 'Job form', 'MBL/MAWB No', [$bill->job->mbl_mawb_no]],
            ['HBL/HAWB No', 'Job form', 'HBL/HAWB No', [$bill->job->hbi_hawb_no]],
            ['L.C reference', 'Job form', 'LCA No', [$bill->job->lca_no]],
            ['Quantity note', 'Bill form', 'Quantity Remark', [$bill->quantity_remark]],
            ['Remarks', 'Bill form', 'Remarks', [$bill->remarks]],
            ['Bank account', 'Bill form', 'Bank Account', array_values($bill->bankFund->only(['bank_name', 'branch_name', 'account_name', 'account_no', 'routing_number']))],
            ['Charge lines', 'Bill form', 'Expense lines', $lines->all()],
            ['Rate and quantity', 'Bill form', 'Rate, Qty of a line', $rated->all()],
            ['Commission', 'Bill form', 'Commission On, Comm. Rate %', self::amounts($bill->commission_amount)],
            ['Commission rate', 'Bill form', 'Comm. Rate %', [(string) $bill->commission_rate]],
            ['VAT', 'Bill form', 'VAT %', $vat->flatMap(fn (float $amount) => self::amounts($amount))->all()],
            ['Total Payable', 'Automatic', 'Worked out', self::amounts($bill->total_payable)],
            ['Less Duty & Tax', 'Bill form', 'Less Duty & Tax', self::amounts($bill->less_customs_duty_tax)],
            ['Income Tax C&F', 'Bill form', 'Income Tax C&F', self::amounts($bill->income_tax_cnf_com)],
            ['Advance', 'Money receipt', 'Advance Amount', self::amounts($bill->advance_amount)],
            ['Due Amount', 'Automatic', 'Worked out', self::amounts($bill->due_amount)],
            ['Amount in words', 'Automatic', 'Worked out', [str_replace('BDT ', 'BDT. ', $words), trim(str_replace('BDT', '', $words))]],
        ];
    }

    private static function job(): ChevronJob
    {
        $job = (new ChevronJob)->forceFill([
            'job_no'                     => 'SAMPLE-JOB-0001',
            'party_name'                 => 'Sample Customer Ltd.',
            'party_address'              => '45 Sample Plant Road, Gazipur-1700',
            'goods_name'                 => 'Sample Pharmaceutical Raw Materials',
            'mate_code'                  => 'MATE-7781',
            'po_no'                      => 'PO-SAMPLE-4410',
            'pack_quantity'              => 137,
            'pack_unit'                  => 'CTN',
            'gross_weight'               => 7310,
            'gross_weight_unit'          => 'KG',
            'net_weight'                 => 6890,
            'chargeable_weight'          => 7480,
            'lc_no'                      => 'LC-SAMPLE-5521',
            'lca_no'                     => 'LCAF-SAMPLE-9034',
            'be_no'                      => 'BE-SAMPLE-3302',
            'be_date'                    => '2026-01-03',
            'invoice_no'                 => 'INV-SAMPLE-2208',
            'invoice_date'               => '2026-01-05',
            'bl_no'                      => 'BL-SAMPLE-1147',
            'mbl_mawb_no'                => 'MAWB-SAMPLE-8812',
            'hbi_hawb_no'                => 'HAWB-SAMPLE-6650',
            'bl_date'                    => '2026-01-07',
            'delivery_date'              => '2026-01-09',
            'assessable_value'           => 4567891,
            'invoice_value_1'            => 38250,
            'invoice_value_2'            => 4245750,
            'currency_type'              => 'USD',
            'currency_rate'              => 119.7534,
            'copy_doc_received_date'     => '2026-01-11',
            'original_doc_received_date' => '2026-01-13',
            'etb_date'                   => '2026-01-15',
            'arrived_date'               => '2026-01-17',
            'berthing_date'              => '2026-01-19',
            'no_of_container'            => '27',
            'duty_amount'                => 612345,
        ]);

        $line = (new ChevronJobCargoLine)->forceFill(['load_type' => ChevronJobCargoLine::CONTAINER, 'quantity' => 27]);
        $line->setRelation('cargoType', (new ChevronCargoType)->forceFill(['name' => '40 Feet DRY']));

        return $job->setRelation('cargoLines', $line->newCollection([$line]))
            ->setRelation('supplier', (new ChevronSupplier)->forceFill(['name' => 'Sample Supplier Co. Ltd.']));
    }

    /**
     * The bill a user would save for the job: what the bill form adds. The header is read from the job.
     */
    private static function bill(ChevronJob $job, ChevronCustomer $customer): ChevronBill
    {
        $items = collect(self::LINES)->map(function (array $line, int $index): ChevronBillItem {
            [$category, $head, $amount, $rate, $quantity, $hasVat] = $line;

            return (new ChevronBillItem)
                ->forceFill(['id' => $index + 1, 'amount' => $amount, 'rate' => $rate, 'qty' => $quantity, 'apply_vat' => $hasVat])
                ->setRelation('expenseCategory', (new ChevronExpenseCategory)->forceFill(['name' => $category]))
                ->setRelation('expenseHead', (new ChevronExpenseHead)->forceFill(['name' => $head, 'is_customs_duty' => $head === 'CUSTOMS DUTY']));
        });

        $vatRate = 15;
        $commissionRate = 0.35;
        $subTotal = (float) $items->sum('amount');
        $commission = round((float) $job->assessable_value * $commissionRate / 100, 2);
        $vat = ChevronBill::vatOn($vatRate, $commission + (float) $items->where('apply_vat', true)->sum('amount'));
        $total = round($subTotal + $commission + $vat, 2);
        $lessDuty = 611000;
        $incomeTax = 1598;
        $advance = 20000;
        $net = round($total - $lessDuty - $incomeTax, 2);
        // A rounded bill, the print shows only the rounded balance (context/plans/125)
        $roundOff = ChevronBill::roundOffOf($net);
        $net = round($net + $roundOff, 2);

        $bill = (new ChevronBill)->forceFill([
            'bill_no'               => 'SAMPLE-BILL-0001',
            'bill_type'             => ChevronBill::TYPE_CNF,
            'bill_date'             => '2026-01-21',
            'quantity_remark'       => 'QTY-NOTE-SAMPLE',
            'opc_iv_bc_ic'          => 'OPC-SAMPLE-77',
            'hs_code'               => '3004.90.99',
            'remarks'               => 'Sample remarks text',
            'sub_total'             => $subTotal,
            'commission_on'         => 'ASSESSABLE',
            'commission_rate'       => $commissionRate,
            'commission_amount'     => $commission,
            'vat_rate'              => $vatRate,
            'vat_amount'            => $vat,
            'total_payable'         => $total,
            'less_customs_duty_tax' => $lessDuty,
            'income_tax_cnf_com'    => $incomeTax,
            'round_off'             => $roundOff,
            'net_payable'           => $net,
            'advance_amount'        => $advance,
            'due_amount'            => round($net - $advance, 2),
        ]);

        return $bill
            ->setRelation('job', $job)
            ->setRelation('customer', $customer)
            ->setRelation('bankFund', (new AccFund)->forceFill([
                'bank_name'  => 'Sample Bank PLC', 'branch_name' => 'Sample Road Branch', 'account_name' => 'Sample Account Holder',
                'account_no' => '9900-112233-445', 'routing_number' => '990011223',
            ]))
            ->setRelation('items', (new ChevronBillItem)->newCollection($items->all()));
    }

    /**
     * @return list<string> a date in each way a print writes it
     */
    private static function dates(mixed $date): array
    {
        return $date ? array_map(fn (string $format): string => Carbon::parse($date)->format($format), self::DATE_FORMATS) : [];
    }

    /**
     * @return list<string> an amount with two decimals, without, and with the four of an exchange rate
     */
    private static function amounts(mixed $amount): array
    {
        return [number_format((float) $amount, 2), number_format((float) $amount), number_format((float) $amount, 4)];
    }

    /**
     * The words of a rendered print, without its head, styles and tags.
     */
    private static function text(string $html): string
    {
        $html = (string) preg_replace('~<(head|style|script)\b.*?</\1\s*>~is', ' ', $html);
        $html = (string) preg_replace('/<[^>]+>/', ' ', $html);

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /**
     * The values the print holds, each as a whole word or number. The guide page marks them with the same rule.
     *
     * @param  array<int, mixed>  $values
     * @return list<string>
     */
    private static function found(string $text, array $values): array
    {
        $found = array_filter(array_map(fn (mixed $value): string => trim((string) $value), $values), fn (string $value): bool => $value !== ''
            && preg_match('/(?<![0-9a-z])(?<![0-9][.,])'.preg_quote($value, '/').'(?![0-9a-z])(?![.,][0-9])/iu', $text) === 1);

        return array_values(array_unique($found));
    }
}
