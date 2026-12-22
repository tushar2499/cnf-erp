<?php

namespace Database\Factories\Accounting;

use App\Models\Accounting\AccStatementEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * statement_id has no factory shortcut here; pass it in.
 *
 * @extends Factory<AccStatementEvent>
 */
class AccStatementEventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event'      => AccStatementEvent::PARKED,
            'detail'     => '20 lines parked.',
            'created_at' => now(),
        ];
    }
}
