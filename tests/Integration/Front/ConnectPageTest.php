<?php

use App\Http\Routes\RoutesWebFront;

test('connect page explains how to join the Java Edition server', function () {
    $this->get(route(RoutesWebFront::FRONT_CONNECT))
        ->assertOk()
        ->assertSee('Minecraft: Java Edition')
        ->assertSee('pcbmc.co')
        ->assertSee('Copy address')
        ->assertSee('Multiplayer');
});

test('homepage sends the server CTA to the connection guide', function () {
    $this->get(route(RoutesWebFront::FRONT_HOME))
        ->assertOk()
        ->assertSee('href="'.route(RoutesWebFront::FRONT_CONNECT).'"', false)
        ->assertSee('Connect to')
        ->assertSee('pcbmc.co');
});
