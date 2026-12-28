<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where the next migration keeps what it replaces in British American Tobacco's billing rules, so that it can be
 * rolled back (context/plans/093).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chevron_fix_093', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->unsignedBigInteger('record_id');
            $table->longText('payload')->nullable();
            $table->unique(['kind', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chevron_fix_093');
    }
};
