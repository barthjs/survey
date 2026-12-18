<?php

declare(strict_types=1);

use App\Console\Commands\Disable2FACommand;
use App\Models\User;

use function Pest\Laravel\artisan;

beforeEach(function (): void {
    $this->user = User::factory()->withTwoFactor()->create();
});

it('disables 2FA via email', function (): void {
    artisan(Disable2FACommand::class, ['email' => $this->user->email])
        ->expectsConfirmation('Disabling 2FA for user '.$this->user->email, 'yes')
        ->expectsOutput('2FA disabled successfully')
        ->assertSuccessful();

    $this->user->refresh();
    expect($this->user->two_factor_secret)->toBeNull()
        ->and($this->user->two_factor_recovery_codes)->toBeNull()
        ->and($this->user->two_factor_enabled_at)->toBeNull();
});

it('asks for the email when not provided', function (): void {
    artisan(Disable2FACommand::class)
        ->expectsQuestion('Enter email to disable 2FA', $this->user->email)
        ->expectsConfirmation('Disabling 2FA for user '.$this->user->email, 'yes')
        ->assertSuccessful();

    expect($this->user->refresh()->two_factor_enabled_at)->toBeNull();
});

it('keeps 2FA when the confirmation is declined', function (): void {
    artisan(Disable2FACommand::class, ['email' => $this->user->email])
        ->expectsConfirmation('Disabling 2FA for user '.$this->user->email, 'no')
        ->assertFailed();

    $this->user->refresh();
    expect($this->user->two_factor_secret)->not->toBeNull()
        ->and($this->user->two_factor_recovery_codes)->not->toBeNull()
        ->and($this->user->two_factor_enabled_at)->not->toBeNull();
});

it('fails when the user is not found', function (): void {
    artisan(Disable2FACommand::class, ['email' => 'nonexistent@example.com'])
        ->expectsOutput('User not found')
        ->assertFailed();
});
