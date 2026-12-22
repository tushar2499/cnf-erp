<?php

namespace Database\Factories\Accounting;

use App\Models\Accounting\AccStatementUpload;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * company_id, chevron_account_id and account_id have no factories in this project; pass them in.
 *
 * @extends Factory<AccStatementUpload>
 */
class AccStatementUploadFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'file_name'       => 'statement.xlsx',
            'file_hash'       => hash('sha256', fake()->uuid()),
            'from_date'       => '2026-10-01',
            'to_date'         => '2026-10-31',
            'opening_balance' => 0,
            'closing_balance' => 1000,
            'money_in'        => 1000,
            'money_out'       => 0,
            'lines_posted'    => 1,
            'lines_skipped'   => 0,
            'status'          => AccStatementUpload::STATUS_POSTED,
        ];
    }

    public function undone(): static
    {
        return $this->state(['status' => AccStatementUpload::STATUS_UNDONE]);
    }
}
