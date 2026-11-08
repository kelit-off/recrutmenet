<?php

use App\Enums\Role;
use App\Models\User;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

function fakeDiscordUser(string $id = '123456789012345678', string $username = 'ada.dev'): void
{
    $discordUser = (new SocialiteUser)->map([
        'id' => $id,
        'nickname' => $username,
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'avatar' => 'https://cdn.discordapp.com/avatars/'.$id.'/abc.png',
    ]);

    Socialite::shouldReceive('driver->user')->andReturn($discordUser);
}

it('redirects to Discord with the identify and email scopes', function () {
    $response = $this->get(route('auth.discord.redirect'));

    $response->assertRedirect();
    expect($response->headers->get('Location'))
        ->toStartWith('https://discord.com/')
        ->toContain('scope=identify+email');
});

it('creates a member account on first Discord login', function () {
    fakeDiscordUser();

    $this->get(route('auth.discord.callback'))->assertRedirect(route('home'));

    $user = User::firstWhere('discord_id', '123456789012345678');
    expect($user)->not->toBeNull()
        ->and($user->name)->toBe('Ada Lovelace')
        ->and($user->discord_username)->toBe('ada.dev')
        ->and($user->email)->toBe('ada@example.com')
        ->and($user->avatar)->toContain('cdn.discordapp.com')
        ->and($user->getRoleNames()->all())->toBe([Role::Member->value]);
    $this->assertAuthenticatedAs($user);
});

it('updates an existing account without touching its roles', function () {
    $user = User::factory()->direction()->create(['discord_id' => '123456789012345678', 'name' => 'Ancien nom']);
    fakeDiscordUser();

    $this->get(route('auth.discord.callback'))->assertRedirect('/admin');

    expect($user->fresh()->name)->toBe('Ada Lovelace')
        ->and($user->fresh()->getRoleNames()->all())->toBe([Role::Direction->value])
        ->and(User::count())->toBe(1);
});

it('grants Admin and DRH to ADMIN_DISCORD_IDS on first login', function () {
    config(['services.discord.admin_ids' => ['999', '123456789012345678']]);
    fakeDiscordUser();

    $this->get(route('auth.discord.callback'));

    $user = User::firstWhere('discord_id', '123456789012345678');
    expect($user->hasAllRoles([Role::Admin->value, Role::Hr->value, Role::Member->value]))->toBeTrue();
});

it('sends guests of the back-office to the Discord login page', function () {
    $this->get('/admin')->assertRedirect(route('login'));
});

it('forbids the back-office to members', function () {
    $this->actingAs(User::factory()->member()->create())->get('/admin')->assertForbidden();
});

it('opens the back-office to staff roles', function (Role $role) {
    $this->actingAs(User::factory()->withRole($role)->create())->get('/admin')->assertOk();
})->with([Role::SectorManager, Role::Direction, Role::Hr, Role::Admin]);

it('logs the user out', function () {
    $this->actingAs(User::factory()->member()->create())
        ->post(route('logout'))
        ->assertRedirect(route('home'));

    $this->assertGuest();
});

it('does not expose the dev login outside the local environment', function () {
    $user = User::factory()->member()->create();

    $this->get('/dev/login/'.$user->id)->assertNotFound();
    $this->assertGuest();
});

it('renders the login page and the authenticated layout', function () {
    $this->get(route('login'))->assertOk()->assertSee('Se connecter avec Discord');

    $this->actingAs(User::factory()->member()->create(['discord_username' => 'ada.dev']))
        ->get(route('home'))
        ->assertOk()
        ->assertSee('@ada.dev')
        ->assertSee('Mes candidatures');
});
