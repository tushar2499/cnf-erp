<?php

namespace Tests\Feature\Audit;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Activitylog\Models\Activity;

/**
 * A user whose name is on records cannot be deleted, or the records would lose it.
 */
class UserDeleteWithRecordsTest extends AuditTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // On MySQL the audit migration adds this kind of key; SQLite cannot add it afterwards.
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        $this->actingAs($this->user('boss', super: true));
    }

    public function test_a_user_with_records_is_not_deleted(): void
    {
        $user = $this->user('karim');
        DB::table('documents')->insert(['created_by' => $user->id]);

        $this->deleteJson(route('admin.users.destroy', $user))
            ->assertUnprocessable()
            ->assertJson(['message' => 'This user has records. Deactivate the user instead.']);

        $this->assertNotNull(User::find($user->id));
        $this->assertSame(0, Activity::count(), 'A refused delete is not logged.');
    }

    public function test_a_user_without_records_is_deleted(): void
    {
        $user = $this->user('karim');

        $this->deleteJson(route('admin.users.destroy', $user))->assertOk();

        $this->assertNull(User::find($user->id));
    }
}
