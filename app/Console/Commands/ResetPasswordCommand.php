<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

#[Signature('reset-password {email?}')]
#[Description('Reset the password for a user')]
final class ResetPasswordCommand extends Command
{
    /**
     * Set a new password for the user and end all sessions and open password resets.
     */
    public function handle(): int
    {
        $email = $this->argument('email');
        if (! is_string($email) || $email === '') {
            $email = $this->ask('Enter email to reset password');
        }

        $user = User::query()->where('email', '=', $email)->first();
        if ($user === null) {
            $this->error('User not found');

            return self::FAILURE;
        }

        if (! $this->confirm('Resetting password for user '.$user->email, true)) {
            return self::SUCCESS;
        }

        $password = '';
        while ($password === '') {
            /** @var string|null $inputPassword */
            $inputPassword = $this->secret('Enter new password for user: '.$user->email);
            if ($inputPassword === null || $inputPassword === '') {
                $this->error('Password cannot be empty');

                continue;
            }

            /** @var string|null $confirmPassword */
            $confirmPassword = $this->secret('Confirm password');
            if ($confirmPassword === null || $inputPassword !== $confirmPassword) {
                $this->error('Passwords do not match');

                continue;
            }

            $password = $inputPassword;
        }

        $user->password = Hash::make($password);
        $user->remember_token = null;
        $user->save();

        DB::table(config()->string('auth.passwords.users.table'))
            ->where('email', $user->email)
            ->delete();

        DB::table(config()->string('session.table'))
            ->where('user_id', $user->id)
            ->delete();

        $this->info('Password reset successfully');

        return self::SUCCESS;
    }
}
