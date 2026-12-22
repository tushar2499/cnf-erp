<?php

namespace App\Services\Accounting;

use App\Models\Accounting\AccStatement;
use App\Models\Accounting\AccStatementEvent;
use App\Models\Accounting\AccStatementLine;

/**
 * Writes the history of a statement. Entries are inserted only.
 */
class StatementEventLog
{
    public function record(
        AccStatement $statement,
        string $event,
        string $detail,
        ?int $userId,
        ?AccStatementLine $line = null,
        ?int $settlementId = null,
    ): AccStatementEvent {
        return AccStatementEvent::create([
            'statement_id'  => $statement->id,
            'line_id'       => $line?->id,
            'reference_no'  => $line?->reference_no,
            'settlement_id' => $settlementId,
            'event'         => $event,
            'detail'        => $detail,
            'created_by'    => $userId,
            'created_at'    => now(),
        ]);
    }

    /**
     * One entry for each of many lines, in chunks.
     *
     * @param  iterable<array{line_id: int, reference_no: string, detail: string}>  $rows
     */
    public function recordLines(AccStatement $statement, string $event, iterable $rows, ?int $userId, ?int $settlementId = null): void
    {
        $batch = [];
        $now = now();

        foreach ($rows as $row) {
            $batch[] = [
                'statement_id'  => $statement->id,
                'line_id'       => $row['line_id'],
                'reference_no'  => $row['reference_no'],
                'settlement_id' => $settlementId,
                'event'         => $event,
                'detail'        => $row['detail'],
                'created_by'    => $userId,
                'created_at'    => $now,
            ];

            if (count($batch) === 500) {
                AccStatementEvent::insert($batch);
                $batch = [];
            }
        }

        if ($batch !== []) {
            AccStatementEvent::insert($batch);
        }
    }
}
