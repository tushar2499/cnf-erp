<?php

namespace Database\Factories\Accounting;

use App\Models\Accounting\AccStatement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * company_id, chevron_account_id and account_id have no factories in this project; pass them in.
 *
 * @extends Factory<AccStatement>
 */
class AccStatementFactory extends Factory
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
            'lines_total'     => 1,
            'lines_skipped'   => 0,
            'lines_settled'   => 0,
            'status'          => AccStatement::STATUS_OPEN,
        ];
    }

    public function settled(): static
    {
        return $this->state(['status' => AccStatement::STATUS_SETTLED, 'settled_at' => now()]);
    }

    public function discarded(): static
    {
        return $this->state(['status' => AccStatement::STATUS_DISCARDED, 'discard_reason' => 'Wrong file']);
    }
}
