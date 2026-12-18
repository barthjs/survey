<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Hash;

final class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (App::environment('testing')) {
            return;
        }

        if (User::query()->where('is_admin', '=', true)->count() === 0) {
            User::query()->create([
                'name' => 'Admin User',
                'email' => 'admin@example.com',
                'password' => Hash::make('admin'),
                'email_verified_at' => now(),
                'is_active' => true,
                'is_admin' => true,
            ]);
        }

        if (! App::isLocal()) {
            return;
        }

        User::query()->firstOrCreate(['email' => 'user@example.com'], [
            'name' => 'Demo User',
            'password' => Hash::make('user'),
            'email_verified_at' => now(),
        ]);
    }
}
