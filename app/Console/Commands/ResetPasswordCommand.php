<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Exception;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

#[Signature('reset-password {email?}')]
#[Description('Reset the password for a user')]
final class ResetPasswordCommand extends Command
{
    public function handle(): int
    {
        $email = $this->argument('email');
        if (! is_string($email) || $email === '') {
            $email = $this->ask(__('Enter email to reset password'));
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error(__('Invalid email'));

            return 1;
        }

        try {
            /** @var string $email */
            $user = User::query()->where('email', $email)->firstOrFail();
        } catch (ModelNotFoundException) {
            $this->error(__('User not found'));

            return 1;
        }

        if (! $this->confirm(__('Resetting password for user: ').$user->name, true)) {
            return 1;
        }

        $password = '';
        while ($password === '') {
            /** @var string|null $inputPassword */
            $inputPassword = $this->secret(__('Enter new password for user: ').$user->name);
            if ($inputPassword === null || $inputPassword === '') {
                $this->error(__('Password cannot be empty'));

                continue;
            }

            /** @var string|null $confirmPassword */
            $confirmPassword = $this->secret(__('Confirm password'));
            if ($confirmPassword === null || $inputPassword !== $confirmPassword) {
                $this->error(__('Passwords do not match'));

                continue;
            }

            $password = $inputPassword;
        }

        try {
            $user->password = Hash::make($password);
            $user->remember_token = null;
            $user->save();

            DB::table(config()->string('auth.passwords.users.table'))
                ->where('email', $email)
                ->delete();

            DB::table(config()->string('session.table'))
                ->where('user_id', $user->id)
                ->delete();

            $this->info(__('Password reset successfully'));
        } catch (Exception $exception) {
            Log::error(__('Password reset failed for user: ').$email, ['exception' => $exception]);
            $this->error(__('An error occurred while resetting the password.'));

            return 1;
        }

        return 0;
    }
}
