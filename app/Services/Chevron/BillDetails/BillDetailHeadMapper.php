<?php

namespace App\Services\Chevron\BillDetails;

use Illuminate\Support\Facades\DB;

/**
 * Turns the free text of a bill line ("WHARFRENT CHARGE NO: 26/137500 DT.01.04.2026") into a head key, and lists the
 * keys against the expense heads the database already has (context/plans/046, section 4, sheet Heads).
 */
final class BillDetailHeadMapper
{
    /** The key of a line whose text has no letters at all. */
    public const UNNAMED = 'UNNAMED LINE';

    /**
     * The category a new head starts with when no near head has one. A head cannot be saved without a category, so the
     * sheet never leaves it empty; the user changes it in the `category` column before the import.
     */
    public const DEFAULT_CATEGORY = 'General';

    /** The least similarity, in percent, to offer an existing head as the nearest one. */
    private const NEAREST_PERCENT = 80.0;

    /**
     * The same text always gives the same key: capitals, no brackets, no number or date tail, no digits.
     */
    public function key(string $particular): string
    {
        $text = mb_strtoupper($particular);
        $text = preg_replace('/\([^)]*\)?/u', ' ', $text);
        $text = preg_replace('/\bNO\s*[:.].*$/u', ' ', $text);
        $text = preg_replace('/\bDT\b\.?.*$/u', ' ', $text);
        $text = preg_replace('/[^A-Z& ]+/u', ' ', $text);
        $text = trim(preg_replace('/\s+/u', ' ', $text));

        return $text === '' ? self::UNNAMED : $text;
    }

    /**
     * The expense heads of the database: name, category and whether it is a bill head.
     *
     * @return list<array{name: string, category: string, is_bill: bool}>
     */
    public function existingHeads(): array
    {
        return DB::table('chevron_expense_heads as h')
            ->leftJoin('chevron_expense_categories as c', 'c.id', '=', 'h.expense_category_id')
            ->orderBy('h.id')
            ->get(['h.name', 'c.name as category', 'h.is_bill'])
            ->map(fn ($head) => ['name' => (string) $head->name, 'category' => (string) $head->category, 'is_bill' => (bool) $head->is_bill])
            ->all();
    }

    /**
     * One row for each distinct key of the given particulars.
     *
     * `head` and `category` are what the user edits. A key that matches an existing head by its key takes that head's
     * name and category; any other key offers its own text as the new head's name, and the nearest existing head.
     *
     * @param  list<string>  $particulars  Every particular of every Ready line (repeats count).
     * @param  list<array{name: string, category: string, is_bill: bool}>  $existing
     * @return list<array{key: string, example: string, head: string, category: string, head_exists: string, nearest: string, rows: int}>
     */
    public function rows(array $particulars, array $existing): array
    {
        $byKey = [];
        foreach ($particulars as $particular) {
            $key = $this->key($particular);
            $byKey[$key]['rows'] = ($byKey[$key]['rows'] ?? 0) + 1;
            $byKey[$key]['examples'][$particular] = ($byKey[$key]['examples'][$particular] ?? 0) + 1;
        }

        $known = [];
        foreach ($existing as $head) {
            $key = $this->key($head['name']);
            if (! isset($known[$key]) || ($head['is_bill'] && ! $known[$key]['is_bill'])) {
                $known[$key] = $head;
            }
        }

        $rows = [];
        foreach ($byKey as $key => $data) {
            arsort($data['examples']);
            $example = (string) array_key_first($data['examples']);

            if (isset($known[$key])) {
                $rows[] = ['key' => $key, 'example' => $example, 'head' => $known[$key]['name'], 'category' => $known[$key]['category'], 'head_exists' => 'Yes', 'nearest' => '', 'rows' => $data['rows']];

                continue;
            }

            $near = $this->nearest($key, $known);
            $category = $near !== null && $near['category'] !== '' ? $near['category'] : self::DEFAULT_CATEGORY;

            $rows[] = ['key' => $key, 'example' => $example, 'head' => $key, 'category' => $category, 'head_exists' => 'No', 'nearest' => $near['name'] ?? '', 'rows' => $data['rows']];
        }

        usort($rows, fn (array $a, array $b) => [$b['rows'], $a['key']] <=> [$a['rows'], $b['key']]);

        return $rows;
    }

    /**
     * @param  array<string, array{name: string, category: string, is_bill: bool}>  $known  By key.
     * @return ?array{name: string, category: string, is_bill: bool}
     */
    private function nearest(string $key, array $known): ?array
    {
        $best = null;
        $bestPercent = self::NEAREST_PERCENT;

        foreach ($known as $knownKey => $head) {
            similar_text($key, (string) $knownKey, $percent);
            if ($percent > $bestPercent) {
                $bestPercent = $percent;
                $best = $head;
            }
        }

        return $best;
    }
}
