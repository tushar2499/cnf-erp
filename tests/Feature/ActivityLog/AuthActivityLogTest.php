<?php

namespace Tests\Feature\ActivityLog;

use Spatie\Activitylog\Models\Activity;

class AuthActivityLogTest extends ActivityLogTestCase
{
    public function test_login_is_logged(): void
    {
        $user = $this->user();

        $this->post('/login', ['login' => 'rahim', 'password' => 'secret-pass'])->assertRedirect(route('company.select'));

        $activity = $this->lastActivity();
        $this->assertSame('auth', $activity->log_name);
        $this->assertSame('LOGIN', $activity->event);
        $this->assertSame('User logged in', $activity->description);
        $this->assertTrue($activity->causer->is($user));
        $this->assertTrue($activity->subject->is($user));
        $this->assertNull($activity->company_id);
        $this->assertSame(1, Activity::count());
    }

    public function test_wrong_password_is_logged_without_the_password(): void
    {
        $this->user();

        $this->post('/login', ['login' => 'rahim', 'password' => 'wrong-pass']);

        $activity = $this->lastActivity();
        $this->assertSame('LOGIN_FAILED', $activity->event);
        $this->assertNull($activity->causer_id);
        $this->assertSame('rahim', $activity->properties['attempted_login']);
        $this->assertStringNotContainsString('wrong-pass', $activity->properties->toJson());
    }

    public function test_inactive_account_is_logged_as_a_failed_login_only(): void
    {
        $this->user(active: false);

        $this->post('/login', ['login' => 'rahim', 'password' => 'secret-pass'])->assertSessionHasErrors('login');

        $this->assertSame(['LOGIN_FAILED'], Activity::pluck('event')->all());
        $this->assertGuest();
    }

    public function test_logout_is_logged_with_the_user_who_left(): void
    {
        $user = $this->user();

        $this->actingAs($user)->post('/logout')->assertRedirect(route('login'));

        $activity = $this->lastActivity();
        $this->assertSame('LOGOUT', $activity->event);
        $this->assertTrue($activity->causer->is($user));
    }

    public function test_profile_update_is_logged_with_old_and_new_values(): void
    {
        $user = $this->user();

        $this->actingAs($user)->put('/profile', ['name' => 'Rahim Uddin', 'username' => 'rahim'])->assertSessionHasNoErrors();

        $activity = $this->lastActivity();
        $this->assertSame('profile', $activity->log_name);
        $this->assertSame('UPDATE', $activity->event);
        $this->assertSame('Updated profile: Rahim Uddin', $activity->description);
        $this->assertSame('Rahim', $activity->properties['old']['name']);
        $this->assertSame('Rahim Uddin', $activity->properties['attributes']['name']);
    }

    public function test_password_change_is_logged_without_any_password(): void
    {
        $user = $this->user();

        $this->actingAs($user)->put('/profile/password', [
            'current_password'      => 'secret-pass',
            'password'              => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertSessionHasNoErrors();

        $activity = $this->lastActivity();
        $this->assertSame('PASSWORD_CHANGE', $activity->event);
        $this->assertSame('Changed password: Rahim', $activity->description);
        $this->assertArrayNotHasKey('attributes', $activity->properties->toArray());
        $this->assertStringNotContainsString('brand-new-pass', $activity->properties->toJson());
        $this->assertStringNotContainsString($user->fresh()->password, $activity->properties->toJson());
    }
}
