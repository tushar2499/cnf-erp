<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The 2-digit start of the transport job and bill serials of a branch (context/plans/080). Both begin at 20, which
 * those numbers had so far, so no series restarts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chevron_branches', function (Blueprint $table) {
            $table->char('transport_job_prefix', 2)->default('20');
            $table->char('transport_bill_prefix', 2)->default('20');
        });
    }

    public function down(): void
    {
        Schema::table('chevron_branches', function (Blueprint $table) {
            $table->dropColumn(['transport_job_prefix', 'transport_bill_prefix']);
        });
    }
};
