<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * One parked bank or cash statement file of one fund (plan 057). Its lines are settled in parts;
         * each part is a row of acc_statement_uploads, called a settlement.
         */
        Schema::create('acc_statements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('chevron_account_id')->nullable()->constrained('chevron_accounts')->nullOnDelete();
            $table->foreignId('account_id')->constrained('acc_accounts')->restrictOnDelete();
            $table->foreignId('contra_account_id')->nullable()->constrained('acc_accounts')->nullOnDelete();
            $table->string('file_name');
            $table->char('file_hash', 64);
            $table->date('from_date');
            $table->date('to_date');
            $table->decimal('opening_balance', 18, 2);
            $table->decimal('closing_balance', 18, 2);
            $table->unsignedInteger('lines_total')->default(0);
            $table->unsignedInteger('lines_skipped')->default(0);
            $table->unsignedInteger('lines_settled')->default(0);
            $table->enum('status', ['open', 'settled', 'discarded'])->default('open');
            $table->text('state')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->string('discard_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['chevron_account_id', 'status']);
            $table->index(['account_id', 'status']);
            $table->index('file_hash');
        });

        // A settlement is a posted part of a statement. Both new links restrict on delete.
        Schema::table('acc_statement_uploads', function (Blueprint $table) {
            $table->foreignId('statement_id')->nullable()->after('company_id')->constrained('acc_statements')->restrictOnDelete();
            $table->unsignedSmallInteger('settlement_no')->nullable()->after('statement_id');

            $table->unique(['statement_id', 'settlement_no']);
        });

        Schema::create('acc_statement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('statement_id')->constrained('acc_statements')->cascadeOnDelete();
            $table->unsignedInteger('sheet_row');
            $table->string('reference_no', 30)->unique();
            $table->date('line_date');
            $table->text('details')->nullable();
            $table->enum('money', ['in', 'out']);
            $table->decimal('amount', 18, 2);
            $table->decimal('file_balance', 18, 2)->nullable();
            $table->text('file_chart')->nullable();
            $table->text('file_ledger')->nullable();
            $table->string('line_hash', 120);
            $table->foreignId('chart_account_id')->nullable()->constrained('acc_accounts')->nullOnDelete();
            $table->foreignId('ledger_account_id')->nullable()->constrained('acc_accounts')->nullOnDelete();
            $table->enum('match_status', ['matched', 'head_only', 'unmatched', 'picked'])->default('unmatched');
            $table->string('match_note', 500)->nullable();
            $table->enum('status', ['pending', 'checked', 'settled', 'skipped'])->default('pending');
            $table->foreignId('picked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('picked_at')->nullable();

            // The voucher preview: empty until Check, cleared by Edit ledgers.
            $table->string('voucher_type', 20)->nullable();
            $table->foreignId('debit_account_id')->nullable()->constrained('acc_accounts')->nullOnDelete();
            $table->foreignId('credit_account_id')->nullable()->constrained('acc_accounts')->nullOnDelete();
            $table->string('party_type', 40)->nullable();
            $table->unsignedBigInteger('party_id')->nullable();
            $table->string('party_name')->nullable();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();

            // Set at settle, cleared by an undo.
            $table->foreignId('settlement_id')->nullable()->constrained('acc_statement_uploads')->restrictOnDelete();
            $table->foreignId('voucher_id')->nullable()->constrained('acc_vouchers')->nullOnDelete();
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('settled_at')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['statement_id', 'line_hash']);
            $table->index(['statement_id', 'status']);
            $table->index(['statement_id', 'sheet_row']);
            $table->index('line_date');
        });

        // The history of a statement. Rows are only inserted, never changed or deleted. line_id has no
        // constraint and reference_no is copied, so the history of a discarded statement still reads.
        Schema::create('acc_statement_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('statement_id')->constrained('acc_statements')->restrictOnDelete();
            $table->unsignedBigInteger('line_id')->nullable();
            $table->string('reference_no', 30)->nullable();
            $table->unsignedBigInteger('settlement_id')->nullable();
            $table->string('event', 30);
            $table->text('detail')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['statement_id', 'id']);
            $table->index('line_id');
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('acc_statement_events');
        Schema::dropIfExists('acc_statement_lines');

        Schema::table('acc_statement_uploads', function (Blueprint $table) {
            $table->dropUnique(['statement_id', 'settlement_no']);
            $table->dropConstrainedForeignId('statement_id');
            $table->dropColumn('settlement_no');
        });

        Schema::dropIfExists('acc_statements');
    }
};
