<?php

namespace App\Http\Routes;

enum RoutesWebRedirects: string
{
    case TERMS = 'terms';
    case PRIVACY = 'privacy';
    case WIKI = 'wiki';
    case PORTAL = 'portal';
    case STAFF_APPLY = 'staff-apply';
    case RULES = 'rules';
    case RANKS = 'ranks';
    case STAFF = 'staff';
    case VOTE = 'vote';
    case MAP_ARCHIVE = 'map-archive';
}
