<?php

namespace App\Domains\Commands\Data;

enum CommandActorType: string
{
    case PLAYER = 'player';
    case CONSOLE = 'console';
    case COMMAND_BLOCK = 'command_block';
    case RCON = 'rcon';
    case UNKNOWN = 'unknown';
}
