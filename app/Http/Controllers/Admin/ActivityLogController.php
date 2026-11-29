<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ActivityLog\IndexActivityLogRequest;
use App\Services\ActivityLogExportService;
use App\Services\ActivityLogReportService;
use Symfony\Component\HttpFoundation\Response;

class ActivityLogController extends Controller
{
    public function __construct(private ActivityLogReportService $report) {}

    public function index(IndexActivityLogRequest $request)
    {
        $filters = $this->report->filters($request->validated());

        if ($request->ajax()) {
            return $this->report->dataTable($filters);
        }

        return view('admin.activity-logs.index', [
            'filters' => $filters,
            'options' => $this->report->options(),
        ]);
    }

    public function export(IndexActivityLogRequest $request, string $format, ActivityLogExportService $exporter): Response
    {
        $filters = $this->report->filters($request->validated());

        return $exporter->download($format, $this->report->query($filters), $filters);
    }
}
