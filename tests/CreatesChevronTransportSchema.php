<?php

namespace Tests;

use App\Models\Chevron\ChevronJob;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The tables and lookup rows the transport job number, form and import tests (plan 027) share.
 * The full migration chain is MySQL-only, so the tables are built by hand.
 */
trait CreatesChevronTransportSchema
{
    use CreatesChevronCargoTables;

    protected function createTransportSchema(): void
    {
        // The job number query uses a MySQL function and a LIKE pattern with a backslash escape.
        $pdo = DB::connection()->getPdo();
        $pdo->sqliteCreateFunction('SUBSTRING_INDEX', fn (?string $value, string $delimiter, int $count) => $value === null ? null : collect(explode($delimiter, $value))->last(), 3);
        $pdo->sqliteCreateFunction('like', fn (?string $pattern, ?string $value) => $this->mysqlLike($pattern, $value), 2);

        Schema::create('chevron_branches', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->boolean('is_main')->default(false);
            $table->timestamps();
            $table->string('transport_job_prefix', 2)->nullable();
            $table->string('transport_bill_prefix', 2)->nullable();
        });

        foreach (['chevron_services', 'chevron_job_types'] as $lookup) {
            Schema::create($lookup, function (Blueprint $table) use ($lookup) {
                $table->id();
                $table->string('name');
                if ($lookup === 'chevron_job_types') {
                    $table->string('code', 20)->nullable();
                }
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        Schema::create('chevron_job_type_series', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('job_type_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('job_prefix', 2)->default('00');
            $table->string('bill_prefix', 2)->default('00');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['job_type_id', 'branch_id']);
        });

        Schema::create('chevron_ports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('name');
            $table->string('code', 10)->nullable();
            $table->string('prefix', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('chevron_customers', function (Blueprint $table) {
            $table->id();
            $table->string('prefix', 20)->nullable();
            $table->string('code', 20)->nullable();
            $table->string('id_prefix', 20)->nullable();
            $table->string('customer_id', 30)->unique();
            $table->string('name');
            $table->enum('status', ['Active', 'Inactive'])->default('Active');
            $table->timestamps();
        });

        Schema::create('chevron_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_no')->unique();
            $table->unsignedBigInteger('parent_job_id')->nullable();
            $table->unsignedSmallInteger('partial_seq')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('service_id')->nullable();
            $table->unsignedBigInteger('job_type_id')->nullable();
            $table->string('job_category', 20)->default('regular');
            $table->unsignedBigInteger('port_id')->nullable();
            $table->date('job_date')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('party_name')->nullable();
            $table->string('goods_name')->nullable();
            $table->string('hbi_hawb_no')->nullable();
            $table->string('be_no')->nullable();
            $table->date('be_date')->nullable();
            $table->string('bl_no')->nullable();
            $table->string('lc_no')->nullable();
            $table->string('invoice_no')->nullable();
            $table->string('mbl_mawb_no')->nullable();
            $table->decimal('gross_weight', 15, 3)->nullable();
            $table->decimal('net_weight', 15, 3)->nullable();
            $table->decimal('chargeable_weight', 15, 3)->nullable();
            $table->decimal('pack_quantity', 15, 3)->nullable();
            $table->string('pack_unit')->nullable();
            $table->decimal('assessable_value', 15, 2)->nullable();
            $table->string('currency_type')->nullable();
            $table->decimal('currency_rate', 15, 4)->nullable();
            $table->decimal('assessable_value_bdt', 15, 2)->nullable();
            $table->decimal('total_payable_1', 15, 2)->nullable();
            $table->text('remarks')->nullable();
            $table->enum('status', ['Active', 'Pending', 'Closed'])->default('Active');
            $table->timestamps();
        });

        // The packing lines and assessable values of the job form (plan 049)
        (require database_path('migrations/2026_12_20_003047_create_chevron_job_packings_and_assessable_values_tables.php'))->up();
        (require database_path('migrations/2026_12_31_123527_add_chargeable_weight_to_chevron_job_packings_table.php'))->up();
        $this->createCargoTables();

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->nullable();
            $table->string('name');
            $table->enum('type', ['team_leader', 'prepare'])->default('prepare');
            $table->enum('current_status', ['Active', 'Inactive', 'Resigned', 'Terminated'])->default('Active');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('chevron_expense_heads', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('expense_category_id')->nullable();
            $table->boolean('is_bill')->default(true);
            $table->boolean('is_job')->default(false);
            $table->enum('type', ['External', 'Internal'])->default('External');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('chevron_expense_head_employees', function (Blueprint $table) {
            $table->unsignedBigInteger('expense_head_id');
            $table->unsignedBigInteger('employee_id');
        });

        Schema::create('chevron_job_expenses', function (Blueprint $table) {
            $table->id();
            $table->string('expense_no')->unique();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('job_id')->nullable();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->date('date');
            $table->decimal('total_expense_amount', 15, 2)->default(0);
            $table->decimal('total_approved_amount', 15, 2)->default(0);
            $table->enum('status', ['Draft', 'Submitted', 'Approved'])->default('Draft');
            $table->timestamps();
        });

        Schema::create('chevron_job_expense_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('job_expense_id');
            $table->unsignedBigInteger('expense_head_id')->nullable();
            $table->enum('receiptable', ['Yes', 'No'])->default('No');
            $table->decimal('expense_amount', 15, 2)->default(0);
            $table->decimal('approved_amount', 15, 2)->default(0);
            $table->date('expense_date');
            $table->string('note')->nullable();
            $table->timestamps();
        });

        $this->seedTransportLookups();
    }

    /**
     * LIKE the way MySQL reads it: a backslash escapes the next character, % and _ are wildcards.
     */
    private function mysqlLike(?string $pattern, ?string $value): ?int
    {
        if ($pattern === null || $value === null) {
            return null;
        }

        $regex = '';
        $length = strlen($pattern);

        for ($i = 0; $i < $length; $i++) {
            $regex .= match (true) {
                $pattern[$i] === '\\' && $i + 1 < $length => preg_quote($pattern[++$i], '/'),
                $pattern[$i] === '%'                      => '.*',
                $pattern[$i] === '_'                      => '.',
                default                                   => preg_quote($pattern[$i], '/'),
            };
        }

        return (int) preg_match('/^'.$regex.'$/isu', $value);
    }

    /**
     * Services Import 1 and Export 2, job types Import 1 and Export 2, branches Dhaka 5 and Chittagong 6,
     * and the CTG port of Chittagong.
     */
    protected function seedTransportLookups(): void
    {
        $now = now();

        DB::table('chevron_services')->insert([
            ['id' => 1, 'name' => 'Import', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 2, 'name' => 'Export', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('chevron_job_types')->insert([
            ['id' => 1, 'name' => 'Import', 'code' => 'IM', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 2, 'name' => 'Export', 'code' => 'EX', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('chevron_branches')->insert([
            ['id' => 5, 'name' => 'Head Office', 'code' => 'DK', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 6, 'name' => 'Chittagong', 'code' => 'CTG', 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('chevron_ports')->insert([
            ['id' => 1, 'branch_id' => 6, 'name' => 'CTG', 'code' => 'CTG', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function makeChevronJob(string $jobNo, array $attributes = []): ChevronJob
    {
        return ChevronJob::create(array_merge([
            'job_no'    => $jobNo,
            'branch_id' => 6,
            'status'    => 'Active',
        ], $attributes));
    }
}
