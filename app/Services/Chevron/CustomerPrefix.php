<?php

namespace App\Services\Chevron;

use App\Models\Chevron\ChevronCustomer;

/**
 * The customer prefix (context/plans/048): the second part of a bill number. Every customer has one of its own.
 */
class CustomerPrefix
{
    /** The `prefix` column. */
    public const LENGTH = 20;

    /** Letters and digits only: a "/" would break a bill number apart. */
    public const PATTERN = '/^[A-Z0-9]+$/';

    /**
     * The initials of the name, with 2, 3 and so on added while another customer has them.
     */
    public static function unique(string $name, ?int $exceptId = null): string
    {
        $base = CustomerCode::initials($name);
        $prefix = $base;

        for ($number = 2; self::isTaken($prefix, $exceptId); $number++) {
            $prefix = $base.$number;
        }

        return $prefix;
    }

    /**
     * A typed short form when it can be the prefix, else one made from the name.
     */
    public static function orMake(?string $typed, string $name): string
    {
        $prefix = strtoupper(trim((string) $typed));
        $usable = strlen($prefix) <= self::LENGTH && preg_match(self::PATTERN, $prefix) === 1 && ! self::isTaken($prefix);

        return $usable ? $prefix : self::unique($name);
    }

    private static function isTaken(string $prefix, ?int $exceptId = null): bool
    {
        return ChevronCustomer::where('prefix', $prefix)
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();
    }
}
