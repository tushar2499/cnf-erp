<?php

namespace App\Enums\Activity;

enum VoucherActivityEnum: string
{
    case CREATE = 'Created voucher';
    case UPDATE = 'Updated voucher';
    case CANCEL = 'Cancelled voucher';
    case POST = 'Posted voucher';
}
