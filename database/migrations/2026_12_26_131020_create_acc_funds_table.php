<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fund (bank and cash) accounts of every company, in one table (context/plans/071).
     * "legacy_source" and "legacy_id" name the row a fund was copied from.
     */
    public function up(): void
    {
        if (Schema::hasTable('acc_funds')) {
            return;
        }

        Schema::create('acc_funds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('fund_type', 20)->default('Bank');
            $table->string('account_name');
            $table->string('account_no')->nullable();
            $table->string('account_category', 50)->nullable();
            $table->string('bank_name')->nullable();
            $table->string('branch_name')->nullable();
            $table->string('routing_number', 50)->nullable();
            $table->string('swift_code', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('legacy_source', 60)->nullable();
            $table->unsignedBigInteger('legacy_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'account_no']);
            $table->unique(['legacy_source', 'legacy_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_funds');
    }
};
