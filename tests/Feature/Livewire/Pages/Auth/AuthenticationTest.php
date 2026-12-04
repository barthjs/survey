<?php

declare(strict_types=1);

use App\Livewire\Pages\Auth\Login;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

test('login screen can be rendered', function (): void {
    $response = $this->get(route('login'));

    $response->assertStatus(200);
});

test('users can authenticate using the login screen', function (): void {
    $user = User::factory()->create();

    $response = Livewire::test(Login::class)
        ->set('email', $user->email)
        ->set('password', 'password')
        ->call('login');

    $response
        ->assertHasNoErrors()
        ->assertRedirect(route('surveys.index', absolute: false));

    $this->assertAuthenticated();
});

test('users can not authenticate with invalid password', function (): void {
    $user = User::factory()->create();

    $response = Livewire::test(Login::class)
        ->set('email', $user->email)
        ->set('password', 'wrong-password')
        ->call('login');

    $response->assertHasErrors('email');

    $this->assertGuest();
});

test('oidc redirect route redirects to provider authorization endpoint', function (): void {
    $baseUrl = config()->string('services.oidc.base_url');
    Http::fake([
        config()->string('services.oidc.base_url').'/.well-known/openid-configuration' => Http::response([
            'authorization_endpoint' => $baseUrl.'/auth',
            'token_endpoint' => $baseUrl.'/token',
            'userinfo_endpoint' => $baseUrl.'/userinfo',
        ]),
    ]);

    $this->get(route('auth.oidc.redirect', ['provider' => 'oidc']))
        ->assertRedirectContains($baseUrl.'/auth');
});

test('users can logout', function (): void {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect('/');

    $this->assertGuest();
});
