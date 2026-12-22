<?php

namespace Database\Factories\Accounting;

use App\Models\Accounting\AccStatementLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * statement_id and reference_no depend on the statement; pass them in.
 *
 * @extends Factory<AccStatementLine>
 */
class AccStatementLineFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sheet_row'    => fake()->unique()->numberBetween(1, 100000),
            'reference_no' => fn (array $attributes) => 'STM0001-R'.str_pad((string) $attributes['sheet_row'], 4, '0', STR_PAD_LEFT),
            'line_date'    => '2026-10-05',
            'details'      => fake()->sentence(4),
            'money'        => 'in',
            'amount'       => 1000,
            'file_balance' => 1000,
            'file_chart'   => '',
            'file_ledger'  => '',
            'line_hash'    => fn () => 'bankstmt:1:'.sha1(fake()->uuid()),
            'match_status' => AccStatementLine::MATCH_UNMATCHED,
            'status'       => AccStatementLine::STATUS_PENDING,
        ];
    }

    public function settled(): static
    {
        return $this->state(['status' => AccStatementLine::STATUS_SETTLED, 'settled_at' => now()]);
    }
}
