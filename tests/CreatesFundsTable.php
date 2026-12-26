<?php

namespace Tests;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

trait CreatesFundsTable
{
    /**
     * The shared fund table (context/plans/071) and the fund_id column on the document tables that exist by now.
     * Funds belong to a company, so the row of $companySlug is added when the test has none; null adds no row.
     */
    protected function createFundsTable(?string $companySlug = 'nas-freights'): void
    {
        if (! Schema::hasTable('companies')) {
            $this->createCompaniesTable();
        }

        foreach (['131020_create_acc_funds_table', '131024_add_fund_id_to_fund_documents'] as $migration) {
            (require database_path("migrations/2026_12_26_{$migration}.php"))->up();
        }

        if ($companySlug && ! DB::table('companies')->where('slug', $companySlug)->exists()) {
            DB::table('companies')->insert(['name' => Str::headline($companySlug), 'slug' => $companySlug]);
        }
    }
}
