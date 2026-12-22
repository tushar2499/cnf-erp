<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The two Bill Information entries the job does not have (context/plans/051). The prints that have their boxes
     * show them.
     */
    public function up(): void
    {
        Schema::table('chevron_bills', function (Blueprint $table) {
            if (! Schema::hasColumn('chevron_bills', 'opc_iv_bc_ic')) {
                $table->string('opc_iv_bc_ic')->nullable()->after('bl_date');
            }
            if (! Schema::hasColumn('chevron_bills', 'hs_code')) {
                $table->string('hs_code')->nullable()->after('opc_iv_bc_ic');
            }
        });
    }

    public function down(): void
    {
        Schema::table('chevron_bills', function (Blueprint $table) {
            $table->dropColumn(['opc_iv_bc_ic', 'hs_code']);
        });
    }
};
