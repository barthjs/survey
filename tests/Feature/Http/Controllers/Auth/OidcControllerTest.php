<?php

declare(strict_types=1);

use App\Models\User;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialiteUser;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

function oidcSocialiteUser(): SocialiteUser
{
    $user = new SocialiteUser;
    $user->map([
        'id' => 'oidc-999',
        'nickname' => 'janedoe',
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'avatar' => null,
    ]);

    return $user;
}

function fakeOidcDriver(): AbstractProvider
{
    /** @var AbstractProvider $driver */
    $driver = Mockery::mock(AbstractProvider::class);
    $driver->shouldReceive('redirectUrl')->andReturnSelf();

    return $driver;
}

it('redirects to the configured provider', function (): void {
    $driver = fakeOidcDriver();
    $driver->shouldReceive('redirect')->andReturn(redirect('https://provider.test/authorize'));
    Socialite::shouldReceive('driver')->with('oidc')->andReturn($driver);

    get(route('auth.oidc.redirect', ['provider' => 'oidc']))
        ->assertRedirect('https://provider.test/authorize');
});

it('returns 404 for a disabled provider', function (): void {
    get(route('auth.oidc.redirect', ['provider' => 'authentik']))
        ->assertNotFound();
});

it('logs in a new user through the callback', function (): void {
    $driver = fakeOidcDriver();
    $driver->shouldReceive('user')->andReturn(oidcSocialiteUser());
    Socialite::shouldReceive('driver')->with('oidc')->andReturn($driver);

    get(route('auth.oidc.callback', ['provider' => 'oidc']))
        ->assertRedirect(route('surveys.index'));

    $this->assertAuthenticated();
    $this->assertDatabaseHas('sys_users', [
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
    ]);
});

it('links a provider for an authenticated user', function (): void {
    $user = User::factory()->create();
    actingAs($user);
    $driver = fakeOidcDriver();
    $driver->shouldReceive('user')->andReturn(oidcSocialiteUser());
    Socialite::shouldReceive('driver')->with('oidc')->andReturn($driver);

    get(route('auth.oidc.callback', ['provider' => 'oidc']))
        ->assertRedirect(route('profile'));

    $this->assertDatabaseHas('sys_user_providers', [
        'user_id' => $user->id,
        'provider_name' => 'oidc',
        'provider_id' => 'oidc-999',
    ]);
});

it('returns to the previous page when the provider responds with an error', function (): void {
    $this->withSession(['oidc_return_to' => route('register')])
        ->get(route('auth.oidc.callback', ['provider' => 'oidc', 'error' => 'access_denied']))
        ->assertRedirect(route('register'))
        ->assertSessionHas('oidc_error', 'Authentication via Oidc failed.');

    $this->assertGuest();
});

it('returns to the login page when the callback throws an exception', function (): void {
    $driver = fakeOidcDriver();
    $driver->shouldReceive('user')->andThrow(new RuntimeException('oauth failed'));
    Socialite::shouldReceive('driver')->with('oidc')->andReturn($driver);

    get(route('auth.oidc.callback', ['provider' => 'oidc']))
        ->assertRedirect(route('login'))
        ->assertSessionHas('oidc_error', 'Authentication via Oidc failed.');

    $this->assertGuest();
});
