<?php

namespace Tests\Feature\ActivityLog;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

abstract class ActivityLogTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('email')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_super')->default(false);
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->timestamps();
        });

        $this->addAuditColumns();

        $this->createActivityLogTable();
    }

    protected function user(string $username = 'rahim', bool $super = false, bool $active = true): User
    {
        $user = User::create(['name' => ucfirst($username), 'username' => $username, 'password' => 'secret-pass', 'is_active' => $active]);
        $user->forceFill(['is_super' => $super])->save();

        return $user;
    }

    protected function lastActivity(): Activity
    {
        return Activity::query()->orderByDesc('id')->firstOrFail();
    }
}
