<?php

namespace App\Services\Chevron;

/**
 * The print formats of a customer's bills (context/plans/035). One format for each customer workbook in
 * "Bill Format", each one a view of its own in resources/views/chevron/cnf/bills/formats. A customer that has
 * no format, or one that is not listed here, is printed in the General format.
 */
final class BillFormats
{
    /** The print of a bill whose customer has no format. */
    public const GENERAL_VIEW = 'chevron.cnf.bills.print';

    /** The address value (`?format=general`) that asks for the General print. Never a format code. */
    public const GENERAL = 'general';

    /**
     * The formats a customer can pick, code => name, in the order of the dropdown. General is not in the list:
     * it is "no format". To add a format, add a line here and a view named after the code.
     *
     * @return array<string, string>
     */
    public static function assignable(): array
    {
        return [
            'aristopharma'     => 'Aristopharma',
            'beximco'          => 'Beximco',
            'bat'              => 'British American Tobacco',
            'dbl-pharma'       => 'DBL Pharma',
            'dhaka-ice-cream'  => 'Dhaka Ice Cream',
            'everest'          => 'Everest Pharmaceuticals',
            'healthcare-group' => 'Healthcare Group',
            'nevian'           => 'Nevian Life',
            'nuvista'          => 'Nuvista',
            'padma'            => 'Padma',
            'radiant'          => 'Radiant Group',
            'reckitt'          => 'Reckitt Benckiser',
            'renata'           => 'Renata',
            'smc'              => 'SMC',
            'syngenta'         => 'Syngenta',
        ];
    }

    /**
     * The prints the user can choose on the print page, code => name: General first, then every format.
     * Plan 038.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [self::GENERAL => 'General'] + self::assignable();
    }

    /**
     * The name shown for a code, General for an empty or unknown one.
     */
    public static function name(?string $code): string
    {
        return self::assignable()[$code] ?? 'General';
    }

    public static function isAssignable(mixed $code): bool
    {
        return is_string($code) && array_key_exists($code, self::assignable());
    }

    /**
     * The code of the print a code really gives: the code itself when it is a format with a view, else `general`.
     * The print page shows this, never the raw input (plan 038).
     */
    public static function printedCode(?string $code): string
    {
        return self::viewFor($code) === self::GENERAL_VIEW ? self::GENERAL : (string) $code;
    }

    /**
     * The view that prints a bill in a format. The code is checked against the list before it becomes part of a
     * view name, and a format whose view is missing is printed in General, so a bill always prints.
     */
    public static function viewFor(?string $code): string
    {
        if (! self::isAssignable($code)) {
            return self::GENERAL_VIEW;
        }

        $view = 'chevron.cnf.bills.formats.'.$code;

        return view()->exists($view) ? $view : self::GENERAL_VIEW;
    }
}
