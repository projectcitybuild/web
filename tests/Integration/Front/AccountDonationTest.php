<?php

namespace Tests\Integration\Front;

use App\Http\Routes\RoutesWebFront;
use App\Http\Routes\RoutesWebRedirects;
use App\Models\Account;
use Symfony\Component\DomCrawler\Crawler;

it('shows an empty state when the account has no donations', function () {
    $this->actingAs(Account::factory()->create());

    $this->get(route(RoutesWebFront::FRONT_ACCOUNT_DONATIONS))
        ->assertOk()
        ->assertSee('You have not made any donations');
});

it('marks the donations link as current on the donations page', function () {
    $this->actingAs(Account::factory()->create());

    $response = $this->get(route(RoutesWebFront::FRONT_ACCOUNT_DONATIONS))
        ->assertOk();

    $currentLinks = (new Crawler($response->getContent()))
        ->filterXPath('//nav[@aria-label="Account sections"]//a[@aria-current="page"]');

    expect($currentLinks->count())->toBe(1)
        ->and($currentLinks->text())->toBe('Donations');
});

it('uses the public site navbar in the account area', function () {
    $this->actingAs(Account::factory()->create());

    $response = $this->get(route(RoutesWebFront::FRONT_ACCOUNT_DONATIONS))
        ->assertOk();

    $portalLink = (new Crawler($response->getContent()))
        ->filterXPath('//nav[@data-sticky-navbar]//a[@href="'.route(RoutesWebRedirects::PORTAL).'"]');

    expect($portalLink->count())->toBe(1);
});
