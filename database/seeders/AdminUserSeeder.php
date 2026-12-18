<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = strtolower((string) env('ADMIN_USER_EMAIL', 'admin@gmail.com'));
        $password = (string) env('ADMIN_USER_PASSWORD', '');
        $user = User::firstOrNew(['email' => $email]);

        if (! $user->exists && strlen($password) < 16) {
            throw new RuntimeException('Set ADMIN_USER_PASSWORD to a unique secret of at least 16 characters before creating the initial administrator.');
        }

        $attributes = [
            'name' => (string) env('ADMIN_USER_NAME', 'Admin'),
            'is_admin' => true,
            'email_verified_at' => $user->email_verified_at ?: now(),
        ];
        if ($password !== '') {
            $attributes['password'] = $password;
        }

        $user->forceFill($attributes)->save();
    }
}
