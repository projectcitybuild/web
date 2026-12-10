<?php

namespace App\Core\Data;

enum NotificationChannel: string
{
    case MAIL = 'mail';
    case DISCORD = 'discord';
}
