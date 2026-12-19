<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every customer has a prefix and no two have the same one (context/plans/048). The migration before this one filled
 * them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chevron_customers', function (Blueprint $table) {
            $table->string('prefix', 20)->nullable(false)->change();
            $table->unique('prefix');
        });
    }

    public function down(): void
    {
        Schema::table('chevron_customers', function (Blueprint $table) {
            $table->dropUnique(['prefix']);
            $table->string('prefix', 20)->nullable()->change();
        });
    }
};
