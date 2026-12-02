<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Admin Modul Humas (Pengelolaan akun / konfigurasi awal sistem)
        $adminModul = Role::findByName('admin_modul');
        if ($adminModul) {
            $adminModul->syncPermissions([
                'dashboard.view',
                'pengguna.view',
                'akun.view_profile',
                'akun.update_profile',
            ]);
        }

        // 2. Humas Yayasan
        $humasYayasan = Role::findByName('humas_yayasan');
        if ($humasYayasan) {
            $humasYayasan->syncPermissions([
                // Dashboard
                'dashboard.view',
                'dashboard.view_all',

                // Stakeholder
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
            ]);
        }

        // 3. Humas Unit
        $humasUnit = Role::findByName('humas_unit');
        if ($humasUnit) {
            $humasUnit->syncPermissions([
                // Dashboard
                'dashboard.view',
                'dashboard.view_unit',

                // Stakeholder
                'stakeholder.view',

                // Interaksi
                'interaksi.view',
                'interaksi.create',
                'interaksi.update',
                'interaksi.delete',

                // Masukan
                'masukan.view',
                'masukan.create',
                'masukan.update',
                'masukan.follow_up',
                'masukan.delete',

                // Kegiatan
                'kegiatan.view',
                'kegiatan.create',
                'kegiatan.update',
                'kegiatan.delete',
                'kegiatan.evaluate',

                // Perencanaan Kegiatan
                'perencanaan.view',
                'perencanaan.create',
                'perencanaan.update',
                'perencanaan.delete',
                'perencanaan.submit',
                'perencanaan.evaluate',

                // Survei
                'survei.view',
                'survei.create',
                'survei.update',
                'survei.delete',
                'survei.view_results',

                // Publikasi
                'publikasi.view',
                'publikasi.create',
                'publikasi.update',
                'publikasi.submit',
                'publikasi.publish',
                'publikasi.delete',

                // Live Chat
                'chat.view',
                'chat.send_message',

                // Laporan
                'laporan.view',
                'laporan.export',

                // Notifikasi dan Akun
                'notifikasi.view',
                'notifikasi.mark_read',
                'akun.view_profile',
                'akun.update_profile',
            ]);
        }

        // 4. Kepala Sekolah
        $kepalaSekolah = Role::findByName('kepala_sekolah');
        if ($kepalaSekolah) {
            $kepalaSekolah->syncPermissions([
                // Dashboard
                'dashboard.view',
                'dashboard.view_unit',

                // Stakeholder
                'stakeholder.view',

                // Interaksi
                'interaksi.view',

                // Masukan
                'masukan.view',
                'masukan.give_direction',

                // Kegiatan
                'kegiatan.view',

                // Perencanaan Kegiatan
                'perencanaan.view',
                'perencanaan.approve',
                'perencanaan.reject',

                // Survei
                'survei.view',
                'survei.view_results',

                // Publikasi
                'publikasi.view',
                'publikasi.approve',
                'publikasi.reject',

                // Laporan
                'laporan.view',

                // Notifikasi dan Akun
                'notifikasi.view',
                'notifikasi.mark_read',
                'akun.view_profile',
                'akun.update_profile',
            ]);
        }

        // 5. Ketua Yayasan
        $ketuaYayasan = Role::findByName('ketua_yayasan');
        if ($ketuaYayasan) {
            $ketuaYayasan->syncPermissions([
                // Dashboard
                'dashboard.view',
                'dashboard.view_all',

                // Stakeholder
                'stakeholder.view',
                'stakeholder.view_all',

                // Interaksi
                'interaksi.view',
                'interaksi.view_all',

                // Masukan
                'masukan.view',
                'masukan.view_all',
                'masukan.give_direction',

                // Kegiatan
                'kegiatan.view',
                'kegiatan.view_all',

                // Perencanaan Kegiatan
                'perencanaan.view',
                'perencanaan.view_all',
                'perencanaan.approve',
                'perencanaan.reject',

                // Survei
                'survei.view',
                'survei.view_all',
                'survei.view_results',
                'survei.view_results_all',

                // Publikasi
                'publikasi.view',
                'publikasi.view_all',
                'publikasi.approve',
                'publikasi.reject',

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
            ]);
        }

        // 6. Staf Internal (Guru / Wali Kelas / PIC Kegiatan)
        $stafInternal = Role::findByName('staf_internal');
        if ($stafInternal) {
            $stafInternal->syncPermissions([
                'dashboard.view',
                'portal_internal.view',
                'portal_internal.lapor',
                'portal_internal.pic',
                'notifikasi.view',
                'notifikasi.mark_read',
                'akun.view_profile',
                'akun.update_profile',
            ]);
        }
    }
}
