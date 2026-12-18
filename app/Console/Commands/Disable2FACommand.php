<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('disable-2fa {email?}')]
#[Description('Disable 2FA for a user')]
final class Disable2FACommand extends Command
{
    /**
     * Remove the secret and the recovery codes of the user after a confirmation.
     */
    public function handle(): int
    {
        $email = $this->argument('email');
        if (! is_string($email) || $email === '') {
            $email = $this->ask('Enter email to disable 2FA');
        }

        $user = User::query()->where('email', '=', $email)->first();
        if ($user === null) {
            $this->error('User not found');

            return self::FAILURE;
        }

        if (! $this->confirm('Disabling 2FA for user '.$user->email, true)) {
            return self::FAILURE;
        }

        $user->update([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_enabled_at' => null,
        ]);

        $this->info('2FA disabled successfully');

        return self::SUCCESS;
    }
}
