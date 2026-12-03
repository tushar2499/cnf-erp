<?php

namespace App\Http\Controllers\Api\Chevron;

/**
 * Chittagong branch (ID 6) job expense importer for single-sheet workbooks such as
 * "DHK_JOB_EXP_FOR_CTG_JOB" (Dhaka-prepared expenses of Chittagong jobs).
 *
 * Same columns and rules as CtgJobExpenseStatementImportController; the only difference is the
 * sheet: the first sheet is read whatever its name, instead of "Job_Exp_Statement".
 */
class CtgJobExpenseSheetImportController extends CtgJobExpenseStatementImportController
{
    /**
     * @param  array<int, string>  $sheetNames
     */
    protected function resolveSheetName(array $sheetNames): string
    {
        if ($sheetNames === []) {
            throw new \RuntimeException('The workbook has no sheets.');
        }

        return $sheetNames[0];
    }
}
