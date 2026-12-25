<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A booking job typed by hand is CFR, not CFQ.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rename('cfq', 'cfr');
    }

    public function down(): void
    {
        $this->rename('cfr', 'cfq');
    }

    private function rename(string $from, string $to): void
    {
        Schema::table('nas_freights_freight_bookings', function (Blueprint $table) use ($to) {
            $table->string('job_source', 10)->default($to)->change();
        });

        DB::table('nas_freights_freight_bookings')->where('job_source', $from)->update(['job_source' => $to]);
    }
};
