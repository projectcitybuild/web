<?php

namespace Tests\Integration\Front;

use App\Models\Account;
use App\Models\MinecraftPlayer;

it('shows linked Minecraft accounts and public profile buttons on the overview', function () {
    $account = Account::factory()->create();
    $firstPlayer = MinecraftPlayer::factory()->for($account)->create(['alias' => 'FirstPlayer']);
    $secondPlayer = MinecraftPlayer::factory()->for($account)->create(['alias' => 'SecondPlayer']);

    $this->actingAs($account);

    $this->get(route('front.account.profile'))
        ->assertOk()
        ->assertSee($firstPlayer->uuid)
        ->assertSee(route('front.profile.show', $firstPlayer->uuid), false)
        ->assertSee($secondPlayer->uuid)
        ->assertSee(route('front.profile.show', $secondPlayer->uuid), false);
});

it('shows an empty state without a public profile link when no Minecraft accounts are linked', function () {
    $account = Account::factory()->create();
    $this->actingAs($account);

    $this->get(route('front.account.profile'))
        ->assertOk()
        ->assertSee('Linked Minecraft accounts')
        ->assertSee('No Minecraft account linked')
        ->assertDontSee('Public profile')
        ->assertDontSee('Badges')
        ->assertDontSee(route('front.account.games'), false);
});

it('redirects the old Minecraft accounts route to the overview', function () {
    $this->actingAs(Account::factory()->create());

    $this->get(route('front.account.games'))
        ->assertRedirect(route('front.account.profile'));
});

it('shows linked Minecraft accounts without aliases', function () {
    $account = Account::factory()->create();
    $this->actingAs($account);

    $noAliasMcPlayer = MinecraftPlayer::factory()
        ->for($account)
        ->create();
    $noAliasMcPlayer->update(['alias' => null]);

    $this->get(route('front.account.profile'))
        ->assertOk()
        ->assertSee($noAliasMcPlayer->uuid)
        ->assertSee('No known name');
});

it('allows an account to unlink its own Minecraft account', function () {
    $account = Account::factory()->create();
    $mcPlayer = MinecraftPlayer::factory()->for($account)->create();
    $this->actingAs($account);

    $this->delete(route('front.account.games.delete', $mcPlayer->id))
        ->assertRedirect();

    $this->assertDatabaseHas(MinecraftPlayer::tableName(), [
        'uuid' => $mcPlayer->uuid,
        'account_id' => null,
    ]);
});

it('forbids unlinking another account Minecraft account', function () {
    $account = Account::factory()->create();
    $mcPlayer = MinecraftPlayer::factory()->for($account)->create();
    $this->actingAs(Account::factory()->create());

    $this->delete(route('front.account.games.delete', $mcPlayer->id))
        ->assertForbidden();
});
