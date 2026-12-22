<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * One posted bank or cash statement file of one fund. Its vouchers carry
         * source_type "bank.statement" and source_id = this row.
         */
        Schema::create('acc_statement_uploads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('chevron_account_id')->nullable()->constrained('chevron_accounts')->nullOnDelete();
            $table->foreignId('account_id')->constrained('acc_accounts')->restrictOnDelete();
            $table->string('file_name');
            $table->char('file_hash', 64);
            $table->date('from_date');
            $table->date('to_date');
            $table->decimal('opening_balance', 18, 2);
            $table->decimal('closing_balance', 18, 2);
            $table->decimal('money_in', 18, 2)->default(0);
            $table->decimal('money_out', 18, 2)->default(0);
            $table->unsignedInteger('lines_posted')->default(0);
            $table->unsignedInteger('lines_skipped')->default(0);
            $table->enum('status', ['posted', 'undone'])->default('posted');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['account_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acc_statement_uploads');
    }
};
