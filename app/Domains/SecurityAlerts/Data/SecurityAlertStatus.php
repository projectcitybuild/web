<?php

namespace App\Domains\SecurityAlerts\Data;

enum SecurityAlertStatus: string
{
    case OPEN = 'open';
    case INVESTIGATING = 'investigating';
    case CLOSED = 'closed';
}
