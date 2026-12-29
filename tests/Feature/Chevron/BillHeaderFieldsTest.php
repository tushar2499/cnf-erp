<?php

namespace Tests\Feature\Chevron;

use App\Http\Controllers\Chevron\BillController;
use App\Http\Requests\Chevron\Bill\CreateBillRequest;
use App\Http\Requests\Chevron\Bill\EditBillRequest;
use App\Http\Requests\Chevron\Bill\IndexBillRequest;
use App\Models\Chevron\ChevronBill;
use App\Models\Chevron\ChevronCustomer;
use App\Models\Chevron\ChevronJob;
use App\Models\User;
use App\Services\Chevron\BillFormats;
use App\Services\Chevron\BillHeaderFields;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * The print header check of the bill form (context/plans/040): the field list against the 14 print views, the
 * check itself, the route and the block on the create and edit pages.
 */
class BillHeaderFieldsTest extends TestCase
{
    private const BRANCH = 5;

    private const TABLES = [
        'chevron_bill_items', 'chevron_bills', 'chevron_jobs', 'chevron_expense_heads', 'chevron_expense_categories',
        'chevron_customers', 'acc_vouchers', 'chevron_branches',
    ];

    /**
     * What the print views read from the bill that is not header information: typed on the bill form itself, a unit
     * or a reference printed beside a field of the list, or the money part of the bill.
     */
    private const NOT_HEADER = [
        'bill_no', 'bill_date', 'bill_type', 'job_no', 'remarks', 'quantity_remark', 'quantity_unit', 'pack_unit', 'gross_weight_unit',
        'lc_ref', 'bl_ref', 'billing_case', 'commission_on', 'commission_rate', 'commission_amount', 'vat_rate', 'vat_amount', 'vatRateText', 'vatShares', 'sub_total',
        'total_payable', 'less_customs_duty_tax', 'income_tax_cnf_com', 'net_payable', 'advance_amount', 'due_amount',
        'items', 'customer',
        // Money of a rounded bill, not header information (plan 125)
        'round_off', 'roundOffText',
        // Beximco prints the job's supplier only when it has one, so it is never reported as missing (plan 113)
        'supplier',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createActivityLogTable();
        $this->createSchema();
        session(['active_branch_id' => self::BRANCH]);
    }

