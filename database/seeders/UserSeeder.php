<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::firstOrCreate(
            ['email' => 'admin@kost.test'],
            [
                'name' => 'Admin Kost',
                'phone' => '081234567890',
                'role' => User::ROLE_ADMIN,
                'password' => env('SEED_ADMIN_PASSWORD') ?: 'password',
                'email_verified_at' => now(),
            ],
        );

        User::firstOrCreate(
            ['email' => 'penghuni@kost.test'],
            [
                'name' => 'Penghuni Contoh',
                'phone' => '081234567891',
                'role' => User::ROLE_TENANT,
                'password' => env('SEED_TENANT_PASSWORD') ?: 'password',
                'email_verified_at' => now(),
            ],
        );
    }
}
