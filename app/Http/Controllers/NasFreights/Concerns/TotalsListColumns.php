<?php

namespace App\Http\Controllers\NasFreights\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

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

        $totals = $this->unpagedQuery($filtered)->selectRaw($select)->first();

        return array_map(fn ($total) => number_format((float) $total, 2), (array) $totals);
    }

    /**
     * The filtered query without the list's order and page. Both limit and offset go: an offset alone is not valid SQL.
     */
    protected function unpagedQuery(Builder $filtered): QueryBuilder
    {
        $query = (clone $filtered)->toBase()->reorder();
        $query->limit = $query->offset = null;

        return $query;
    }

    /**
     * Totals of columns held in each row's own currency: one line per currency, the plain number when all is BDT.
     *
     * @param  array<string, string>  $columns  Total name => column or SQL expression written in code, never user input.
     * @return array<string, string>
     */
    protected function listCurrencyTotals(Builder $filtered, array $columns): array
    {
        $select = collect($columns)->map(fn (string $expression, string $name) => "SUM({$expression}) as {$name}")->implode(', ');

        $rows = $this->unpagedQuery($filtered)->select('currency')->selectRaw($select)->groupBy('currency')->orderBy('currency')->get();
        $plain = $rows->count() === 1 && $rows->first()->currency === 'BDT';

        return collect(array_keys($columns))->mapWithKeys(fn (string $name) => [$name => $rows->isEmpty() ? '0.00' : $rows
            ->map(fn (object $row) => ($plain ? '' : $row->currency.' ').number_format((float) $row->{$name}, 2))
            ->implode("\n")])->all();
    }
}
