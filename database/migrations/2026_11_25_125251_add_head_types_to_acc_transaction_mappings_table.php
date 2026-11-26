<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One group can hold several kinds of control head, so a rule records which one its group head means
     * (customer, fund or branch). Empty when the head is a ledger.
     */
    public function up(): void
    {
        Schema::table('acc_transaction_mappings', function (Blueprint $table) {
            $table->string('debit_head_type', 20)->nullable()->after('debit_account_id');
            $table->string('credit_head_type', 20)->nullable()->after('credit_account_id');
        });
    }

    public function down(): void
    {
        Schema::table('acc_transaction_mappings', function (Blueprint $table) {
            $table->dropColumn(['debit_head_type', 'credit_head_type']);
        });
    }
};
