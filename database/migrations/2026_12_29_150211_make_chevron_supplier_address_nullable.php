<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A supplier's address is optional (context/plans/112). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chevron_suppliers', function (Blueprint $table) {
            $table->text('address')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('chevron_suppliers')->whereNull('address')->update(['address' => '']);

        Schema::table('chevron_suppliers', function (Blueprint $table) {
            $table->text('address')->nullable(false)->change();
        });
    }
};
