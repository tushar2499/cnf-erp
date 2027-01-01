<?php

namespace App\Http\Requests\Chevron\Job;

use App\Models\Chevron\ChevronCargoType;
use App\Models\Chevron\ChevronJobCargoLine;
use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** The packing lines, assessable values and cargo lines of the job form. A request without them is still accepted. */
trait ValidatesJobLines
{
    /**
     * @return array<string, array<int, mixed>>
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
            'packings.*.chargeable_weight'         => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'assessable_values'                    => ['sometimes', 'array', 'max:100'],
            'assessable_values.*'                  => ['array'],
            'assessable_values.*.assessable_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'cargo_lines'                          => ['sometimes', 'array', 'max:100'],
            'cargo_lines.*'                        => ['array'],
            'cargo_lines.*.load_type'              => ['required', Rule::in(array_keys(ChevronJobCargoLine::LOAD_TYPES))],
            'cargo_lines.*.cargo_type_id'          => ['nullable', 'integer', $this->typeOfItsLoadType()],
            'cargo_lines.*.quantity'               => ['nullable', 'integer', 'min:1', 'max:999999999'],
            'cargo_lines.*.container_no'           => ['nullable', 'string', 'max:10000'],
        ];
    }

    /** A line may only name a type of its own load type: a container type or a package type. */
    private function typeOfItsLoadType(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $loadType = (string) $this->input(Str::replaceLast('cargo_type_id', 'load_type', $attribute));

            if (! ChevronCargoType::whereKey($value)->where('load_type', $loadType)->exists()) {
                $fail('The selected type does not match the load type.');
            }
        };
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
            'packings.*.chargeable_weight'         => 'chargeable weight',
            'assessable_values.*.assessable_value' => 'assessable value',
            'cargo_lines.*.load_type'              => 'load type',
            'cargo_lines.*.cargo_type_id'          => 'type',
            'cargo_lines.*.quantity'               => 'quantity',
            'cargo_lines.*.container_no'           => 'container number',
        ];
    }
}
