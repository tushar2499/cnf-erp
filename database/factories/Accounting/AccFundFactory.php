<?php

namespace Database\Factories\Accounting;

use App\Models\Accounting\AccFund;
use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A NAS Freights bank account unless forSlug() says otherwise. The company must exist.
 *
 * @extends Factory<AccFund>
 */
class AccFundFactory extends Factory
{
    protected $model = AccFund::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id'       => fn () => Company::where('slug', 'nas-freights')->value('id'),
            'fund_type'        => AccFund::TYPE_BANK,
            'account_name'     => fake()->company(),
            'account_no'       => fake()->unique()->numerify('##########'),
            'account_category' => fake()->randomElement(['Current', 'Savings', 'SND']),
            'bank_name'        => fake()->company().' Bank',
            'branch_name'      => fake()->city(),
            'routing_number'   => fake()->numerify('#########'),
            'is_active'        => true,
        ];
    }

    public function forSlug(string $slug): static
    {
        return $this->state(fn () => ['company_id' => Company::where('slug', $slug)->value('id')]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
