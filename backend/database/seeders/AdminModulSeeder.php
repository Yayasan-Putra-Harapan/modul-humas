<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class AdminModulSeeder extends Seeder
{
    public function run(): void
    {
        if (!Role::where('name', 'admin_modul')->where('guard_name', 'web')->exists()) {
            $this->call([
                RoleSeeder::class,
                PermissionSeeder::class,
                RolePermissionSeeder::class,
            ]);
        }

        $admin = User::firstOrCreate(
            ['email' => 'admin.humas@yayasan.ac.id'],
            [
                'name'                 => 'Admin Modul Humas',
                'password'             => Hash::make('12345678'),
                'role'                 => 'admin_modul',
                'unit_id'              => null,
                'wajib_ganti_password' => false,
                'akses_aktif'          => true,
            ]
        );

        if (!$admin->hasRole('admin_modul')) {
            $admin->assignRole('admin_modul');
        }
    }
}
