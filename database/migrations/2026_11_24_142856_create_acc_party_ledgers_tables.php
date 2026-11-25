<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Per-party ledgers. A control head names the level-3 group a company's customers get their own
     * ledger under (code = group code + 4-digit serial). The link table records which ledger belongs to which party.
     */
    public function up(): void
    {
        Schema::create('acc_party_control_heads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('party_type', 20);
            $table->string('role', 20);
            $table->foreignId('group_account_id')->constrained('acc_accounts')->restrictOnDelete();
            $table->unsignedSmallInteger('next_serial')->default(1);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'party_type', 'role'], 'acc_party_heads_unique');
        });

        Schema::create('acc_party_ledgers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('party_type', 20);
            $table->unsignedBigInteger('party_id');
            $table->string('role', 20);
            $table->foreignId('account_id')->constrained('acc_accounts')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'party_type', 'party_id', 'role'], 'acc_party_ledgers_party_unique');
            $table->unique('account_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_party_ledgers');
        Schema::dropIfExists('acc_party_control_heads');
    }
};
