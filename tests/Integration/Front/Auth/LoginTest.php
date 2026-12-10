<?php

use Admin9\OidcServer\Authentication\AuthenticationRecord;
use Admin9\OidcServer\Contracts\AuthenticationRecorder;
use App\Http\Middleware\MfaAuthenticated;
use App\Http\Routes\RoutesWebFront;
use App\Models\Account;

beforeEach(function () {
    $this->formEndpoint = route(RoutesWebFront::FRONT_LOGIN);
    $this->submitEndpoint = route(RoutesWebFront::FRONT_LOGIN_SUBMIT);

    $this->account = Account::factory()
        ->passwordHashed('secret')
        ->create();

    $this->validCredentials = [
        'email' => $this->account->email,
        'password' => 'secret',
    ];
});

it('redirects to account settings if logged in', function () {
    $this->actingAs($this->account)
        ->get($this->formEndpoint)
        ->assertRedirectToRoute(RoutesWebFront::FRONT_ACCOUNT_PROFILE);
});

describe('validation errors', function () {
    it('throws if credentials are wrong', function () {
        $this->validCredentials['password'] = 'wrong';

        $this->post($this->submitEndpoint, $this->validCredentials)
            ->assertInvalid(['error' => 'Email or password is incorrect']);

        $this->assertGuest();
    });

    it('throws if email is empty', function () {
        unset($this->validCredentials['email']);

        $this->post($this->submitEndpoint, $this->validCredentials)
            ->assertInvalid(['email']);
    });

    it('throws if password is empty', function () {
        unset($this->validCredentials['password']);

        $this->post($this->submitEndpoint, $this->validCredentials)
            ->assertInvalid(['password']);
    });
});

describe('successful login', function () {
    it('starts session', function () {
        $this->assertGuest();
        $this->post($this->submitEndpoint, $this->validCredentials);
        $this->assertAuthenticatedAs($this->account);
    });

    it('records authentication after a non-mfa login', function () {
        $recorder = Mockery::mock(AuthenticationRecorder::class);
        $recorder->shouldReceive('markAuthenticated')
            ->once()
            ->with('web', Mockery::on(fn (Account $account) => $account->is($this->account)))
            ->andReturn(new AuthenticationRecord(
                'web', Account::class, (string) $this->account->getAuthIdentifier(), now()->timestamp, str_repeat('a', 64),
            ));
        $this->app->instance(AuthenticationRecorder::class, $recorder);

        $this->post($this->submitEndpoint, $this->validCredentials)
            ->assertSessionHasNoErrors();
    });

    it('redirects to original destination', function () {
        $this->get(route(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_BILLING))
            ->assertRedirect($this->formEndpoint);

        $this->post(route(RoutesWebFront::FRONT_LOGIN_SUBMIT), $this->validCredentials)
            ->assertRedirect(route(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_BILLING));
    });

    it('continues Discord linking after login', function () {
        config()->set('services.discord.client_id', 'discord-client');
        config()->set('services.discord.client_secret', 'discord-secret');
        config()->set('services.discord.redirect_uri', route(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_DISCORD_CALLBACK));
        $connectUrl = route(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_DISCORD_CONNECT);

        $this->get($connectUrl)
            ->assertRedirect($this->formEndpoint);

        $this->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post($this->submitEndpoint, $this->validCredentials)
            ->assertRedirect($connectUrl);

        $response = $this->get($connectUrl)
            ->assertRedirectContains('https://discord.com/oauth2/authorize?')
            ->assertSessionHas('discord.oauth_state');

        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

        expect($query)
            ->toHaveKey('client_id', 'discord-client')
            ->toHaveKey('redirect_uri', route(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_DISCORD_CALLBACK))
            ->toHaveKey('scope', 'identify')
            ->toHaveKey('state');
    });

    it('redirects to account profile if no original destination', function () {
        $this->post(route(RoutesWebFront::FRONT_LOGIN_SUBMIT), $this->validCredentials)
            ->assertRedirect(route(RoutesWebFront::FRONT_ACCOUNT_PROFILE));
    });

    it('updates last login timestamp', function () {
        $oldLoginTime = $this->account->last_login_at;
        $oldLoginIp = $this->account->last_login_ip;

        $this->post($this->submitEndpoint, $this->validCredentials)
            ->assertSessionHasNoErrors();

        $this->account->refresh();

        expect($this->account->last_login_ip)
            ->not
            ->toBe($oldLoginIp);

        expect($this->account->last_login_at)
            ->not
            ->toBe($oldLoginTime);
    });
});

describe('mfa', function () {
    it('sets mfa flag on login', function () {
        $account = Account::factory()
            ->passwordHashed('secret')
            ->hasFinishedTotp()
            ->create();

        $recorder = Mockery::mock(AuthenticationRecorder::class);
        $recorder->shouldNotReceive('markAuthenticated');
        $this->app->instance(AuthenticationRecorder::class, $recorder);

        $this->post($this->submitEndpoint, [
            'email' => $account->email,
            'password' => 'secret',
        ])->assertSessionHas(MfaAuthenticated::NEEDS_MFA_KEY);
    });
});
