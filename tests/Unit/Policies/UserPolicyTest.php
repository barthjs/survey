<?php

declare(strict_types=1);

use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Support\Str;

function policyUser(bool $isAdmin): User
{
    return User::factory()->make([
        'id' => (string) Str::ulid(),
        'is_admin' => $isAdmin,
    ]);
}

it('allows only admins to view and create users', function (string $ability): void {
    $policy = new UserPolicy;

    expect($policy->{$ability}(policyUser(isAdmin: true)))->toBeTrue()
        ->and($policy->{$ability}(policyUser(isAdmin: false)))->toBeFalse();
})->with(['viewAny', 'view', 'create']);

it('allows only admins to change other users', function (string $ability): void {
    $policy = new UserPolicy;
    $admin = policyUser(isAdmin: true);
    $user = policyUser(isAdmin: false);

    expect($policy->{$ability}($admin, $user))->toBeTrue()
        ->and($policy->{$ability}($admin, $admin))->toBeFalse()
        ->and($policy->{$ability}($user, $admin))->toBeFalse();
})->with(['update', 'delete']);