    protected function tearDown(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    // ── The field list and the 14 prints ──

    public function test_the_field_list_and_the_print_views_agree_on_every_header_field(): void
    {
        $keys = array_column(BillHeaderFields::fields(), 'key');

        foreach (array_keys(BillFormats::options()) as $code) {
            $read = $this->fieldsReadBy($code);
            $unknown = array_values(array_diff($read, $keys, self::NOT_HEADER));

            $this->assertSame([], $unknown, "The {$code} print reads fields the header list does not know. Add them to BillHeaderFields, or to NOT_HEADER here when they are not header information.");

            foreach (BillHeaderFields::fields() as $field) {
                $this->assertSame(
                    in_array($code, $field['printedBy'], true),
                    in_array($field['key'], $read, true),
                    "BillHeaderFields says the {$code} print ".(in_array($code, $field['printedBy'], true) ? 'shows' : 'does not show')." {$field['key']}, the view says the opposite."
                );
            }
        }
    }

    public function test_the_field_list_has_the_30_fields_in_print_order(): void
    {
        $fields = BillHeaderFields::fields();
        $keys = array_column($fields, 'key');

        $this->assertSame([
            'party_name', 'party_address', 'lc_no', 'goods_description', 'po_no', 'original_doc_received_date', 'mate_code',
            'etb_date', 'quantity', 'delivery_date', 'gross_weight', 'invoice_no', 'bl_no', 'invoice_date', 'be_no',
            'invoice_value', 'be_date', 'currency_type', 'currency_rate', 'assessable_value', 'invoice_value_bdt',
            'net_weight', 'no_of_container', 'opc_iv_bc_ic', 'hs_code', 'lca_no', 'duty_amount', 'copy_doc_received_date',
            'arrived_date', 'berthing_date',
        ], $keys);
        $this->assertSame($keys, array_values(array_unique($keys)));

        foreach ($fields as $index => $field) {
            $this->assertContains($field['source'], ['bill', 'job', 'party']);
            $this->assertContains($field['kind'], ['text', 'date', 'number']);
            $this->assertSame([], array_diff($field['printedBy'], array_keys(BillFormats::options())), $field['key']);
            // The first 21 rows are printed by General; the last 9 only by other formats
            $this->assertSame($index < 21, in_array('general', $field['printedBy'], true), $field['key']);
            $this->assertSame(in_array($field['key'], ['bl_no', 'berthing_date'], true), isset($field['fallback']), $field['key']);
        }
    }

    public function test_every_job_form_label_of_the_list_is_in_the_job_form(): void
    {
        $jobForm = (string) file_get_contents(resource_path('views/chevron/cnf/jobs/create.blade.php'));

        foreach (BillHeaderFields::fields() as $field) {
            if ($field['jobLabel'] !== null) {
                $this->assertStringContainsString($field['jobLabel'], $jobForm, "{$field['key']} names a job form field that is not in the job form.");
            }
        }
    }

    // ── The check ──

    public function test_a_field_is_blank_the_way_the_print_shows_it_blank(): void
    {
        $job = $this->job(['pack_quantity' => 0, 'gross_weight' => '0.00', 'assessable_value' => null, 'po_no' => '  ', 'duty_amount' => 0]);
        $rows = $this->rows($job);

        foreach (['quantity', 'gross_weight', 'assessable_value', 'po_no', 'duty_amount', 'etb_date', 'mate_code'] as $key) {
            $this->assertFalse($rows[$key]['filled'], "{$key} should print blank.");
            $this->assertNull($rows[$key]['value']);
        }
    }

    public function test_values_are_shown_as_the_prints_show_them(): void
    {
        $job = $this->job([
            'party_name'      => 'ARISTOPHARMA LIMITED', 'lc_no' => 'LC-1', 'lca_no' => 'LCA-9', 'pack_quantity' => 1200, 'pack_unit' => 'PCS',
            'gross_weight'    => 55, 'be_date' => '2026-11-04', 'mbl_mawb_no' => 'MAWB-7', 'bl_no' => 'BL-3', 'invoice_value_1' => 1000,
            'currency_rate'   => 110, 'duty_amount' => 12.5, 'net_weight' => 20, 'copy_doc_received_date' => '2026-11-02',
            'no_of_container' => '2',
        ]);
        $rows = $this->rows($job);

        $this->assertSame('ARISTOPHARMA LIMITED', $rows['party_name']['value']);
        $this->assertSame('LC-1 / LCA-9', $rows['lc_no']['value']);
        $this->assertSame('1,200.00 PCS', $rows['quantity']['value']);
        $this->assertSame('55.00 KG', $rows['gross_weight']['value']);
        $this->assertSame('04 Nov 2026', $rows['be_date']['value']);
        $this->assertSame('BL-3', $rows['bl_no']['value']);
        $this->assertSame('1,000.00', $rows['invoice_value']['value']);
        $this->assertSame('110.00', $rows['currency_rate']['value']);
        $this->assertSame('12.50', $rows['duty_amount']['value']);
        $this->assertSame('20.00 KG', $rows['net_weight']['value']);
        $this->assertSame('02 Nov 2026', $rows['copy_doc_received_date']['value']);
        $this->assertSame('2', $rows['no_of_container']['value']);
        $this->assertSame('LCA-9', $rows['lca_no']['value']);
    }

    public function test_berthing_date_is_blank_only_when_the_etb_date_is_blank_too(): void
    {
        $this->assertFalse($this->rows($this->job([]))['berthing_date']['filled']);

        $etbOnly = $this->rows($this->job(['etb_date' => '2026-11-10']))['berthing_date'];
        $this->assertTrue($etbOnly['filled']);
        $this->assertSame('10 Nov 2026', $etbOnly['value']);

        $both = $this->rows($this->job(['etb_date' => '2026-11-10', 'berthing_date' => '2026-11-12']))['berthing_date'];
        $this->assertSame('12 Nov 2026', $both['value']);
    }

    public function test_job_fields_always_come_from_the_live_job_and_copy_fields_from_the_bills_own_copy(): void
    {
        $job = $this->job(['be_no' => 'BE-NEW', 'etb_date' => '2026-11-10', 'party_name' => 'Job Party']);
        $bill = ChevronBill::create(['bill_no' => 'B1', 'branch_id' => self::BRANCH, 'job_id' => $job->id, 'be_no' => 'BE-SAVED']);
        $rows = $this->rows($job, $bill, $this->formatCustomer());

        $this->assertSame('BE-SAVED', $rows['be_no']['value']);
        $this->assertSame('BE-NEW', $rows['be_no']['job_value']);
        $this->assertSame('Job Party', $rows['party_name']['value']);
        $this->assertSame('10 Nov 2026', $rows['etb_date']['value'], 'A field the print reads from the job does not read the bill.');
    }

    public function test_the_party_of_a_new_and_a_saved_bill_comes_from_the_customer_not_the_job(): void
    {
        DB::table('chevron_customers')->insert(['id' => 1, 'name' => 'Customer Ltd', 'address' => 'Customer Road']);
        $job = $this->job(['customer_id' => 1, 'party_name' => 'Job Party', 'party_address' => 'Job Road']);
        $saved = ChevronBill::create(['bill_no' => 'B1', 'branch_id' => self::BRANCH, 'job_id' => $job->id, 'customer_id' => 1]);

        foreach ([[], ['bill_id' => $saved->id]] as $query) {
            $rows = collect($this->header(['job_id' => $job->id] + $query)['fields'])->keyBy('key');

            $this->assertSame(['Customer Ltd', 'Customer Road'], [$rows['party_name']['value'], $rows['party_address']['value']]);
            $this->assertSame('Address', $rows['party_address']['customer_label']);
            $this->assertNull($rows['be_no']['customer_label']);
        }
    }

    public function test_a_missing_address_is_filled_in_the_job_form_when_there_is_no_customer(): void
    {
        $rows = $this->rows($this->job(['party_name' => 'Job Party']));

        $this->assertFalse($rows['party_address']['filled']);
        $this->assertNull($rows['party_address']['customer_label']);
        $this->assertSame('Party Address', $rows['party_address']['job_label']);
    }

    public function test_a_bill_of_another_job_is_not_used_as_the_copy(): void
    {
        $job = $this->job(['be_no' => 'BE-NEW']);
        $bill = ChevronBill::create(['bill_no' => 'B1', 'branch_id' => self::BRANCH, 'job_id' => $job->id + 100, 'be_no' => 'BE-OTHER']);

        $this->assertSame('BE-NEW', $this->rows($job, $bill)['be_no']['value']);
    }

    public function test_a_value_the_job_has_but_the_saved_bill_lacks_is_told_apart_from_one_that_is_empty_everywhere(): void
    {
        $job = $this->job(['be_no' => 'BE-1']);
        $bill = ChevronBill::create(['bill_no' => 'B1', 'branch_id' => self::BRANCH, 'job_id' => $job->id]);
        $rows = $this->rows($job, $bill, $this->formatCustomer());

        $this->assertFalse($rows['be_no']['filled']);
        $this->assertTrue($rows['be_no']['job_filled']);
        $this->assertFalse($rows['po_no']['filled']);
        $this->assertFalse($rows['po_no']['job_filled']);
    }

    public function test_the_job_copy_has_the_keys_and_values_of_the_job_search(): void
    {
        $job = $this->job([
            'party_name' => 'Example', 'goods_name' => 'Goods', 'pack_quantity' => 5, 'pack_unit' => 'CTN', 'be_date' => '2026-11-04',
            'lca_no'     => 'LCA', 'mbl_mawb_no' => 'MBL', 'hbi_hawb_no' => 'HBL', 'invoice_value_1' => 10, 'invoice_value_2' => 1100, 'assessable_value' => 500,
        ]);

        $found = app(BillController::class)->searchJobs(IndexBillRequest::create('/', 'GET', ['q' => 'JOB-1']))->getData(true);

        $this->assertCount(1, $found);
        $this->assertSame($job->id, $found[0]['id']);
        $this->assertSame('JOB-1 — Example', $found[0]['text']);
        unset($found[0]['id'], $found[0]['text']);
        $this->assertSame(json_decode(json_encode(BillHeaderFields::copyFromJob($job)), true), $found[0]);
    }

    // ── The route ──

    public function test_the_route_is_registered_and_needs_the_bill_list_permission(): void
    {
        $route = app('router')->getRoutes()->match(Request::create('/chevron/cnf/bills/job-header'));
        $this->assertSame('chevron.cnf.bills.job-header', $route->getName());

        $request = IndexBillRequest::create('/', 'GET');
        $request->setUserResolver(fn () => $this->userWith([]));
        $this->assertFalse($request->authorize());

        $request->setUserResolver(fn () => $this->userWith(['cnf.bill.list']));
        $this->assertTrue($request->authorize());
    }

    public function test_the_route_needs_a_job(): void
    {
        $this->expectException(ValidationException::class);

        $this->header([]);
    }

    public function test_the_route_gives_the_job_the_fields_and_the_format(): void
    {
        $job = $this->job(['be_no' => 'BE-1']);
        $response = app(BillController::class)->jobHeader($this->headerRequest(['job_id' => $job->id]));
        $data = $response->getData(true);

        $this->assertSame(200, $response->status());
        $this->assertSame($job->id, $data['job']['id']);
        $this->assertSame('JOB-1', $data['job']['job_no']);
        $this->assertSame(array_column(BillHeaderFields::fields(), 'key'), array_column($data['fields'], 'key'));
        $this->assertSame(['code' => 'general', 'name' => 'General'], $data['format']);
        $this->assertSame(['job', 'format', 'fields', 'billed'], array_keys($data), 'The route gives nothing the form does not show.');
        $this->assertSame(['id', 'job_no'], array_keys($data['job']));
        $this->assertSame('BE-1', collect($data['fields'])->firstWhere('key', 'be_no')['value']);
    }

    public function test_the_route_names_the_print_format_of_the_customer(): void
    {
        DB::table('chevron_customers')->insert([
            ['id' => 1, 'name' => 'Beximco', 'bill_format' => 'beximco'],
            ['id' => 2, 'name' => 'Odd', 'bill_format' => 'no-such-format'],
            ['id' => 3, 'name' => 'Plain', 'bill_format' => null],
        ]);
        $expected = [
            1    => ['beximco', 'Beximco'],
            2    => ['general', 'General'],
            3    => ['general', 'General'],
            null => ['general', 'General'],
        ];

        foreach ($expected as $customerId => [$code, $name]) {
            $job = $this->job(['customer_id' => $customerId, 'job_no' => 'JOB-C'.($customerId ?? 0)]);
            $data = $this->header(['job_id' => $job->id]);

            $this->assertSame(['code' => $code, 'name' => $name], $data['format'], 'Customer '.var_export($customerId, true));
        }
    }

    public function test_a_job_of_another_branch_is_not_found_unless_the_branch_is_main(): void
    {
        $other = $this->job(['branch_id' => self::BRANCH + 1]);

        $response = app(BillController::class)->jobHeader($this->headerRequest(['job_id' => $other->id]));
        $this->assertSame(404, $response->status());

        DB::table('chevron_branches')->where('id', self::BRANCH)->update(['is_main' => true]);
        $this->assertSame(200, app(BillController::class)->jobHeader($this->headerRequest(['job_id' => $other->id]))->status());
    }

    public function test_the_route_checks_the_saved_copy_of_the_bill_being_edited(): void
    {
        $customer = $this->formatCustomer();
        $job = $this->job(['be_no' => 'BE-NEW']);
        $bill = ChevronBill::create(['bill_no' => 'B1', 'branch_id' => self::BRANCH, 'job_id' => $job->id, 'customer_id' => $customer->id, 'be_no' => 'BE-SAVED']);

        $field = fn (array $data): array => collect($data['fields'])->firstWhere('key', 'be_no');

        $edited = $this->header(['job_id' => $job->id, 'bill_id' => $bill->id]);
        $this->assertSame('BE-SAVED', $field($edited)['value']);
        $this->assertSame('BE-NEW', $field($edited)['job_value']);

        // Another job was chosen on the form: the job gives the copy
        $second = $this->job(['job_no' => 'JOB-2', 'be_no' => 'BE-SECOND']);
        $this->assertSame('BE-SECOND', $field($this->header(['job_id' => $second->id, 'bill_id' => $bill->id]))['value']);

        // A bill of another branch is not read
        $foreign = ChevronBill::create(['bill_no' => 'B2', 'branch_id' => self::BRANCH + 1, 'job_id' => $job->id, 'be_no' => 'BE-FOREIGN']);
        $this->assertSame('BE-NEW', $field($this->header(['job_id' => $job->id, 'bill_id' => $foreign->id]))['value']);
    }

    public function test_the_job_of_a_bill_of_this_branch_is_read_even_when_the_job_is_in_another_branch(): void
    {
        $customer = $this->formatCustomer();
        $job = $this->job(['branch_id' => self::BRANCH + 1, 'be_no' => 'BE-1']);
        $bill = ChevronBill::create(['bill_no' => 'B1', 'branch_id' => self::BRANCH, 'job_id' => $job->id, 'customer_id' => $customer->id, 'be_no' => 'BE-SAVED']);

        $data = $this->header(['job_id' => $job->id, 'bill_id' => $bill->id]);

        $this->assertSame('BE-SAVED', collect($data['fields'])->firstWhere('key', 'be_no')['value']);
    }

    public function test_the_format_of_the_edited_bills_own_customer_is_used(): void
    {
        DB::table('chevron_customers')->insert(['id' => 1, 'name' => 'Nevian', 'bill_format' => 'nevian']);
        $job = $this->job([]);
        $bill = ChevronBill::create(['bill_no' => 'B1', 'branch_id' => self::BRANCH, 'job_id' => $job->id, 'customer_id' => 1]);

        $this->assertSame('nevian', $this->header(['job_id' => $job->id, 'bill_id' => $bill->id])['format']['code']);
    }

    // ── The block on the form ──

    public function test_the_create_and_edit_forms_have_the_closed_block_inside_the_job_information_card(): void
    {
        $job = $this->job([]);
        $bill = ChevronBill::create(['bill_no' => 'B1', 'branch_id' => self::BRANCH, 'job_id' => $job->id, 'job_no' => 'JOB-1']);
        $pages = [
            'create' => $this->render(app(BillController::class)->create(CreateBillRequest::create('/', 'GET'))),
            'edit'   => $this->render(app(BillController::class)->edit(EditBillRequest::create('/', 'GET'), $bill)),
        ];

        foreach ($pages as $name => $html) {
            $jobCard = strpos($html, 'id="jobPanelTitle"');
            $block = strpos($html, 'id="headerCheck"');
            $rules = strpos($html, 'id="rulesPanelTitle"');

            $this->assertNotFalse($block, "The {$name} page has no print header block.");
            $this->assertTrue($jobCard < $block && $block < $rules, "The {$name} page shows the block outside the Job Information card.");
            $this->assertStringContainsString('class="hdr-check d-none" id="headerCheck"', $html, "The {$name} page must hide the block until a job is chosen.");
            $this->assertMatchesRegularExpression('/<button type="button" class="hdr-toggle" id="headerToggle" aria-expanded="false" aria-controls="headerBody">/', $html);
            $this->assertMatchesRegularExpression('/<div class="hdr-body" id="headerBody" hidden>/', $html, "The {$name} page must start with the block closed.");
            $this->assertStringContainsString('Print header details of job ', $html);
            $this->assertStringNotContainsString('headerCount', $html, 'The header of the block shows no count.');
            $this->assertStringNotContainsString('Checked for', $html, 'The block shows no total line.');
            $this->assertStringNotContainsString('fields missing', $html);
            // No buttons in the block: the list is all of it
            foreach (['headerReload', 'headerEditJob', 'headerActions', 'Reload from job', 'Edit job', 'fillJobFields'] as $removed) {
                $this->assertStringNotContainsString($removed, $html, "The block has no {$removed}.");
            }
            $this->assertStringContainsString('var jobHeaderUrl = "'.str_replace('/', '\/', route('chevron.cnf.bills.job-header')).'";', $html);
            // The job values stay hidden inputs; the card no longer repeats them as a short list
            $this->assertStringNotContainsString('data-info=', $html);
            $this->assertStringContainsString('type="hidden" name="mate_code"', $html);
        }
    }

    public function test_choosing_a_job_fills_the_bill_and_then_asks_for_the_header_check(): void
    {
        $html = $this->render(app(BillController::class)->create(CreateBillRequest::create('/', 'GET')));

        // The job values are filled by the select handler itself, as before the block existed
        $this->assertStringContainsString("\$('#beNo').val(d.be_no || '');\n", $html);
        $this->assertStringContainsString("\$('#advanceAmount').val('0.00'); // advance belongs to the previous job's customer\n                loadBillRules(d.id);\n                loadHeaderCheck(d.id, null);", $html);
        // A saved bill whose copy lacks a value the job has is pointed at the job select, the one place that loads it
        $this->assertStringContainsString("'Filled in the job. Select the job again to load it.'", $html);
    }

    // ── The Bill Format Guide links (context/plans/111) ──

    public function test_the_forms_link_the_guide_of_the_customers_format_in_a_new_tab(): void
    {
        $job = $this->job(['customer_id' => $this->formatCustomer()->id]);
        $bill = ChevronBill::create(['bill_no' => 'B1', 'branch_id' => self::BRANCH, 'job_id' => $job->id, 'customer_id' => 9]);
        $create = app(BillController::class)->create(CreateBillRequest::create('/', 'GET'));
        $edit = app(BillController::class)->edit(EditBillRequest::create('/', 'GET'), $bill);
        view()->share('errors', new ViewErrorBag);
        auth()->setUser($this->userWith(['cnf.bill.print']));

        $link = 'href="'.route('chevron.cnf.bills.format-guide', ['format' => 'bat']).'"';
        $html = $edit->render();

        $this->assertStringContainsString($link, $html);
        $this->assertStringContainsString('<strong id="formatPreviewName">British American Tobacco</strong>', $html);
        $this->assertMatchesRegularExpression('/id="formatPreviewLink" target="_blank" rel="noopener"/', $html);
        $this->assertMatchesRegularExpression('/class="small mt-2 d-none" id="formatPreview"/', $create->render(), 'No job, no format to preview.');
    }

    public function test_the_forms_have_no_guide_link_without_the_print_permission(): void
    {
        $html = $this->render(app(BillController::class)->create(CreateBillRequest::create('/', 'GET')));

        $this->assertStringNotContainsString('id="formatPreview"', $html);
    }

    public function test_the_bill_list_has_the_guide_button_for_a_user_who_can_print_but_not_create(): void
    {
        $page = app(BillController::class)->index(IndexBillRequest::create('/', 'GET'));
        view()->share('errors', new ViewErrorBag);
        $button = 'href="'.route('chevron.cnf.bills.format-guide').'"';

        auth()->setUser($this->userWith(['cnf.bill.list', 'cnf.bill.print']));
        $html = $page->render();
        $this->assertStringContainsString($button, $html);
        $this->assertStringNotContainsString('href="'.route('chevron.cnf.bills.create').'"', $html);

        auth()->setUser($this->userWith(['cnf.bill.list']));
        $this->assertStringNotContainsString($button, $page->render());
    }

    // ── Helpers ──

    /**
     * The bill columns and job columns a print view reads, `$bill->be_no` and `$bill->job?->etb_date`.
     * Blade comments are removed first.
     *
     * @return list<string>
     */
    private function fieldsReadBy(string $code): array
    {
        $file = $code === BillFormats::GENERAL
            ? resource_path('views/chevron/cnf/bills/print.blade.php')
            : resource_path('views/chevron/cnf/bills/formats/'.$code.'.blade.php');
        $source = preg_replace('/\{\{--.*?--\}\}/s', '', (string) file_get_contents($file));

        preg_match_all('/\$bill->job\??->(\w+)/', $source, $fromJob);
        preg_match_all('/\$bill->(?!job\b)(\w+)/', $source, $fromBill);

        // Beximco prints No. of Cont. through these job methods (LCL, else the count).
        $methods = array_fill_keys(['loadCase', 'containersBySize', 'containerCount', 'textContainerCount'], 'no_of_container');

        return array_values(array_unique(array_map(fn (string $name) => $methods[$name] ?? $name, [...$fromJob[1], ...$fromBill[1]])));
    }

    /**
     * @return array<string, array<string, mixed>> the check, by field key
     */
    private function rows(ChevronJob $job, ?ChevronBill $bill = null, ?ChevronCustomer $customer = null): array
    {
        return collect(BillHeaderFields::check($job, $bill, $customer))->keyBy('key')->all();
    }

    /**
     * A customer with a print format of its own: its bills print their saved values, not the job's
     * (context/plans/053).
     */
    private function formatCustomer(): ChevronCustomer
    {
        DB::table('chevron_customers')->insert(['id' => 9, 'name' => 'Format Ltd', 'bill_format' => 'bat']);

        return ChevronCustomer::findOrFail(9);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function job(array $attributes): ChevronJob
    {
        return ChevronJob::create($attributes + ['job_no' => 'JOB-1', 'branch_id' => self::BRANCH]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  list<string>  $permissions
     */
    private function headerRequest(array $query, array $permissions = ['cnf.bill.list']): IndexBillRequest
    {
        $request = IndexBillRequest::create('/', 'GET', $query);
        $request->setUserResolver(fn () => $this->userWith($permissions));

        return $request;
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  list<string>  $permissions
     * @return array<string, mixed>
     */
    private function header(array $query, array $permissions = ['cnf.bill.list']): array
    {
        return app(BillController::class)->jobHeader($this->headerRequest($query, $permissions))->getData(true);
    }

    private function render(View $view): string
    {
        auth()->setUser($this->userWith([]));
        view()->share('errors', new ViewErrorBag);

        return $view->render();
    }

    /**
     * @param  list<string>  $permissions
     */
    private function userWith(array $permissions): User
    {
        $user = new class extends User
        {
            /** @var list<string> */
            public array $granted = [];

            public function hasPermission(string $permission): bool
            {
                return in_array($permission, $this->granted, true);
            }
        };
        $user->granted = $permissions;
        $user->name = 'Tester';

        return $user;
    }

    private function createSchema(): void
    {
        Schema::create('acc_vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('voucher_no')->nullable();
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('status')->default('posted');
        });

        Schema::create('chevron_customers', function (Blueprint $table) {
            $table->id();
            $table->string('prefix', 20)->nullable();
            $table->string('code', 20)->nullable();
            $table->string('name')->nullable();
            $table->string('address')->nullable();
            $table->string('bill_format')->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_bill')->default(true);
        });

        Schema::create('chevron_expense_heads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('expense_category_id')->nullable();
            $table->boolean('is_bill')->default(true);
            $table->decimal('amount', 15, 2)->nullable();
            $table->boolean('is_active')->default(true);
        });

        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('parent_job_id')->nullable();

            foreach ([
                'job_no', 'party_name', 'party_address', 'goods_name', 'mate_code', 'po_no', 'pack_unit', 'gross_weight_unit',
                'lc_no', 'lca_no', 'be_no', 'hbi_hawb_no', 'invoice_no', 'mbl_mawb_no', 'bl_no', 'currency_type', 'no_of_container',
            ] as $column) {
                $table->string($column)->nullable();
            }

            foreach ([
                'pack_quantity', 'gross_weight', 'net_weight', 'assessable_value', 'currency_rate', 'invoice_value_1', 'invoice_value_2', 'duty_amount',
            ] as $column) {
                $table->decimal($column, 15, 2)->nullable();
            }

            foreach ([
                'be_date', 'invoice_date', 'bl_date', 'delivery_date', 'copy_doc_received_date', 'original_doc_received_date', 'etb_date', 'arrived_date', 'berthing_date',
            ] as $column) {
                $table->date($column)->nullable();
            }

            $table->timestamps();
        });

        Schema::create('chevron_bills', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('bill_serial')->nullable();

            foreach ([
                'bill_no', 'bill_type', 'bill_date', 'delivery_date',
                'goods_description', 'mate_code', 'po_no', 'quantity', 'quantity_unit', 'quantity_remark',
                'gross_weight', 'gross_weight_unit', 'lc_no', 'lc_ref', 'be_no', 'be_date', 'invoice_no',
                'invoice_ref', 'invoice_date', 'bl_no', 'bl_ref', 'bl_date', 'opc_iv_bc_ic', 'hs_code', 'currency_type', 'remarks',
                'commission_on', 'billing_case', 'status', 'assessable_value', 'invoice_value_bdt', 'invoice_value', 'currency_rate',
                'sub_total', 'commission_rate', 'commission_amount', 'total_payable', 'less_customs_duty_tax',
                'income_tax_cnf_com', 'net_payable', 'advance_amount', 'due_amount', 'received_amount',
            ] as $column) {
                $table->text($column)->nullable();
            }

            $table->unsignedBigInteger('job_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_bill_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bill_id');
            $table->unsignedBigInteger('expense_category_id')->nullable();
            $table->unsignedBigInteger('expense_head_id')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('note')->nullable();
            $table->decimal('rate', 15, 2)->nullable();
            $table->decimal('qty', 15, 3)->nullable();
            $table->timestamps();
        });

        Schema::create('chevron_branches', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable();
            $table->string('name')->nullable();
            $table->boolean('is_main')->default(false);
        });

        DB::table('chevron_branches')->insert([
            ['id' => self::BRANCH, 'name' => 'Chattogram'],
            ['id' => self::BRANCH + 1, 'name' => 'Dhaka'],
        ]);
    }
}
