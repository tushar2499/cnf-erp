<?php

namespace Tests\Feature\Audit;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\ActivityLog\ActivityLogTestCase;

abstract class AuditTestCase extends ActivityLogTestCase
{
    /**
     * One table per model in each folder of app/Models ('' for the folder itself), with the
     * columns the models may fill. Tables that already exist are left alone.
     */
    protected function createModelTables(string ...$folders): void
    {
        $columns = [];

        foreach ($folders as $folder) {
            foreach (glob(app_path('Models/'.($folder === '' ? '' : "{$folder}/").'*.php')) as $file) {
                $class = 'App\\Models\\'.($folder === '' ? '' : "{$folder}\\").basename($file, '.php');
                /** @var Model $model */
                $model = new $class;
                $columns[$model->getTable()] = array_unique([...($columns[$model->getTable()] ?? []), ...$model->getFillable()]);
            }
        }

        foreach (array_filter($columns, fn (string $name) => ! Schema::hasTable($name), ARRAY_FILTER_USE_KEY) as $name => $fillable) {
            Schema::create($name, function (Blueprint $table) use ($fillable) {
                $table->id();
                foreach (array_diff($fillable, ['id', 'created_at', 'updated_at']) as $column) {
                    str_ends_with($column, '_id') || str_ends_with($column, '_by') && $column !== 'bill_by' && $column !== 'entry_by'
                        ? $table->unsignedBigInteger($column)->nullable()
                        : $table->string($column)->nullable();
                }
                $table->timestamps();
            });
        }
    }

    /**
     * Sign in as a super user on a company page.
     */
    protected function signIn(string $username, int $companyId, string $slug, string $type, string $branchKey, int $branchId = 9): User
    {
        $user = User::where('username', $username)->first() ?? $this->user($username, super: true);

        $this->actingAs($user)->withSession([
            'active_company_id'   => $companyId,
            'active_company_slug' => $slug,
            'active_company_type' => $type,
            $branchKey            => $branchId,
        ]);

        return $user;
    }
}
