<?php

namespace Tests\Feature\ActivityLog;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;

class ActivityLogServiceTest extends ActivityLogTestCase
{
    private function service(): ActivityLogService
    {
        return app(ActivityLogService::class);
    }

    private function onPath(string $path): void
    {
        $this->app->instance('request', Request::create($path, 'POST', server: [
            'REMOTE_ADDR'     => '10.0.0.5',
            'HTTP_USER_AGENT' => 'TestBrowser/1.0',
        ]));
    }

    private function inCompanySession(): void
    {
        session([
            'active_company_id'      => 2,
            'active_branch_id'       => 11,
            'nas_freights_branch_id' => 22,
            'nas_trading_branch_id'  => 33,
        ]);
    }

    public function test_log_stores_who_what_and_from_where(): void
    {
        $actor = $this->user('rahim');
        $subject = $this->user('karim');
        $this->actingAs($actor);
        $this->onPath('/chevron/customers');

        $this->service()->log(
            logName: ActivityLogNameEnum::PROFILE,
            description: 'Updated profile: Karim',
            subject: $subject,
            additionalProperties: ['attributes' => ['name' => 'Karim']],
            event: 'UPDATE',
        );

        $activity = $this->lastActivity();

        $this->assertSame('profile', $activity->log_name);
        $this->assertSame('UPDATE', $activity->event);
        $this->assertSame('Updated profile: Karim', $activity->description);
        $this->assertTrue($activity->causer->is($actor));
        $this->assertTrue($activity->subject->is($subject));
        $this->assertSame('10.0.0.5', $activity->properties['ip_address']);
        $this->assertSame('TestBrowser/1.0', $activity->properties['user_agent']);
        $this->assertSame('Karim', $activity->properties['attributes']['name']);
    }

    public function test_secrets_are_redacted_at_any_depth(): void
    {
        $secrets = ['password', 'password_confirmation', 'current_password', 'new_password', 'new_password_confirmation',
            'portal_password', 'remember_token', 'token', '_token', 'access_token', 'refresh_token', 'secret', 'api_key'];

        $this->service()->log(
            logName: ActivityLogNameEnum::PROFILE,
            description: 'x',
            additionalProperties: [
                'attributes' => array_fill_keys($secrets, 'plain-value'),
                'old'        => ['nested' => ['portal_password' => 'plain-value']],
            ],
        );

        $this->assertStringNotContainsString('plain-value', $this->lastActivity()->properties->toJson());
    }

    public function test_changes_returns_only_changed_columns_with_old_values(): void
    {
        $user = $this->user('rahim');
        $this->travel(1)->minutes();
        $original = $user->getRawOriginal();

        $user->update(['name' => 'Rahim Uddin', 'username' => 'rahim']);

        $this->assertSame(
            ['attributes' => ['name' => 'Rahim Uddin'], 'old' => ['name' => 'Rahim']],
            $this->service()->changes($user, $original),
        );
    }

    public function test_changes_ignores_a_value_that_is_only_written_differently(): void
    {
        $user = $this->user('rahim');
        $user->update(['employee_id' => 5]);
        $user = $user->fresh();
        $original = $user->getRawOriginal();

        // A form sends "5.0"; the database still holds 5.
        $user->update(['employee_id' => '5.0', 'name' => 'Rahim Uddin']);

        $this->assertSame(['name' => 'Rahim Uddin'], $this->service()->changes($user, $original)['attributes']);
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function companyPaths(): array
    {
        return [
            'chevron'      => ['/chevron/customers', 11],
            'nas freights' => ['/nas-freights/customers', 22],
            'nas trading'  => ['/nas-trading/customers', 33],
        ];
    }

    #[DataProvider('companyPaths')]
    public function test_company_and_branch_come_from_the_session_on_company_pages(string $path, int $branchId): void
    {
        $this->onPath($path);
        $this->inCompanySession();

        $this->service()->log(ActivityLogNameEnum::PROFILE, 'x');

        $this->assertSame(2, (int) $this->lastActivity()->company_id);
        $this->assertSame($branchId, (int) $this->lastActivity()->branch_id);
    }

    public function test_session_company_is_ignored_outside_company_pages(): void
    {
        $this->inCompanySession();

        foreach (['/admin/users', '/api/chevron/jobs/import', '/profile', '/login'] as $path) {
            $this->onPath($path);

            $this->service()->log(ActivityLogNameEnum::PROFILE, 'x');

            $this->assertNull($this->lastActivity()->company_id, $path);
            $this->assertNull($this->lastActivity()->branch_id, $path);
        }
    }

    public function test_a_company_given_by_the_caller_wins(): void
    {
        $this->onPath('/chevron/customers');
        $this->inCompanySession();

        $this->service()->log(ActivityLogNameEnum::PROFILE, 'x', companyId: 3, branchId: null);

        $this->assertSame(3, (int) $this->lastActivity()->company_id);
        $this->assertNull($this->lastActivity()->branch_id);
    }

    public function test_module_labels_are_readable(): void
    {
        $this->assertSame('Auth', ActivityLogNameEnum::AUTH->label());
        $this->assertSame('Profile', ActivityLogNameEnum::PROFILE->label());
    }

    public function test_cleanup_is_scheduled_daily(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('activitylog:clean --force')->assertSuccessful();
    }
}
