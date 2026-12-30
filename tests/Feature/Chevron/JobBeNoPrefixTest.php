<?php

namespace Tests\Feature\Chevron;

use App\Models\Chevron\ChevronJob;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Audit\AuditTestCase;

/** The B/E No box of a new job starts with "C-" (plan 148). */
class JobBeNoPrefixTest extends AuditTestCase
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
        DB::table('chevron_branches')->insert(['id' => self::BRANCH, 'name' => 'Chittagong', 'code' => 'CTG']);

        $this->signIn('karim', 1, 'chevron-lines', 'cnf', 'active_branch_id', self::BRANCH);
    }

    /** What the B/E No box of a form page holds. */
    private function beNoBox(string $url): string
    {
        $html = $this->get($url)->assertOk()->getContent();

        $this->assertSame(1, preg_match('/name="be_no"[^>]*?value="([^"]*)"/', $html, $found), 'The form has a B/E No box.');

        return $found[1];
    }

    #[Test]
    public function a_new_job_starts_with_the_prefix(): void
    {
        $this->assertSame('C-', $this->beNoBox(route('chevron.cnf.jobs.create')));
    }

    #[Test]
    public function the_edit_page_shows_only_what_is_saved(): void
    {
        $job = ChevronJob::create(['job_no' => 'JOB-1', 'branch_id' => self::BRANCH]);

        $this->assertSame('', $this->beNoBox(route('chevron.cnf.jobs.edit', $job)));

        $job->update(['be_no' => '999542']);
        $this->assertSame('999542', $this->beNoBox(route('chevron.cnf.jobs.edit', $job)));
    }
}
