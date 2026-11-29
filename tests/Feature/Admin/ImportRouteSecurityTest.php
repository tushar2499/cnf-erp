<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ImportRouteSecurityTest extends TestCase
{
    private const URL = '/api/admin/employees/import';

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

        $this->createActivityLogTable();
    }

    private function user(string $username, bool $super, bool $active = true): User
    {
        $user = User::create(['name' => $username, 'username' => $username, 'password' => 'secret-pass', 'is_active' => $active]);
        $user->forceFill(['is_super' => $super])->save();

        return $user;
    }

    public function test_every_api_post_route_requires_a_login(): void
    {
        $uris = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/') && in_array('POST', $route->methods(), true))
            ->map(fn ($route) => $route->uri())
            ->values();

        $this->assertNotEmpty($uris);

        foreach ($uris as $uri) {
            $this->postJson('/'.$uri)->assertUnauthorized();
        }

        $this->assertSame(0, Activity::count(), 'A request without a username is not a login attempt.');
    }

    public function test_wrong_password_is_rejected(): void
    {
        $this->user('boss', super: true);

        $this->withBasicAuth('boss', 'wrong')->postJson(self::URL)->assertUnauthorized();

        $this->assertSame(['LOGIN_FAILED'], Activity::pluck('event')->all());
        $this->assertSame('boss', Activity::first()->properties['attempted_login']);
    }

    public function test_inactive_super_user_is_rejected(): void
    {
        $this->user('old-boss', super: true, active: false);

        $this->withBasicAuth('old-boss', 'secret-pass')->postJson(self::URL)->assertUnauthorized();
    }

    public function test_user_who_is_not_super_is_forbidden(): void
    {
        $this->user('clerk', super: false);

        $this->withBasicAuth('clerk', 'secret-pass')->postJson(self::URL)->assertForbidden();
    }

    public function test_super_user_reaches_the_import(): void
    {
        $this->user('boss', super: true);

        $this->withBasicAuth('boss', 'secret-pass')->postJson(self::URL)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_api_health_route_stays_open(): void
    {
        $this->getJson('/api')->assertOk();
    }

    public function test_clear_cache_redirects_a_guest_to_login(): void
    {
        $this->get('/clear-cache')->assertRedirect(route('login'));
    }

    public function test_clear_cache_is_forbidden_without_admin_access(): void
    {
        $this->actingAs($this->user('clerk', super: false))->get('/clear-cache')->assertForbidden();
    }
}
