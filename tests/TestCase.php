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
