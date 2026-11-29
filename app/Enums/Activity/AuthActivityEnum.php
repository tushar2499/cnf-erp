<?php

namespace App\Enums\Activity;

enum AuthActivityEnum: string
{
    case LOGIN = 'User logged in';
    case LOGOUT = 'User logged out';
    case LOGIN_FAILED = 'Failed login attempt';
}
