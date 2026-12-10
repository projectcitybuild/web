<?php

namespace App\Http\Routes;

enum RoutesApi: string
{
    case VERSION = 'version';
    case V3 = 'v3.';
    case DISCORD = 'discord.';
    case USERS_ROLES = 'users.roles';
    case PLAYERS_MAIL = 'players.mail.';
    case INDEX = 'index';
    case STORE = 'store';
    case UNREAD_COUNT = 'unread-count';
    case SHOW = 'show';
    case READ = 'read';
    case UNREAD = 'unread';
    case DESTROY = 'destroy';
}
