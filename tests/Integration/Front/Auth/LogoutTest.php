<?php

use App\Http\Routes\RoutesWebFront;
use App\Models\Account;

it('ends session', function () {
    $account = Account::factory()->create();

    $this->actingAs($account);
    $this->assertAuthenticatedAs($account);
    $this->get(route(RoutesWebFront::FRONT_LOGOUT));
    $this->assertGuest();
});

it('redirects to login page', function () {
    $account = Account::factory()->create();

    $this->actingAs($account)
        ->get(route(RoutesWebFront::FRONT_LOGOUT))
        ->assertRedirectToRoute(RoutesWebFront::FRONT_LOGIN);
});
