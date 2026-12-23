<?php

namespace App\Http\Controllers\NasFreights\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Column search rules for DataTables lists whose cells do not match the stored value as typed.
 */
trait SearchesListColumns
{
    /**
     * A date column, found by what the list shows ("20 Aug 2026") or by the stored value.
     */
    protected function whereShownDate(Builder $query, string $column, string $keyword): Builder
    {
        $like = '%'.trim($keyword).'%';

        return $query->where(fn (Builder $q) => $q
            ->where($column, 'like', $like)
            ->orWhereRaw("DATE_FORMAT({$column}, '%d %b %Y') like ?", [$like]));
    }

    /**
     * A job number, spaces ignored on both sides ("NASEXP26017" finds "NAS EXP26017").
     *
     * @param  string  $expression  Column or SQL expression written in code, never user input.
     */
    protected function whereJobNo(Builder $query, string $expression, string $keyword): Builder
    {
        return $query->whereRaw("REPLACE({$expression}, ' ', '') like ?", ['%'.preg_replace('/\s+/', '', $keyword).'%']);
    }

    /**
     * A name, where any run of spaces matches. Saved names can hold double spaces the screen hides.
     */
    protected function whereName(Builder $query, string $column, string $keyword): Builder
    {
        return $query->where($column, 'like', '%'.preg_replace('/\s+/', '%', trim($keyword)).'%');
    }
}
