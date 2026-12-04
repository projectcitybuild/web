<?php

namespace App\Domains\SecurityAlerts\Data;

enum SecurityAlertSeverity: string
{
    case LOW = 'low';
    case MEDIUM = 'medium';
    case HIGH = 'high';
    case CRITICAL = 'critical';
}
