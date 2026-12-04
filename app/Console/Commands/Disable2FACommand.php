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
    public function handle(): int
    {
        $email = $this->argument('email');
        if (! is_string($email) || $email === '') {
            $email = $this->ask(__('Enter email to disable 2FA'));
        }

        $user = User::query()->where('email', '=', $email)->first();
        if ($user === null) {
            $this->error(__('User not found'));

            return 1;
        }

        if (! $this->confirm(__('Disabling 2FA for user: ').$user->email, true)) {
            return 1;
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_enabled_at' => null,
        ])->save();

        $this->info(__('Two factor authentication disabled.'));

        return 0;
    }
}
