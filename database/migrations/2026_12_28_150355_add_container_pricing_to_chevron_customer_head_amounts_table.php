<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A customer's fixed charge can be per container, with some containers free, and can carry a VAT percentage
     * (context/plans/093). Charges saved before stay per consignment with no VAT.
     */
    public function up(): void
    {
        if (Schema::hasColumn('chevron_customer_head_amounts', 'charge_basis')) {
            return;
        }

        Schema::table('chevron_customer_head_amounts', function (Blueprint $table) {
            $table->string('charge_basis', 12)->default('consignment')->after('amount');
            $table->unsignedSmallInteger('free_containers')->default(0)->after('charge_basis');
            $table->decimal('vat_rate', 5, 2)->nullable()->after('free_containers');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('chevron_customer_head_amounts', 'charge_basis')) {
            return;
        }

        Schema::table('chevron_customer_head_amounts', function (Blueprint $table) {
            $table->dropColumn(['charge_basis', 'free_containers', 'vat_rate']);
        });
    }
};
