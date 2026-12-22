<?php

namespace App\Services\Chevron;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

/**
 * Reads one sheet of the Dhaka workbook for the DHK job and job expense imports.
 */
class DhkWorkbookReader
{
    /**
     * The rows under the header row, which is the first one with "Job No" in column C.
     * Values are raw (a date is an Excel serial number) and a formula cell gives the result Excel saved.
     *
     * @param  list<string>  $sheetNames  the first one in the file is read, else the active sheet
     * @return list<list<mixed>>
     *
     * @throws RuntimeException when the sheet has no header row
     */
    public function rows(string $pathname, array $sheetNames, string $lastColumn): array
    {
        $reader = IOFactory::createReaderForFile($pathname);
        $reader->setReadDataOnly(true);

        $name = array_values(array_intersect($sheetNames, $reader->listWorksheetNames($pathname)))[0] ?? null;
        if ($name !== null) {
            $reader->setLoadSheetsOnly([$name]);
        }

        $spreadsheet = $reader->load($pathname);
        $sheet = $name === null ? $spreadsheet->getActiveSheet() : $spreadsheet->getSheetByName($name);
        $rows = $sheet->rangeToArray('A1:'.$lastColumn.$sheet->getHighestDataRow(), null, false, false, false);

        $header = null;
        foreach ($rows as $index => $row) {
            if (preg_match('/^job no:?$/i', trim((string) ($row[2] ?? ''))) === 1) {
                $header = $index;
                break;
            }
        }

        if ($header === null) {
            throw new RuntimeException("No 'Job No' header in column C of sheet '{$sheet->getTitle()}'.");
        }

        $data = array_slice($rows, $header + 1);

        foreach ($data as $offset => $row) {
            foreach ($row as $column => $value) {
                if (! is_string($value) || ! str_starts_with($value, '=')) {
                    continue;
                }

                $cell = $sheet->getCell(Coordinate::stringFromColumnIndex($column + 1).($header + $offset + 2));
                if ($cell->isFormula()) {
                    $data[$offset][$column] = $cell->getOldCalculatedValue();
                }
            }
        }

        return $data;
    }
}
