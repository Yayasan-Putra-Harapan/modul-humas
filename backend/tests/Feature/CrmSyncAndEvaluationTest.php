<?php

use App\Models\Interaksi;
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

function makeSyncUser(string $role, ?int $unitId = null): User
{
    $user = User::factory()->create([
        'unit_id'     => $unitId,
        'role'        => $role,
        'akses_aktif' => true,
    ]);
    $user->assignRole($role);
    return $user;
}

test('alur status interaksi tersinkron otomatis saat eskalasi ke masukan dan tindak lanjut selesai', function () {
    $humas = makeSyncUser('humas_unit', 1);
    $kepsek = makeSyncUser('kepala_sekolah', 1);

    Sanctum::actingAs($humas);
    $intRes = $this->postJson('/api/interaksi', [
        'tanggal_interaksi' => now()->toDateTimeString(),
        'jenis_interaksi'   => 'Tatap Muka',
        'topik_interaksi'   => 'Kipas Angin Kelas Rusak',
        'deskripsi'         => 'Perlu perbaikan cepat.',
        'sumber_interaksi'  => 'Tatap Muka',
    ])->assertStatus(201);

    $interaksiId = $intRes->json('data.id');
    expect($intRes->json('data.status'))->toBe('tercatat');

    // Eskalasi ke Masukan -> status interaksi otomatis menjadi perlu_tindak_lanjut
    $eskRes = $this->postJson("/api/interaksi/{$interaksiId}/eskalasi", [
        'jenis_masukan' => 'Keluhan',
        'prioritas'     => 'tinggi',
    ])->assertStatus(201);

    expect($eskRes->json('data.status'))->toBe('perlu_tindak_lanjut');
    $masukanId = $eskRes->json('data.masukan.id');

    // Kepala sekolah menerima notifikasi & memberi arahan
    expect(Notifikasi::where('user_id', $kepsek->id)->count())->toBeGreaterThan(0);

    // Humas menyelesaikan tindak lanjut -> status masukan & interaksi otomatis menjadi selesai
    $this->postJson("/api/masukan/{$masukanId}/tindak-lanjut", [
        'tanggal_tindak_lanjut'   => now()->toDateString(),
        'deskripsi_tindak_lanjut' => 'Mengganti kapasitor kipas.',
        'hasil_tindak_lanjut'     => 'Kipas kembali normal.',
        'status'                  => 'selesai',
    ])->assertStatus(201);

    expect(Interaksi::find($interaksiId)->status)->toBe('selesai');
});

test('prospek ppdb sumber live chat otomatis membuat dan menautkan sesi chat serta interaksi', function () {
    $humas = makeSyncUser('humas_unit', 1);
    Sanctum::actingAs($humas);

    $res = $this->postJson('/api/prospek', [
        'nama_calon'   => 'Calon Siswa Terpadu',
        'asal_sekolah' => 'TK Harapan',
        'kontak'       => '08123456789',
        'sumber'       => 'Live Chat',
        'tahap'        => 'tanya_info',
    ])->assertStatus(201);

    $prospekId = $res->json('data.id');
    $chatId = $res->json('data.chat_session_id');
    $interaksiId = $res->json('data.interaksi_id');

    expect($chatId)->not->toBeNull();
    expect($interaksiId)->not->toBeNull();
    expect(Interaksi::find($interaksiId)->status)->toBe('perlu_tindak_lanjut');

    // Naik tahap menjadi mendaftar -> interaksi otomatis selesai
    $this->putJson("/api/prospek/{$prospekId}/tahap", [
        'tahap' => 'mendaftar',
    ])->assertStatus(200);

    expect(Interaksi::find($interaksiId)->status)->toBe('selesai');
});

test('perencanaan kegiatan mendukung referensi tahun lalu, checklist evaluasi, dan notifikasi pimpinan', function () {
    $humas = makeSyncUser('humas_unit', 1);
    $kepsek = makeSyncUser('kepala_sekolah', 1);

    $keg2025 = PerencanaanKegiatan::create([
        'nama_kegiatan'                => 'Bazar Buku 2025',
        'lingkup'                      => 'unit',
        'tahun_perencanaan'            => 2025,
        'unit_pengaju_id'              => 1,
        'unit_terlibat_ids'            => [1],
        'tanggal_mulai'                => '2025-11-10',
        'pengaju_user_id'              => $humas->id,
        'status'                       => 'selesai',
        'catatan_evaluasi'             => 'Pengunjung ramai.',
        'keputusan_evaluasi'           => 'dilanjutkan_dengan_perbaikan',
        'rekomendasi_tahun_berikutnya' => 'Tambah tenda area baca.',
    ]);

    Sanctum::actingAs($humas);
    $refRes = $this->getJson('/api/perencanaan/referensi-tahun-lalu?tahun_sekarang=2026')
        ->assertStatus(200);

    expect(collect($refRes->json('data'))->pluck('id')->contains($keg2025->id))->toBeTrue();

    // Buat kegiatan 2026 mengacu pada 2025
    $createRes = $this->postJson('/api/perencanaan', [
        'nama_kegiatan'         => 'Bazar Buku 2026',
        'tahun_perencanaan'     => 2026,
        'referensi_kegiatan_id' => $keg2025->id,
        'lingkup'               => 'unit',
        'tanggal_mulai'         => '2026-11-10',
    ])->assertStatus(201);

    $keg2026Id = $createRes->json('data.id');

    // Simulasi disetujui lalu dievaluasi dengan checklist
    PerencanaanKegiatan::find($keg2026Id)->update(['status' => 'disetujui']);

    $evalRes = $this->putJson("/api/perencanaan/{$keg2026Id}/evaluasi", [
        'catatan_evaluasi'             => 'Tenda area baca sudah ditambah.',
        'keputusan_evaluasi'           => 'dilanjutkan_tahun_berikutnya',
        'rekomendasi_tahun_berikutnya' => 'Pertahankan format bazar.',
    ])->assertStatus(200);

    expect($evalRes->json('data.keputusan_evaluasi'))->toBe('dilanjutkan_tahun_berikutnya');
    expect(Notifikasi::where('user_id', $kepsek->id)->where('judul', 'Evaluasi Kegiatan Selesai')->exists())->toBeTrue();
});

test('dashboard admin_modul menyajikan ringkasan administrasi pengguna & mdm bukan metrik interaksi', function () {
    $admin = makeSyncUser('admin_modul', null);
    Sanctum::actingAs($admin);

    $res = $this->getJson('/api/dashboard')->assertStatus(200);
    expect($res->json('admin_summary'))->toHaveKeys([
        'mdm_online',
        'total_karyawan_mdm',
        'total_unit_mdm',
        'total_akun_terdaftar',
        'akun_aktif',
        'akun_nonaktif',
        'belum_punya_akun',
        'distribusi_role',
        'recent_users',
    ]);
    expect($res->json('summary'))->toBeNull();
});
