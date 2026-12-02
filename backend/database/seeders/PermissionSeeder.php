<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            // Dashboard
            'dashboard.view',
            'dashboard.view_unit',
            'dashboard.view_all',

            // Pengelolaan Pengguna (Kompatibilitas Admin Modul)
            'pengguna.view',

            // Stakeholder (Hanya View, Master Data mengelola CRUD)
            'stakeholder.view',
            'stakeholder.view_all',

            // Interaksi
            'interaksi.view',
            'interaksi.view_all',
            'interaksi.create',
            'interaksi.update',
            'interaksi.delete',

            // Masukan
            'masukan.view',
            'masukan.view_all',
            'masukan.create',
            'masukan.update',
            'masukan.follow_up',
            'masukan.give_direction',
            'masukan.delete',

            // Kegiatan
            'kegiatan.view',
            'kegiatan.view_all',
            'kegiatan.create',
            'kegiatan.update',
            'kegiatan.delete',
            'kegiatan.evaluate',

            // Perencanaan Kegiatan
            'perencanaan.view',
            'perencanaan.view_all',
            'perencanaan.create',
            'perencanaan.update',
            'perencanaan.delete',
            'perencanaan.submit',
            'perencanaan.approve',
            'perencanaan.reject',
            'perencanaan.evaluate',

            // Survei
            'survei.view',
            'survei.view_all',
            'survei.create',
            'survei.update',
            'survei.delete',
            'survei.view_results',
            'survei.view_results_all',

            // Publikasi
            'publikasi.view',
            'publikasi.view_all',
            'publikasi.create',
            'publikasi.update',
            'publikasi.submit',
            'publikasi.approve',
            'publikasi.reject',
            'publikasi.publish',
            'publikasi.delete',

            // Live Chat
            'chat.view',
            'chat.view_all',
            'chat.send_message',
            'chat.assign',
            'chat.take_over',

            // Laporan
            'laporan.view',
            'laporan.view_all',
            'laporan.export',
            'laporan.export_all',

            // Notifikasi dan Akun
            'notifikasi.view',
            'notifikasi.mark_read',
            'akun.view_profile',
            'akun.update_profile',

            // Portal Internal (Guru / Wali Kelas / PIC Kegiatan)
            'portal_internal.view',
            'portal_internal.lapor',
            'portal_internal.pic',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }
    }
}
