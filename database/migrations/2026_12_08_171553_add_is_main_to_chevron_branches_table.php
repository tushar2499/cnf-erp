<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // A database made before this migration was recorded has the column already (context/plans/048).
        if (Schema::hasColumn('chevron_branches', 'is_main')) {
            return;
        }

        Schema::table('chevron_branches', function (Blueprint $table) {
            $table->boolean('is_main')->default(false)->after('is_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('chevron_branches', function (Blueprint $table) {
            $table->dropColumn('is_main');
        });
    }
};
