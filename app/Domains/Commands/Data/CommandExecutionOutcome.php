<?php

namespace App\Domains\Commands\Data;

enum CommandExecutionOutcome: string
{
    case SUCCESS = 'success';
    case FAILURE = 'failure';
    case UNKNOWN = 'unknown';
}
