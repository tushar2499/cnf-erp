<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\Response;

/**
 * Downloads of the activity log. CSV is streamed and has no limit; PDF and Excel are built in
 * memory, so they refuse very large results.
 */
class ActivityLogExportService
{
    private const HEADINGS = ['#', 'Date & Time', 'User', 'Company', 'Module', 'Action', 'Description', 'IP Address', 'Browser'];

    private const LIMITS = ['pdf' => 2000, 'xlsx' => 20000];

    public function __construct(private ActivityLogReportService $report) {}

    /**
     * @param  'pdf'|'xlsx'|'csv'  $format
     * @param  Builder<Activity>  $query  From ActivityLogReportService::query()
     * @param  array<string, mixed>  $filters
     */
    public function download(string $format, Builder $query, array $filters): Response
    {
        $limit = self::LIMITS[$format] ?? null;

        if ($limit !== null && (clone $query)->toBase()->count() > $limit) {
            return back()->with('error', 'More than '.number_format($limit).' entries. Choose a shorter period or download CSV.');
        }

        $query->orderByDesc('activity_log.created_at')->orderByDesc('activity_log.id');
        $name = 'user-activity-'.$filters['from_date'].'-to-'.$filters['to_date'].'.'.$format;

        return match ($format) {
            'csv'  => $this->csv($query, $name),
            'xlsx' => $this->xlsx($query, $name),
            'pdf'  => Pdf::loadView('shared.activity-log.pdf', [
                'headings' => self::HEADINGS,
                'rows'     => $this->rows($query),
                'filters'  => $filters,
            ])->setPaper('a4', 'landscape')->download($name),
        };
    }

    /**
     * @param  Builder<Activity>  $query
     * @return \Generator<int, list<int|string>>
     */
    private function rows(Builder $query): \Generator
    {
        $number = 0;

        foreach ($query->lazy(500) as $activity) {
            yield [++$number, ...array_values($this->report->row($activity))];
        }
    }

    /**
     * @param  Builder<Activity>  $query
     */
    private function csv(Builder $query, string $name): Response
    {
        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // lets Excel read UTF-8
            fputcsv($out, self::HEADINGS, ',', '"', '');

            foreach ($this->rows($query) as $row) {
                // A cell starting with = + - @ would run as a formula when the file is opened.
                fputcsv($out, array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : $v, $row), ',', '"', '');
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  Builder<Activity>  $query
     */
    private function xlsx(Builder $query, string $name): Response
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet()->setTitle('User Activity');
        $sheet->fromArray(self::HEADINGS, null, 'A1');
        $sheet->getStyle('A1:I1')->getFont()->setBold(true);

        $line = 1;

        foreach ($this->rows($query) as $row) {
            $line++;

            foreach ($row as $column => $value) {
                // Text type on purpose: logged text must never be read as a formula.
                $sheet->setCellValueExplicit([$column + 1, $line], $value, is_int($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
            }
        }

        foreach (range('A', 'I') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(fn () => $writer->save('php://output'), $name, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
