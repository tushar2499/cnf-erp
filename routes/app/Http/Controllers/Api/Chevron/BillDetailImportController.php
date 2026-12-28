<?php

namespace App\Http\Controllers\Api\Chevron;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Http\Controllers\Controller;
use App\Services\ActivityLogService;
use App\Services\Chevron\BillDetails\BillDetailImporter;
use App\Services\Chevron\BillDetails\BillDetailWorkbookReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Uploads the workbook that `chevron:export-bill-details` makes and saves the lines of the statement bills
 * (context/plans/046). It can be uploaded again and again: a bill that already has lines is skipped, so a failed
 * or partial upload is finished by uploading the same file once more.
 */
class BillDetailImportController extends Controller
{
    /** The usual reasons a bill is left out, in words. Any other reason is shown by its code. */
    private const WAITING = [
        'job_not_found'      => 'job not found',
        'job_other_customer' => 'job of another customer',
        'no_amount'          => 'no amount in the statement',
        'job_conflict'       => 'job number used by different bills',
        'net_negative'       => 'paid duty above the bill',
        'no_bill_date'       => 'no bill date',
        'bill_date_odd'      => 'bill date after today or not of the year',
        'customer_not_found' => 'customer not found',
        'head_missing'       => 'expense head missing',
        'amount_changed'     => 'bill amount changed',
        'lines_mismatch'     => 'lines differ from their total',
        'job_has_same_type'  => 'possible double of a bill of the same job',
        'customer_mismatch'  => 'number belongs to another customer',
    ];

    public function __construct(
        private ActivityLogService $activityLogService,
        private BillDetailWorkbookReader $reader,
        private BillDetailImporter $importer,
    ) {}

    /** What an upload would do. Nothing is written. */
    public function preview(Request $request): JsonResponse
    {
        $workbook = $this->workbook($request);

        if ($workbook instanceof JsonResponse) {
            return $workbook;
        }

        return response()->json($this->importer->preview($workbook));
    }

    /** Creates the missing heads, then fills up to one batch of bills. `remaining` says whether to upload again. */
    public function import(Request $request): JsonResponse
    {
        $workbook = $this->workbook($request);

        if ($workbook instanceof JsonResponse) {
            return $workbook;
        }

        $result = $this->importer->import($workbook);

        $response = ['message' => $this->message($result)] + $result;

        $this->activityLogService->logImport(ActivityLogNameEnum::CHEVRON_BILL, 'bill details', $response, 'chevron-lines');

        return response()->json($response);
    }

    /**
     * The workbook of the request, or the answer to send when it cannot be read.
     *
     * @return array<string, mixed>|JsonResponse
     */
    private function workbook(Request $request): array|JsonResponse
    {
        $this->validateFile($request);

        if (! extension_loaded('zip')) {
            return response()->json(['message' => 'The server is missing the PHP "zip" extension required to read .xlsx files.'], 500);
        }

        set_time_limit(0);
        ini_set('memory_limit', '768M');

        try {
            return $this->reader->read($request->file('file')->getPathname());
        } catch (Throwable $error) {
            return response()->json(['message' => 'Could not read the file: '.$error->getMessage()], 422);
        }
    }

    /** @param  array<string, mixed>  $result */
    private function message(array $result): string
    {
        $message = $result['bills_filled'].' bill(s) filled, '.$result['bills_created'].' new bill(s) created, '.$result['receipts_created'].' advance receipt(s) created.'.($result['jobs_created'] > 0 ? ' '.$result['jobs_created'].' missing job(s) registered.' : '');

        // A bill whose chunk was rolled back is a real failure. The others only wait for something to be corrected.
        $reasons = array_count_values(array_column($result['failed'], 'reason'));
        $errors = $reasons['write_error'] ?? 0;
        unset($reasons['write_error']);
        arsort($reasons);

        $message .= match (true) {
            $errors > 0               => ' '.$errors.' bill(s) could not be saved because of an error: see "failed", then upload the same file again.',
            $result['remaining'] > 0  => ' Not finished yet: '.$result['remaining'].' more can be saved, upload the same file again.',
            default                   => ' Finished: nothing is left to save from this file.',
        };

        if ($reasons !== []) {
            $list = array_map(fn (string $reason, int $count) => $count.' '.(self::WAITING[$reason] ?? $reason), array_keys($reasons), $reasons);
            $message .= ' '.array_sum($reasons).' bill(s) need a correction first and were left out ('.implode(', ', $list).'): see "failed".';
        }

        return $message;
    }

    private function validateFile(Request $request): void
    {
        $request->validate(
            ['file' => 'required|file|mimes:xlsx|max:51200'],
            [
                'file.required' => 'Please select a file to upload.',
                'file.file'     => 'The uploaded value is not a valid file.',
                'file.mimes'    => 'Only the .xlsx workbook made by chevron:export-bill-details is allowed.',
                'file.max'      => 'The file size must not exceed 50 MB.',
            ]
        );
    }
}
