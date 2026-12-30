<?php

namespace Database\Factories\Chevron;

use App\Models\Chevron\ChevronMoneyRefund;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The branch, customer and fund account are the caller's: none of them has a factory.
 *
 * @extends Factory<ChevronMoneyRefund>
 */
class ChevronMoneyRefundFactory extends Factory
{
    protected $model = ChevronMoneyRefund::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'refund_no'     => 'RF'.fake()->unique()->numerify('######'),
            'refund_date'   => fake()->date(),
            'customer_name' => fake()->company(),
            'pay_type'      => 'Cash',
            'amount'        => fake()->numberBetween(100, 5000),
        ];
    }
}
