<?php

namespace App\Domains\ItemContentModeration\Data;

enum ItemContentScanStatus: string
{
    case PENDING = 'pending';
    case CLEAN = 'clean';
    case FLAGGED = 'flagged';
    case FAILED = 'failed';
}
