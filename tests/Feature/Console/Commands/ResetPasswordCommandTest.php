<?php

declare(strict_types=1);

use App\Console\Commands\ResetPasswordCommand;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\artisan;

beforeEach(function (): void {
    $this->user = User::factory()->create([
        'password' => Hash::make('oldpassword'),
    ]);
});

it('resets the password via email and ends open sessions and resets', function (): void {
    DB::table('sys_password_reset_tokens')->insert([
        'email' => $this->user->email,
        'token' => 'token',
        'created_at' => now(),
    ]);
    DB::table(config()->string('session.table'))->insert([
        'id' => 'session',
        'user_id' => $this->user->id,
        'payload' => '',
        'last_activity' => now()->getTimestamp(),
    ]);

    artisan(ResetPasswordCommand::class, ['email' => $this->user->email])
        ->expectsConfirmation('Resetting password for user '.$this->user->email, 'yes')
        ->expectsQuestion('Enter new password for user: '.$this->user->email, 'newpassword123')
        ->expectsQuestion('Confirm password', 'newpassword123')
        ->expectsOutput('Password reset successfully')
        ->assertSuccessful();

    $this->user->refresh();
    expect(Hash::check('newpassword123', $this->user->password))->toBeTrue()
        ->and($this->user->remember_token)->toBeNull();
    $this->assertDatabaseEmpty('sys_password_reset_tokens');
    $this->assertDatabaseEmpty(config()->string('session.table'));
});

it('asks for the email when not provided', function (): void {
    artisan(ResetPasswordCommand::class)
        ->expectsQuestion('Enter email to reset password', $this->user->email)
        ->expectsConfirmation('Resetting password for user '.$this->user->email, 'yes')
        ->expectsQuestion('Enter new password for user: '.$this->user->email, 'newpassword123')
        ->expectsQuestion('Confirm password', 'newpassword123')
        ->assertSuccessful();

    expect(Hash::check('newpassword123', $this->user->refresh()->password))->toBeTrue();
});

it('keeps the password when the confirmation is declined', function (): void {
    artisan(ResetPasswordCommand::class, ['email' => $this->user->email])
        ->expectsConfirmation('Resetting password for user '.$this->user->email, 'no')
        ->assertSuccessful();

    expect(Hash::check('oldpassword', $this->user->refresh()->password))->toBeTrue();
});

it('retries when the password is empty or does not match', function (): void {
    artisan(ResetPasswordCommand::class, ['email' => $this->user->email])
        ->expectsConfirmation('Resetting password for user '.$this->user->email, 'yes')
        ->expectsQuestion('Enter new password for user: '.$this->user->email, '')
        ->expectsOutput('Password cannot be empty')
        ->expectsQuestion('Enter new password for user: '.$this->user->email, 'first')
        ->expectsQuestion('Confirm password', 'second')
        ->expectsOutput('Passwords do not match')
        ->expectsQuestion('Enter new password for user: '.$this->user->email, 'final-password')
        ->expectsQuestion('Confirm password', 'final-password')
        ->assertSuccessful();

    expect(Hash::check('final-password', $this->user->refresh()->password))->toBeTrue();
});

it('fails when the user is not found', function (): void {
    artisan(ResetPasswordCommand::class, ['email' => 'nonexistent@example.com'])
        ->expectsOutput('User not found')
        ->assertFailed();
});
