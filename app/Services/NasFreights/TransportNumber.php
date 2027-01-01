<?php

namespace App\Services\NasFreights;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Transport booking and customer bill numbers hold the branch code, but the serial belongs to the
 * branch and year, so it goes on when the code changes.
 */
class TransportNumber
{
    /**
     * Next serial of a branch and year, over its own numbers under any code and over every number
     * under the current code.
     *
     * @param  list<string>  $formats  number starts sharing one serial, `%s` in place of the branch code
     */
    public static function nextSerial(Builder $query, string $column, int $branchId, string $code, int $year, array $formats): int
    {
        $numbers = $query->where(function (Builder $match) use ($column, $branchId, $code, $formats) {
            foreach ($formats as $format) {
                $match->orWhere(fn (Builder $one) => $one->where($column, 'like', sprintf($format, '%').'%')
                    ->where(fn (Builder $own) => $own->where('branch_id', $branchId)->orWhere($column, 'like', sprintf($format, $code).'%')));
            }
        })->lockForUpdate()->pluck($column);

        return 1 + (int) $numbers->max(fn (string $number) => (int) Str::after($number, "-{$year}-"));
    }
}
