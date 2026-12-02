<?php

use App\Models\Interaksi;
use App\Models\Masukan;
use App\Models\Notifikasi;
use App\Models\PerencanaanKegiatan;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    (new RoleSeeder())->run();
    (new PermissionSeeder())->run();
    (new RolePermissionSeeder())->run();
    app()[PermissionRegistrar::class]->forgetCachedPermissions();
});

function makePortalUser(string $role, ?int $unitId = null): User
{
    $user = User::factory()->create([
        'unit_id'              => $unitId,
        'role'                 => $role,
        'wajib_ganti_password' => false,
        'akses_aktif'          => true,
    ]);
    $user->assignRole($role);
    return $user;
}

test('guru / wali kelas (staf_internal) dapat mengirim laporan internal yang otomatis masuk interaksi, masukan, dan notifikasi humas', function () {
    $humas1 = makePortalUser('humas_unit', 1);
    $guru1  = makePortalUser('staf_internal', 1);

    Sanctum::actingAs($guru1);
    $res = $this->postJson('/api/portal-internal/lapor', [
        'jenis_masukan' => 'Keluhan',
        'judul_masukan' => 'Proyektor Kelas 8B Rusak',
        'isi_masukan'   => 'Mohon bantuan teknisi sebelum jam pelajaran ke-3.',
        'prioritas'     => 'tinggi',
    ])->assertStatus(201);

    expect(Interaksi::where('sumber_interaksi', 'Internal Sekolah / Guru')->where('unit_id', 1)->count())->toBe(1);
    expect(Masukan::where('judul_masukan', 'Proyektor Kelas 8B Rusak')->count())->toBe(1);
    expect(Notifikasi::where('user_id', $humas1->id)->count())->toBe(1);

    // Guru bisa melihat laporannya di ringkasan portal internal
    $ringkasan = $this->getJson('/api/portal-internal/ringkasan')->assertStatus(200);
    expect(collect($ringkasan->json('data.laporan_saya'))->pluck('judul_masukan'))
        ->toContain('Proyektor Kelas 8B Rusak');
});

test('pic kegiatan dapat mengisi evaluasi kegiatan yang dipimpinnya dan ditolak jika bukan pic', function () {
    $humas1 = makePortalUser('humas_unit', 1);
    $guru1  = makePortalUser('staf_internal', 1);
    $guru2  = makePortalUser('staf_internal', 1);

    $keg = PerencanaanKegiatan::create([
        'nama_kegiatan'     => 'Lomba Kebersihan Kelas',
        'lingkup'           => 'unit',
        'unit_pengaju_id'   => 1,
        'unit_terlibat_ids' => [1],
        'tanggal_mulai'     => now()->toDateString(),
        'pic_name'          => $guru1->name,
        'pic_user_id'       => $guru1->id,
        'pengaju_user_id'   => $humas1->id,
        'status'            => 'disetujui',
    ]);

    // Guru 2 bukan PIC -> 403
    Sanctum::actingAs($guru2);
    $this->putJson("/api/portal-internal/kegiatan/{$keg->id}/evaluasi", [
        'catatan_evaluasi' => 'Mencoba isi evaluasi orang lain',
    ])->assertStatus(403);

    // Guru 1 adalah PIC -> 200 & status berubah selesai beserta keputusan evaluasi tahunan
    Sanctum::actingAs($guru1);
    $this->putJson("/api/portal-internal/kegiatan/{$keg->id}/evaluasi", [
        'catatan_evaluasi'             => 'Kegiatan berjalan lancar, diikuti 12 kelas.',
        'keputusan_evaluasi'           => 'dilanjutkan_dengan_perbaikan',
        'rekomendasi_tahun_berikutnya' => 'Tambah juri tamu dari luar sekolah.',
    ])->assertStatus(200);

    $keg->refresh();
    expect($keg->status)->toBe('selesai');
    expect($keg->keputusan_evaluasi)->toBe('dilanjutkan_dengan_perbaikan');
    expect($keg->rekomendasi_tahun_berikutnya)->toBe('Tambah juri tamu dari luar sekolah.');

    // Dashboard Guru / PIC menampilkan pic_summary khusus tugasnya
    $dash = $this->getJson('/api/dashboard')->assertStatus(200);
    expect($dash->json('pic_summary.total_tugas_pic'))->toBe(1);
    expect($dash->json('pic_summary.selesai'))->toBe(1);
});

test('staf_internal tidak bisa mengakses daftar masukan wali murid, interaksi global, atau live chat', function () {
    $guru1 = makePortalUser('staf_internal', 1);

    Sanctum::actingAs($guru1);
    $this->getJson('/api/masukan')->assertStatus(403);
    $this->getJson('/api/interaksi')->assertStatus(403);
    $this->getJson('/api/chat')->assertStatus(403);
});
