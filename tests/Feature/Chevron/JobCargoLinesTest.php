<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronCargoType;
use App\Models\Chevron\ChevronJob;
use App\Models\Chevron\ChevronJobCargoLine;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Audit\AuditTestCase;

/** Container and LCL lines of the Chevron job form, and the cargo type list behind them (plan 091). */
class JobCargoLinesTest extends AuditTestCase
{
    private const BRANCH = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createModelTables('', 'Accounting', 'Chevron');

        // Columns the app sets itself, so no model lists them as fillable.
        Schema::table('chevron_jobs', function (Blueprint $table) {
            $table->unsignedBigInteger('parent_job_id')->nullable();
            $table->unsignedInteger('partial_seq')->nullable();
        });

        DB::table('companies')->insert(['id' => 1, 'name' => 'Chevron Lines', 'slug' => 'chevron-lines', 'is_active' => 1]);
        DB::table('chevron_branches')->insert(['id' => self::BRANCH, 'name' => 'Office', 'code' => 'CTG']);
        DB::table('chevron_job_types')->insert(['id' => 1, 'name' => 'Import', 'code' => 'IM']);
        DB::table('chevron_ports')->insert(['id' => 1, 'name' => 'Chittagong', 'code' => 'CGP']);
        DB::table('chevron_cargo_types')->insert([
            ['id' => 1, 'load_type' => 'container', 'name' => '20GP', 'is_active' => 1],
            ['id' => 2, 'load_type' => 'container', 'name' => '40HC', 'is_active' => 1],
            ['id' => 3, 'load_type' => 'container', 'name' => 'OLD-SIZE', 'is_active' => 0],
            ['id' => 4, 'load_type' => 'lcl', 'name' => 'Carton', 'is_active' => 1],
        ]);
    }

    private function onChevron(): User
    {
        return $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', self::BRANCH);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'job_type_id' => 1, 'port_id' => 1, 'party_name' => 'Acme', 'goods_name' => 'Cotton',
            'job_date'    => '2026-12-28', 'hbi_hawb_no' => 'HBL-1', 'status' => 'Active',
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function line(string $loadType, mixed $type = '', mixed $quantity = '', string $number = ''): array
    {
        return ['load_type' => $loadType, 'cargo_type_id' => $type, 'quantity' => $quantity, 'container_no' => $number];
    }

    #[Test]
    public function container_and_lcl_lines_are_saved_and_the_job_keeps_the_container_totals(): void
    {
        $this->onChevron();

        $this->post(route('chevron.cnf.jobs.store'), $this->payload(['cargo_lines' => [
            $this->line('container', 2, 2, 'MSCU1, MSCU2'),
            $this->line('container', 1, 1, 'TGHU3'),
            $this->line('lcl', 4, 120, 'IGNORED'),
            $this->line('container'),
        ]]))->assertSessionHasNoErrors()->assertRedirect();

        $job = ChevronJob::sole();
        $this->assertSame(['3', 'MSCU1, MSCU2, TGHU3'], [$job->no_of_container, $job->container_no]);

        $this->assertSame(3, $job->cargoLines()->count());
        $this->assertSame('40HC', $job->cargoLines[0]->cargoType->name);

        $lcl = $job->cargoLines[2];
        $this->assertSame(['lcl', 120, 'Carton'], [$lcl->load_type, $lcl->quantity, $lcl->cargoType->name]);
        $this->assertNull($lcl->container_no);
    }

    #[Test]
    public function an_update_replaces_the_lines_and_a_request_without_lines_keeps_them(): void
    {
        $this->onChevron();
        $this->post(route('chevron.cnf.jobs.store'), $this->payload(['cargo_lines' => [$this->line('container', 1, 2, 'MSCU1')]]));
        $job = ChevronJob::sole();

        $this->put(route('chevron.cnf.jobs.update', $job), $this->payload(['goods_name' => 'Yarn']))->assertSessionHasNoErrors();
        $this->assertSame(1, $job->cargoLines()->count());
        $this->assertSame('2', $job->fresh()->no_of_container);

        $this->put(route('chevron.cnf.jobs.update', $job), $this->payload(['cargo_lines' => [$this->line('lcl', 4, 5)]]))
            ->assertSessionHasNoErrors();
        $this->assertSame(['lcl'], $job->cargoLines()->pluck('load_type')->all());
        $this->assertNull($job->fresh()->no_of_container);
        $this->assertNull($job->fresh()->container_no);
    }

    #[Test]
    public function an_unknown_load_type_a_type_of_the_other_load_type_and_a_zero_quantity_are_rejected(): void
    {
        $this->onChevron();

        $this->post(route('chevron.cnf.jobs.store'), $this->payload(['cargo_lines' => [
            $this->line('bulk', 1, 0),
            $this->line('lcl', 2, 1),
            $this->line('container', 99, 1),
        ]]))->assertSessionHasErrors([
            'cargo_lines.0.load_type', 'cargo_lines.0.quantity', 'cargo_lines.1.cargo_type_id', 'cargo_lines.2.cargo_type_id',
        ]);

        $this->assertSame(0, ChevronJob::count());
    }

    #[Test]
    public function a_partial_job_copies_the_cargo_lines(): void
    {
        $this->onChevron();
        $this->post(route('chevron.cnf.jobs.store'), $this->payload(['cargo_lines' => [$this->line('container', 1, 2, 'MSCU1')]]));

        $this->post(route('chevron.cnf.jobs.partial.store', ChevronJob::sole()))->assertSessionHasNoErrors();

        $partial = ChevronJob::whereNotNull('parent_job_id')->sole();
        $this->assertSame([2], $partial->cargoLines->pluck('quantity')->all());
        $this->assertSame(2, ChevronJobCargoLine::count());
    }

    #[Test]
    public function a_count_typed_as_text_stays_until_a_quantity_replaces_it(): void
    {
        $this->onChevron();
        $this->post(route('chevron.cnf.jobs.store'), $this->payload());
        $job = ChevronJob::sole();
        $job->update(['no_of_container' => '2x40', 'container_no' => 'MSCU1']);

        $this->get(route('chevron.cnf.jobs.edit', $job))->assertOk()
            ->assertSee('data-saved="2x40"', false)
            ->assertSee('>MSCU1</textarea>', false);

        $this->put(route('chevron.cnf.jobs.update', $job), $this->payload(['cargo_lines' => [$this->line('container', '', '', 'MSCU1')]]));
        $this->assertSame('2x40', $job->fresh()->no_of_container);

        $this->put(route('chevron.cnf.jobs.update', $job), $this->payload(['cargo_lines' => [$this->line('container', 2, 2, 'MSCU1')]]));
        $this->assertSame('2', $job->fresh()->no_of_container);
    }

    #[Test]
    public function the_form_and_the_view_page_show_the_lines_and_an_inactive_type_the_job_uses(): void
    {
        $this->onChevron();

        $this->get(route('chevron.cnf.jobs.create'))->assertOk()
            ->assertSee('name="cargo_lines[0][load_type]"', false)
            ->assertSee('Select package type')
            ->assertDontSee('OLD-SIZE');

        $this->post(route('chevron.cnf.jobs.store'), $this->payload(['cargo_lines' => [
            $this->line('container', 3, 2, 'MSCU1'), $this->line('lcl', 4, 7),
        ]]));
        $job = ChevronJob::sole();

        $this->get(route('chevron.cnf.jobs.edit', $job))->assertOk()->assertSee('OLD-SIZE');
        $this->get(route('chevron.cnf.jobs.show', $job))->assertOk()
            ->assertSeeInOrder(['No of Container', 'LCL Package Qty', '7', 'Container / Package Type', 'OLD-SIZE', 'MSCU1', 'LCL', 'Carton'])
            ->assertDontSee('<div class="info-lbl">Container No</div>', false);
    }

    #[Test]
    public function the_backfill_gives_an_old_job_one_line_once(): void
    {
        DB::table('chevron_jobs')->insert([
            ['id' => 1, 'no_of_container' => '3', 'container_no' => 'MSCU1'],
            ['id' => 2, 'no_of_container' => '2x40', 'container_no' => null],
            ['id' => 3, 'no_of_container' => null, 'container_no' => ''],
        ]);
        $migration = require glob(database_path('migrations/*_fill_chevron_job_cargo_lines_from_columns.php'))[0];

        $migration->up();
        $migration->up();

        $this->assertSame(
            [[1, 'container', 3, 'MSCU1'], [2, 'container', null, null]],
            ChevronJobCargoLine::orderBy('job_id')->get()
                ->map(fn (ChevronJobCargoLine $line) => [(int) $line->job_id, $line->load_type, $line->quantity, $line->container_no])
                ->all(),
        );
    }

    #[Test]
    public function quick_add_returns_the_new_type_and_puts_it_at_the_end_of_its_group(): void
    {
        $this->onChevron();
        DB::table('chevron_cargo_types')->where('id', 2)->update(['sort_order' => 5]);
        DB::table('chevron_cargo_types')->where('id', 4)->update(['sort_order' => 9]);

        $response = $this->postJson(route('chevron.settings.cargo-types.store'), ['load_type' => 'container', 'name' => '45HC'])->assertOk();

        $type = ChevronCargoType::where('name', '45HC')->sole();
        $response->assertJson(['id' => $type->id, 'name' => '45HC']);
        $this->assertSame(['container', 6], [$type->load_type, $type->sort_order]);
        $this->assertTrue($type->is_active);
    }

    #[Test]
    public function the_line_dropdowns_list_their_own_types_and_offer_add_new_only_with_the_create_permission(): void
    {
        $row = fn () => view('chevron.cnf.jobs._cargo-line', [
            'i' => 0, 'line' => null, 'errors' => new ViewErrorBag, 'cargoTypes' => ChevronCargoType::all()->toBase()->groupBy('load_type'),
        ])->render();

        $this->onChevron();
        $html = $row();
        $this->assertSame(2, substr_count($html, 'value="__add_new__"'));
        [$containers, $packages] = explode('data-lookup="lcl"', $html);
        $this->assertStringContainsString('>40HC</option>', $containers);
        $this->assertStringNotContainsString('>Carton</option>', $containers);
        $this->assertStringContainsString('>Carton</option>', $packages);
        $this->get(route('chevron.cnf.jobs.create'))->assertOk()->assertSee('initCargoChoices', false);

        $this->actingAs($this->user('guest', super: false));
        $this->assertStringNotContainsString('__add_new__"', $row());
    }

    #[Test]
    public function the_cargo_types_page_adds_edits_and_deletes_types_of_both_load_types(): void
    {
        $this->onChevron();
        $this->get(route('chevron.settings.cargo-types.index'))->assertOk()->assertSee('typesTable', false);

        foreach (['container', 'lcl'] as $loadType) {
            $this->postJson(route('chevron.settings.cargo-types.store'), ['load_type' => $loadType, 'name' => 'New One', 'sort_order' => 9])
                ->assertOk();
        }
        $type = ChevronCargoType::where(['load_type' => 'lcl', 'name' => 'New One'])->sole();

        $this->postJson(route('chevron.settings.cargo-types.store'), ['load_type' => 'lcl', 'name' => 'New One'])
            ->assertJsonValidationErrors('name');
        $this->postJson(route('chevron.settings.cargo-types.store'), ['name' => 'No Group'])->assertJsonValidationErrors('load_type');

        $this->putJson(route('chevron.settings.cargo-types.update', $type->id), ['load_type' => 'lcl', 'name' => 'New One', 'is_active' => 0])
            ->assertOk();
        $this->assertFalse($type->fresh()->is_active);

        $this->getJson(route('chevron.settings.cargo-types.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJsonFragment(['name' => 'New One', 'load_type_label' => 'LCL']);

        $this->deleteJson(route('chevron.settings.cargo-types.destroy', $type->id))->assertOk();
        $this->assertNull($type->fresh());
    }

    #[Test]
    public function a_type_used_on_a_job_is_not_deleted_or_moved_to_the_other_load_type(): void
    {
        $this->onChevron();
        $this->post(route('chevron.cnf.jobs.store'), $this->payload(['cargo_lines' => [$this->line('lcl', 4, 5)]]));

        $this->deleteJson(route('chevron.settings.cargo-types.destroy', 4))->assertStatus(422);
        $this->putJson(route('chevron.settings.cargo-types.update', 4), ['load_type' => 'container', 'name' => 'Carton'])
            ->assertJsonValidationErrors('load_type');

        $this->assertSame('lcl', ChevronCargoType::findOrFail(4)->load_type);
    }

    #[Test]
    public function the_mbl_mawb_number_is_hidden_on_the_job_pages_and_its_value_stays(): void
    {
        $this->onChevron();
        $this->post(route('chevron.cnf.jobs.store'), $this->payload(['mbl_mawb_no' => 'MBL-77']));
        $job = ChevronJob::sole();

        $edit = $this->get(route('chevron.cnf.jobs.edit', $job))->assertOk()->getContent();
        $this->assertMatchesRegularExpression(
            '/<div class="col-md-3 d-none">\s*<label class="form-label">MBL\/MAWB No<\/label>\s*<input[^>]*value="MBL-77"/',
            $edit,
        );

        $this->assertMatchesRegularExpression(
            '/<div class="info-cell d-none">\s*<div class="info-lbl">MBL\/MAWB No<\/div>/',
            $this->get(route('chevron.cnf.jobs.show', $job))->assertOk()->getContent(),
        );
        $this->get(route('chevron.cnf.jobs.print', $job))->assertOk()
            ->assertSee('<td class="lbl" style="display:none">MBL/MAWB No</td>', false)
            ->assertSee('<td class="val" style="display:none">MBL-77</td>', false)
            ->assertSee('MBL/MAWB Date');

        $this->assertSame('MBL-77', $job->fresh()->mbl_mawb_no);
    }

    #[Test]
    public function the_cargo_types_page_needs_its_permission(): void
    {
        $this->actingAs($this->user('guest', super: false))->withSession([
            'active_company_id' => 1, 'active_company_slug' => 'chevron-lines', 'active_company_type' => 'cnf',
            'active_branch_id'  => self::BRANCH,
        ]);

        $this->get(route('chevron.settings.cargo-types.index'))->assertForbidden();
        $this->postJson(route('chevron.settings.cargo-types.store'), ['load_type' => 'lcl', 'name' => 'Sack'])->assertForbidden();
    }
}
