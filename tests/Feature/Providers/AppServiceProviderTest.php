<?php

declare(strict_types=1);

use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('rejects actions on an open page once the account lost its access', function (string $route, array $change): void {
    $user = User::factory()->admin()->create();
    actingAs($user);
    $content = (string) get(route($route))->assertOk()->getContent();
    preg_match('/wire:snapshot="([^"]+)"/', $content, $matches);
    $payload = [
        'components' => [
            [
                'snapshot' => html_entity_decode($matches[1], ENT_QUOTES),
                'updates' => [],
                'calls' => [],
            ],
        ],
    ];
    $this->withHeader('X-Livewire', '1')->postJson(Livewire::getUpdateUri(), $payload)->assertOk();
    // Livewire checks a route only once per request, but both requests of this test share its state
    Livewire::flushState();
    $user->update($change);

    $response = $this->withHeader('X-Livewire', '1')->postJson(Livewire::getUpdateUri(), $payload);

    $response->assertForbidden();
})->with([
    'deactivated user' => ['profile', ['is_active' => false]],
    'former admin' => ['users.index', ['is_admin' => false]],
]);
