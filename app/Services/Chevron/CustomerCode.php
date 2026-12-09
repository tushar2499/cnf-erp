<?php

namespace App\Services\Chevron;

use App\Models\Chevron\ChevronCustomer;
use Illuminate\Support\Str;

/**
 * The customer code (context/plans/034): the first letter of each word of the name, so "Example Co. Ltd" is "ECL".
 * It is the second part of a bill number. This is the one place a code is made.
 */
class CustomerCode
{
    /** The `code` column holds 20 characters. The room left over is for the number of a repeated code. */
    private const MAX_INITIALS = 17;

    /** For a name with no letter or digit to take. */
    private const FALLBACK = 'CUS';

    /**
     * A word is a run of letters and digits: dots, spaces, "&", brackets, hyphens and slashes only separate words.
     */
    public static function initials(string $name): string
    {
        $words = preg_split('/[^A-Za-z0-9]+/', str_replace("'", '', Str::ascii($name)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $code = strtoupper(implode('', array_map(fn (string $word): string => $word[0], $words)));

        return $code === '' ? self::FALLBACK : substr($code, 0, self::MAX_INITIALS);
    }

    /**
     * The initials, with 2, 3 and so on added while another customer has them.
     */
    public static function unique(string $name, ?int $exceptId = null): string
    {
        $base = self::initials($name);
        $code = $base;

        for ($number = 2; self::isTaken($code, $exceptId); $number++) {
            $code = $base.$number;
        }

        return $code;
    }

    private static function isTaken(string $code, ?int $exceptId): bool
    {
        return ChevronCustomer::where('code', $code)
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();
    }
}
