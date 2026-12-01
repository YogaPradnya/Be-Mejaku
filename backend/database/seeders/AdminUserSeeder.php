<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    /**
     * Akun admin default dashboard + akun karyawan demo.
     * Kredensial admin dari ENV (lihat config/admin.php):
     * ADMIN_NAME, ADMIN_EMAIL, ADMIN_PASSWORD.
     */
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => config('admin.email')],
            [
                'name' => config('admin.name'),
                'password' => config('admin.password'),
                'role' => User::ROLE_ADMIN,
                'is_active' => true,
            ]
        );

        foreach ([
            ['name' => 'Karyawan Shift 1', 'email' => 'karyawan1@mejaku.local'],
            ['name' => 'Karyawan Shift 2', 'email' => 'karyawan2@mejaku.local'],
        ] as $karyawan) {
            User::updateOrCreate(
                ['email' => $karyawan['email']],
                [
                    'name' => $karyawan['name'],
                    'password' => 'karyawan123',
                    'role' => User::ROLE_KARYAWAN,
                    'is_active' => true,
                ]
            );
        }
    }
}
