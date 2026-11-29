<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * No foreign keys: history must survive when a company or branch is deleted.
     * A branch id has meaning only together with its company id.
     */
    public function up(): void
    {
        Schema::table('activity_log', function (Blueprint $table) {
            $table->unsignedBigInteger('company_id')->nullable()->after('log_name');
            $table->unsignedBigInteger('branch_id')->nullable()->after('company_id');
            $table->index('created_at');
            $table->index(['company_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('activity_log', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
            $table->dropIndex(['company_id', 'created_at']);
            $table->dropColumn(['company_id', 'branch_id']);
        });
    }
};
