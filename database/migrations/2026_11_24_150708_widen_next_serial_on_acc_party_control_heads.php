<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Party ledger serials keep counting past 9999 (10000, 10001 ...), so the counter needs more than a small integer.
     */
    public function up(): void
    {
        Schema::table('acc_party_control_heads', function (Blueprint $table) {
            $table->unsignedInteger('next_serial')->default(1)->change();
        });
    }

    public function down(): void
    {
        Schema::table('acc_party_control_heads', function (Blueprint $table) {
            $table->unsignedSmallInteger('next_serial')->default(1)->change();
        });
    }
};
