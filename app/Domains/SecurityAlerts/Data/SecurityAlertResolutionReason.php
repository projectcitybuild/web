<?php

namespace App\Domains\SecurityAlerts\Data;

enum SecurityAlertResolutionReason: string
{
    case CONFIRMED_VIOLATION = 'confirmed_violation';
    case FALSE_POSITIVE = 'false_positive';
    case HANDLED_RESOLVED = 'handled_resolved';
    case OTHER = 'other';
}
