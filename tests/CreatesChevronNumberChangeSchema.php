<?php

namespace Tests;

use App\Http\Middleware\EnsureBranchSelected;
use App\Http\Middleware\EnsureCompanyAccess;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

/**
 * Jobs, job expenses, bills and vouchers for the tests of a changed number (context/plans/072).
 */
trait CreatesChevronNumberChangeSchema
{
    use CreatesChevronTransportSchema;

    protected function createNumberChangeSchema(): void
    {
        $this->createActivityLogTable();
        $this->createTransportSchema();

        Schema::create('chevron_bills', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('job_id')->nullable();
            $table->string('bill_no')->unique();
            $table->unsignedInteger('bill_serial')->nullable();
            $table->unsignedBigInteger('serial_branch_id')->nullable();
            $table->unsignedSmallInteger('bill_year')->nullable();
            $table->string('bill_suffix', 10)->default('');
            $table->string('statement_bill_no')->nullable();
            $table->timestamps();
            $table->unique(['serial_branch_id', 'bill_year', 'bill_serial', 'bill_suffix']);
        });

        Schema::create('acc_vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('voucher_no')->nullable();
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('source_doc_no')->nullable();
            $table->string('narration')->nullable();
            $table->string('status')->default('posted');
            $table->timestamps();
        });

        Schema::create('acc_voucher_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('voucher_id');
            $table->string('narration')->nullable();
        });

        $this->addAuditColumns();

        session(['active_branch_id' => 6]);
        $this->travelTo('2026-12-08 10:00:00');
    }

    protected function voucher(string $sourceType, int $sourceId, string $docNo, string $narration, string $status = 'posted'): int
    {
        $id = DB::table('acc_vouchers')->insertGetId([
            'voucher_no'    => 'JV-1', 'source_type' => $sourceType, 'source_id' => $sourceId,
            'source_doc_no' => $docNo, 'narration' => $narration, 'status' => $status,
        ]);
        DB::table('acc_voucher_lines')->insert(['voucher_id' => $id, 'narration' => $narration]);

        return $id;
    }

    /**
     * A request to a company route, as a user who may do everything or nothing.
     */
    protected function patchNumber(string $url, string $number, bool $allowed = true): TestResponse
    {
        $user = new class extends User
        {
            public bool $allowed = true;

            public function hasPermission(string $permission): bool
            {
                return $this->allowed;
            }
        };
        $user->forceFill(['id' => 1, 'is_active' => true]);
        $user->allowed = $allowed;

        return $this->withoutMiddleware([EnsureCompanyAccess::class, EnsureBranchSelected::class])
            ->actingAs($user)
            ->patchJson($url, ['number' => $number]);
    }
}
