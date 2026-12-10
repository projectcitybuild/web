<?php

use App\Http\Routes\RoutesWebRedirects;
use Illuminate\Support\Facades\Route;

Route::permanentRedirect('terms', 'https://portal.projectcitybuild.com/books/legal-and-compliance/page/terms-of-service')
    ->name(RoutesWebRedirects::TERMS);

Route::permanentRedirect('privacy', 'https://portal.projectcitybuild.com/books/legal-and-compliance/page/privacy-policy')
    ->name(RoutesWebRedirects::PRIVACY);

Route::permanentRedirect('wiki', 'https://wiki.projectcitybuild.com')
    ->name(RoutesWebRedirects::WIKI);

Route::permanentRedirect('portal', 'https://portal.projectcitybuild.com/')
    ->name(RoutesWebRedirects::PORTAL);

Route::permanentRedirect('staff-apply', 'https://tally.so/r/yPMkZd')
    ->name(RoutesWebRedirects::STAFF_APPLY);

Route::permanentRedirect('rules', 'https://portal.projectcitybuild.com/books/rules/page/community-rules')
    ->name(RoutesWebRedirects::RULES);

Route::permanentRedirect('ranks', 'https://portal.projectcitybuild.com/books/player-ranks/page/list-of-ranks')
    ->name(RoutesWebRedirects::RANKS);

Route::permanentRedirect('staff', 'https://portal.projectcitybuild.com/books/list-of-staff/page/active')
    ->name(RoutesWebRedirects::STAFF);

Route::permanentRedirect('vote', 'https://portal.projectcitybuild.com/books/server-voting/page/server-voting')
    ->name(RoutesWebRedirects::VOTE);

Route::permanentRedirect('map-archive', 'https://portal.projectcitybuild.com/books/map-archive/page/map-archive')
    ->name(RoutesWebRedirects::MAP_ARCHIVE);

Route::permanentRedirect('login', 'https://projectcitybuild.com/auth/login');

Route::permanentRedirect('register', 'https://projectcitybuild.com/auth/register');
