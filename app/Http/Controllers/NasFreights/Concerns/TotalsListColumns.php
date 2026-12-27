<?php

namespace App\Http\Controllers\NasFreights\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Amount totals for a server-side list. The page side is nas-freights/_list-totals.blade.php.
 */
trait TotalsListColumns
{
    /**
     * Totals of every row the list filters and searches match, not only the page on screen
     *
     * @param  array<string, string>  $columns  Total name => column or SQL expression written in code, never user input.
     * @return array<string, string>
     */
    protected function listTotals(Builder $filtered, array $columns): array
    {
        $select = collect($columns)->map(fn (string $expression, string $name) => "SUM({$expression}) as {$name}")->implode(', ');

        // The filtered query still has the list's order and page offset.
        $totals = (clone $filtered)->toBase()->reorder()->offset(0)->selectRaw($select)->first();

        return array_map(fn ($total) => number_format((float) $total, 2), (array) $totals);
    }
}
