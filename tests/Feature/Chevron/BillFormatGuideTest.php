<?php

namespace Tests\Feature\Chevron;

use App\Http\Controllers\Chevron\BillFormatGuideController;
use App\Http\Requests\Chevron\Bill\ViewBillFormatGuideRequest;
use App\Models\User;
use App\Services\Chevron\BillFormats;
use App\Services\Chevron\BillSample;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/**
 * The Bill Format Guide (context/plans/111). No table is created: the guide must work without the database.
 */
class BillFormatGuideTest extends TestCase
{
    public function test_every_print_renders_the_sample_without_the_database_and_without_the_format_dropdown(): void
    {
        DB::enableQueryLog();

        foreach (array_keys(BillFormats::options()) as $code) {
            $html = view(BillFormats::viewFor($code), BillSample::viewData($code))->render();

            $this->assertStringContainsString('SAMPLE-JOB-0001', $html, "The {$code} sample print has no job number.");
            $this->assertStringNotContainsString('id="printFormat"', $html, "The {$code} sample print has the format dropdown.");
        }

        $this->assertSame([], DB::getQueryLog(), 'The sample must not read or write the database.');
    }

    public function test_no_print_shows_a_round_off_line(): void
    {
        foreach (array_keys(BillFormats::options()) as $code) {
            $data = BillSample::viewData($code);
            $this->assertNotSame(0.0, (float) $data['bill']->round_off, 'The sample bill must be a rounded one.');

            $html = view(BillFormats::viewFor($code), $data)->render();

            $this->assertStringNotContainsStringIgnoringCase('round off', $html, "The {$code} print shows the round off line.");
            $this->assertStringNotContainsString($data['bill']->roundOffText, $html, "The {$code} print shows the round off amount.");
        }
    }

    public function test_every_row_of_the_guide_is_found_in_its_print(): void
    {
        $conditional = array_fill_keys(['aristopharma', 'dbl-pharma', 'dhaka-ice-cream', 'healthcare-group', 'padma', 'radiant', 'reckitt'], ['Invoice Value BDT'])
            + array_fill_keys(['nevian', 'syngenta'], ['ETB Date']);

        foreach (array_keys(BillFormats::options()) as $code) {
            $rows = $this->rows($code);
            $lost = array_values(array_filter($rows, fn (array $row): bool => $row['values'] === []));

            // These prints show a field only in the case the sample is not, and the row says which
            $this->assertSame($conditional[$code] ?? [], array_column($lost, 'label'), "The {$code} print shows these fields, but their sample value is not found in it.");

            foreach ($lost as $row) {
                $this->assertStringContainsString('(printed only when ', $row['field']);
            }

            $money = ['Bill No', 'Job No', 'Charge lines', 'Commission', 'VAT', 'Total Payable', 'Due Amount', 'Amount in words'];
            $this->assertSame([], array_values(array_diff($money, array_column($rows, 'label'))), "The {$code} guide lost these rows.");
        }
    }

    public function test_a_row_says_the_form_and_the_field_the_value_is_typed_on(): void
    {
        $beximco = collect($this->rows('beximco'))->keyBy('label');

        $this->assertSame(['Customer form', 'Name'], [$beximco['Party Name']['form'], $beximco['Party Name']['field']]);
        $this->assertSame(['Job form', 'B/E No'], [$beximco['B.E No']['form'], $beximco['B.E No']['field']]);
        $this->assertSame(['Bill form', 'HS Code'], [$beximco['HS Code']['form'], $beximco['HS Code']['field']]);
        $this->assertSame(['Job form', 'Supplier'], [$beximco['Supplier/Export Name']['form'], $beximco['Supplier/Export Name']['field']]);
        $this->assertNotContains('Supplier/Export Name', array_column($this->rows('renata'), 'label'));
        // Beximco prints the HBL/HAWB No in the B/L No box, Renata the MBL/MAWB No
        $this->assertSame('HBL/HAWB No', $beximco['MAWB. B.L No']['field']);
        $this->assertSame('MBL/MAWB No', collect($this->rows('renata'))->keyBy('label')['MAWB. B.L No']['field']);
    }

