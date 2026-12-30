<?php

namespace Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The two tables the bill form reads to list bank accounts (context/plans/142), for tests that build their schema by hand.
 */
trait CreatesFundTables
{
    protected function createFundTables(): void
    {
        if (! Schema::hasTable('companies')) {
            Schema::create('companies', function (Blueprint $table) {
                $table->id();
                $table->string('slug');
            });
        }

        Schema::create('acc_funds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->string('fund_type');
            $table->string('account_name');
            $table->string('account_no')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('branch_name')->nullable();
            $table->boolean('is_active');
        });
    }
}
