<?php

namespace Tests;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    use ChecksAuditStamps;

    /**
     * Chevron tests build their own tables. Job numbering and the job imports all read this one (context/plans/072).
     */
    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('chevron_job_number_changes')) {
            Schema::create('chevron_job_number_changes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('job_id');
                $table->string('old_job_no')->unique();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        // Every Chevron advance balance subtracts the refunds (context/plans/133).
        if (! Schema::hasTable('chevron_money_refunds')) {
            (require database_path('migrations/2026_12_30_122744_create_chevron_money_refunds_table.php'))->up();
            (require database_path('migrations/2026_12_30_145550_create_chevron_money_refund_items_table.php'))->up();
            (require database_path('migrations/2026_12_30_145553_drop_fund_id_from_chevron_money_refunds.php'))->up();
        }
    }

    /**
     * The /api import routes need a super user. This one is not saved, so no users table is needed.
     */
    protected function actingAsImportUser(): static
    {
        $user = (new User)->forceFill(['id' => 1, 'name' => 'Importer', 'is_super' => true, 'is_active' => true]);

        return $this->actingAs($user);
    }

    /**
     * The API imports look up their company, so tests that run one need this table.
     */
    protected function createCompaniesTable(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * The full migration chain is MySQL-only, so run just the activity log migrations.
     */
    protected function createActivityLogTable(): void
    {
        Artisan::call('migrate', [
            '--path'     => glob(database_path('migrations/*activity_log*.php')),
            '--realpath' => true,
        ]);
    }
}
