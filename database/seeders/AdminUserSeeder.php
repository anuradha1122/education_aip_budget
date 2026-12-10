<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('ADMIN_SEED_EMAIL');
        $password = env('ADMIN_SEED_PASSWORD');

        if (empty($email) || empty($password)) {
            throw new RuntimeException(
                'Set ADMIN_SEED_EMAIL and ADMIN_SEED_PASSWORD in .env first.'
            );
        }

        if (strlen($password) < 12) {
            throw new RuntimeException(
                'Admin seed password must contain at least 12 characters.'
            );
        }

        $user = User::firstOrNew([
            'email' => $email,
        ]);

        if (! $user->exists) {
            $user->name = 'System Administrator';
            $user->password = Hash::make($password);
            $user->email_verified_at = now();
        }

        $user->is_admin = true;
        $user->save();

        $this->command?->info('Administrator account is ready.');
    }
}
