<?php

namespace App\Services\Accounting;

use RuntimeException;

/**
 * The uploaded file cannot be parked as a statement. The message is written for the user. When another
 * statement is the reason, its id is carried so the screen can link to it.
 */
class StatementFileException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $statementId = null)
    {
        parent::__construct($message);
    }
}