    /** Plan 152: the sample rate has four decimals, so the guide shows that a print keeps them all. */
    public function test_every_print_with_a_currency_rate_shows_all_its_decimals(): void
    {
        foreach (['general', 'dbl-pharma', 'everest', 'healthcare-group', 'nevian', 'renata', 'smc', 'syngenta'] as $code) {
            $rate = collect($this->rows($code))->keyBy('label')['Currency Rate'];

            $this->assertSame(['119.7534'], $rate['values'], "The {$code} print does not show the whole rate.");
        }
    }

    /** Plan 152: the Healthcare shipment reference and the Reckitt job address. */
    public function test_the_guide_says_where_the_healthcare_and_reckitt_values_are_typed(): void
    {
        $healthcare = collect($this->rows('healthcare-group'))->keyBy('label');
        $typedOn = fn (string $label): array => [$healthcare[$label]['form'], $healthcare[$label]['field']];

        $this->assertSame(['Job form', 'Supplier'], $typedOn('Supplier/Export Name'));
        $this->assertSame(['Job form', 'Not on the job form'], $typedOn('B.L Date'));
        $this->assertSame(['Job form', 'Gross Weight'], $typedOn('Weight'));
        $this->assertSame(['Job form', 'Chargeable Weight'], $typedOn('Chargeable Weight'));

        $address = collect($this->rows('reckitt'))->keyBy('label')['Address'];

        $this->assertSame(['Job form', 'Party Address'], [$address['form'], $address['field']]);
        $this->assertSame(['45 Sample Plant Road, Gazipur-1700'], $address['values']);
    }

    public function test_the_routes_need_the_bill_print_permission(): void
    {
        $routes = app('router')->getRoutes();

        $this->assertSame('chevron.cnf.bills.format-guide', $routes->match(Request::create('/chevron/cnf/bills/format-guide'))->getName());
        $this->assertSame('chevron.cnf.bills.format-guide.sample', $routes->match(Request::create('/chevron/cnf/bills/format-guide/bat/sample'))->getName());

        $this->assertFalse($this->guideRequest([], [])->authorize());
        $this->assertTrue($this->guideRequest()->authorize());
    }

    public function test_an_unknown_format_has_no_sample(): void
    {
        $this->expectException(NotFoundHttpException::class);

        app(BillFormatGuideController::class)->sample($this->guideRequest(), 'no-such-format');
    }

    public function test_the_page_shows_the_chosen_format_and_falls_back_to_general(): void
    {
        $page = app(BillFormatGuideController::class)->index($this->guideRequest(['format' => 'nevian']));

        $this->assertSame('nevian', $page->getData()['format']);
        $this->assertNotEmpty($page->getData()['rows']);

        foreach (['no-such-format', ['nevian']] as $odd) {
            $this->assertSame('general', app(BillFormatGuideController::class)->index($this->guideRequest(['format' => $odd]))->getData()['format']);
        }

        auth()->setUser($this->userWith(['cnf.bill.print']));
        view()->share('errors', new ViewErrorBag);
        $html = $page->render();

        $this->assertStringContainsString('src="'.route('chevron.cnf.bills.format-guide.sample', 'nevian').'"', $html);
        $this->assertStringContainsString('<th scope="col">Data on bill</th>', $html);
        $this->assertStringContainsString('data-values=', $html);
    }

    /** Plan 115: a search box above the table, and a row for when nothing matches. */
    public function test_the_page_has_a_search_box_for_the_table(): void
    {
        $page = app(BillFormatGuideController::class)->index($this->guideRequest());

        auth()->setUser($this->userWith(['cnf.bill.print']));
        view()->share('errors', new ViewErrorBag);
        $html = $page->render();

        $this->assertMatchesRegularExpression('/<input[^>]*id="guideSearch"[^>]*placeholder="Search a name, e\.g\. LC No"/', $html);
        $this->assertMatchesRegularExpression('/<tr id="guideNoMatch" class="d-none">\s*<td colspan="3"[^>]*>No field matches<\/td>/', $html);
    }

    /**
     * @return list<array{label: string, form: string, field: string, values: list<string>}>
     */
    private function rows(string $code): array
    {
        $data = BillSample::viewData($code);

        return BillSample::rows($code, $data['bill'], view(BillFormats::viewFor($code), $data)->render());
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  list<string>  $permissions
     */
    private function guideRequest(array $query = [], array $permissions = ['cnf.bill.print']): ViewBillFormatGuideRequest
    {
        $request = ViewBillFormatGuideRequest::create('/', 'GET', $query);
        $request->setUserResolver(fn () => $this->userWith($permissions));

        return $request;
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
}
