<?php

use App\Core\Domains\Environment\Environment;
use App\Http\Routes\RoutesWebTests;
use Illuminate\Support\Facades\Route;

if (! Environment::isTest()) {
    return;
}

Route::get('signed', fn () => 'test')
    ->name(RoutesWebTests::TEST_SIGNED)
    ->middleware('signed');
