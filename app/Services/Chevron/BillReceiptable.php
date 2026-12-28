<?php

namespace App\Services\Chevron;

use App\Models\Chevron\ChevronExpenseHead;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Whether a bill item is receiptable when nothing is saved on it, and the value the bill form preselects
 * (context/plans/092). The lists are the ones the paper bill of each format follows (context/plans/035, D16).
 */
class BillReceiptable
{
    public const YES = 'Yes';

    public const NO = 'No';

    /**
     * Per bill format. An item gets the opposite of `default` when its head is one of `heads`, its head name holds one
     * of `words`, or its category is one of `categories`. A head name starting with `except` always gets `default`.
     * A format not listed here has no such blocks: every item is NO.
     */
    private const RULES = [
        'beximco' => [
            'default' => self::YES,
            'heads'   => ['DOCUMENTATION CHARGE', 'AGENCY COMMISSION'],
        ],
        'everest' => [
            'default' => self::YES,
            'words'   => ['DOCUMENTATION', 'CONSIGNMENT', 'ASSESSMENT EXPENSE', 'EXAMINE EXPENSE', 'HANDLING CHARGE', 'AGENCY COMMISSION'],
        ],
        'nuvista' => [
            'default' => self::YES,
            'words'   => ['DOCUMENTATION', 'ON CHASSIS DELIVERY PERMISSION', 'ON CHASIS DELIVERY PERMISSION', 'CUSTOMS HANDLING', 'SERVICE CHARGE', 'AGENCY COMMISSION'],
        ],
        'bat' => [
            'default'    => self::NO,
            'categories' => ['CUSTOMS', 'PORT CHARGE', 'PORT & JETTY', 'PORT', 'JETTY EXPENSES', 'JETTY EXPENSE', 'SHIPPING EXPENSES', 'DEPOT CHARGE'],
            'words'      => ['WELFARE', 'SURVEY', 'CHASIS CONTAINER', 'CHASSIS CONTAINER', 'WHARF', 'SHIPPING', 'FREIGHT', 'NOC', 'EMPTY CONTAINER', 'DF VAT'],
            'except'     => 'VAT ON',
        ],
        // The four formats with an "as per" column (context/plans/097): NO prints "As per agreement".
        'healthcare-group' => [
            'default' => self::YES,
            'words'   => ['ASSESSMENT', 'EXAMINE', 'LABOUR CHARGE', 'LABOR CHARGE', 'CHASSIS PERMISSION', 'RED WAIVE', 'AGENCY COMMISSION'],
        ],
        'dbl-pharma' => [
            'default' => self::YES,
            'words'   => ['ASSESSMENT', 'EXAMINE', 'LABOUR CHARGE', 'LABOR CHARGE', 'CHASSIS PERMISSION', 'RED WAIVE', 'AGENCY COMMISSION'],
        ],
        'nevian' => [
            'default' => self::YES,
            'words'   => ['AGENCY COMMISSION', 'LABOR', 'LABOUR', 'PRIOR PERMISSION', 'DRUGS CLEARANCE', 'IGM AMENDMENT', 'IP COLLECT'],
        ],
        'radiant' => [
            'default' => self::YES,
            'words'   => ['CUSTOMS HANDLING', 'HYSTER', 'AGENCY COMMISSION'],
        ],
    ];

    public static function fromRule(?string $format, ?string $head, ?string $category): string
    {
        $rule = self::RULES[$format] ?? null;

        if (! $rule) {
            return self::NO;
        }

        $head = strtoupper(trim((string) $head));

        if (isset($rule['except']) && str_starts_with($head, $rule['except'])) {
            return $rule['default'];
        }

        $matched = in_array($head, $rule['heads'] ?? [], true)
            || Str::contains($head, $rule['words'] ?? [])
            || in_array(strtoupper(trim((string) $category)), $rule['categories'] ?? [], true);

        if (! $matched) {
            return $rule['default'];
        }

        return $rule['default'] === self::YES ? self::NO : self::YES;
    }

    /**
     * The rules as the bill form needs them: per format its default, and the heads that get the other value. So the
     * lists are not written a second time in JavaScript.
     *
     * @param  Collection<int, ChevronExpenseHead>  $heads
     * @param  Collection<int, string>  $categoryNames  keyed by category id
     * @return array<string, array{default: string, headIds: list<int>}>
     */
    public static function formRules(Collection $heads, Collection $categoryNames): array
    {
        return collect(self::RULES)->map(fn (array $rule, string $format) => [
            'default' => $rule['default'],
            'headIds' => $heads
                ->filter(fn (ChevronExpenseHead $head) => self::fromRule($format, $head->name, $categoryNames->get($head->expense_category_id)) !== $rule['default'])
                ->pluck('id')->values()->all(),
        ])->all();
    }
}
