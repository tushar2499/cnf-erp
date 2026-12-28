<?php

namespace App\Enums\Activity;

enum AccountMappingActivityEnum: string
{
    case CREATE = 'Created mapping';
    case UPDATE = 'Updated mapping';
    case DELETE = 'Deleted mapping';
    case LEDGER_HEADS = 'Saved ledger heads';
    case FUND_LEDGER = 'Set fund ledger';
    case CUSTOMER_LEDGERS = 'Created customer ledgers';
}
