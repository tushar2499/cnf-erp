<?php

namespace App\Http\Requests\Chevron\Job;

/** The packing lines and assessable values of the job form. A request without them is still accepted. */
trait ValidatesJobLines
{
    /**
     * @return array<string, array<int, string>>
     */
    protected function lineRules(): array
    {
        $packing = ['nullable', 'numeric', 'max:999999999999'];

        return [
            'packings'                             => ['sometimes', 'array', 'max:100'],
            'packings.*'                           => ['array'],
            'packings.*.pack_quantity'             => $packing,
            'packings.*.gross_weight'              => $packing,
            'packings.*.net_weight'                => $packing,
            'assessable_values'                    => ['sometimes', 'array', 'max:100'],
            'assessable_values.*'                  => ['array'],
            'assessable_values.*.assessable_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'packings.*.pack_quantity'             => 'pack quantity',
            'packings.*.gross_weight'              => 'gross weight',
            'packings.*.net_weight'                => 'net weight',
            'assessable_values.*.assessable_value' => 'assessable value',
        ];
    }
}
