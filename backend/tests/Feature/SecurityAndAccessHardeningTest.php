<?php

use App\Models\Interaksi;
use App\Models\PerencanaanKegiatan;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    (new RoleSeeder())->run();
    (new PermissionSeeder())->run();
    (new RolePermissionSeeder())->run();
    app()[PermissionRegistrar::class]->forgetCachedPermissions();
});

test('akun yang dinonaktifkan lewat toggle-akses langsung diblokir di endpoint api dan tokennya dicabut', function () {
    $admin = User::factory()->create(['role' => 'admin_modul', 'akses_aktif' => true]);
    $admin->assignRole('admin_modul');

    $staf = User::factory()->create([
        'role'        => 'staf_internal',
        'unit_id'     => 4,
        'akses_aktif' => true,
    ]);
    $staf->assignRole('staf_internal');

    $plainToken = $staf->createToken('sesi-staf')->plainTextToken;

    // Saat aktif -> lolos
    $this->withToken($plainToken)->getJson('/api/user')->assertOk();

    // Admin menonaktifkan akses user
    Sanctum::actingAs($admin);
    $this->putJson("/api/pengguna/{$staf->id}/toggle-akses")
        ->assertOk()
        ->assertJsonPath('data.akses_aktif', false);

    expect($staf->tokens()->count())->toBe(0);

    // Simulasi sesi web yang masih ada pada user nonaktif -> ditolak middleware active.user (403)
    $this->actingAs($staf->fresh(), 'sanctum')
        ->getJson('/api/user')
        ->assertStatus(403);
});

test('admin modul dapat mempromosikan akun staf_internal sesuai role struktural mdm dan menolak eskalasi palsu', function () {
    config()->set('services.mdm.base_url', 'https://mdm.test/api/v1');
    config()->set('services.mdm.token', 'mdm-token');

    Http::fake([
        'https://mdm.test/api/v1/guru*' => Http::response([
            'data' => [
                [
                    'id'       => 501,
                    'nip'      => 'KS-501',
                    'nama'     => 'Kepala SMP Baru',
                    'email'    => 'kepsek.smp@putraharapan.sch.id',
                    'unit_id'  => 4,
                    'role'     => 'kepala_sekolah',
                    'is_aktif' => true,
                ],
                [
                    'id'       => 502,
                    'nip'      => 'GR-502',
                    'nama'     => 'Guru Biasa',
                    'email'    => 'guru.biasa@putraharapan.sch.id',
                    'unit_id'  => 4,
                    'role'     => 'guru',
                    'is_aktif' => true,
                ],
            ],
            'meta' => ['last_page' => 1],
        ], 200),
        'https://mdm.test/api/v1/karyawan*' => Http::response(['data' => [], 'meta' => ['last_page' => 1]], 200),
    ]);

    $admin = User::factory()->create(['role' => 'admin_modul', 'akses_aktif' => true]);
    $admin->assignRole('admin_modul');

    $kepsekAuto = User::factory()->create([
        'mdm_karyawan_id' => 501,
        'unit_id'         => 4,
        'role'            => 'staf_internal',
        'akses_aktif'     => true,
    ]);
    $kepsekAuto->assignRole('staf_internal');

    $guruAuto = User::factory()->create([
        'mdm_karyawan_id' => 502,
        'unit_id'         => 4,
        'role'            => 'staf_internal',
        'akses_aktif'     => true,
    ]);
    $guruAuto->assignRole('staf_internal');

    Sanctum::actingAs($admin);

    // Jabatan MDM cocok ('kepala_sekolah') -> sukses dipromosikan
    $this->putJson("/api/pengguna/{$kepsekAuto->id}/role", ['role' => 'kepala_sekolah'])
        ->assertOk()
        ->assertJsonPath('data.role', 'kepala_sekolah');

    expect($kepsekAuto->fresh()->hasRole('kepala_sekolah'))->toBeTrue();

    // Jabatan MDM bukan kepala_sekolah ('guru') -> ditolak 422
    $this->putJson("/api/pengguna/{$guruAuto->id}/role", ['role' => 'kepala_sekolah'])
        ->assertStatus(422);
});

test('konsistensi anti idor pada dokumentasi lintas unit, interaksi boarding kepsek, dan masukan store', function () {
    $humasYayasan = User::factory()->create(['role' => 'humas_yayasan', 'akses_aktif' => true]);
    $humasYayasan->assignRole('humas_yayasan');

    $humasUnit1 = User::factory()->create(['unit_id' => 1, 'role' => 'humas_unit', 'akses_aktif' => true]);
    $humasUnit1->assignRole('humas_unit');

    $humasUnit3 = User::factory()->create(['unit_id' => 3, 'role' => 'humas_unit', 'akses_aktif' => true]);
    $humasUnit3->assignRole('humas_unit');

    $kepsekSmp = User::factory()->create(['unit_id' => 4, 'role' => 'kepala_sekolah', 'akses_aktif' => true]);
    $kepsekSmp->assignRole('kepala_sekolah');

    $kepsekSd = User::factory()->create(['unit_id' => 3, 'role' => 'kepala_sekolah', 'akses_aktif' => true]);
    $kepsekSd->assignRole('kepala_sekolah');

    // 1. Dokumentasi kegiatan lintas unit melibatkan unit 1 (bukan unit 3)
    $kegLintas = PerencanaanKegiatan::create([
        'nama_kegiatan'     => 'Lomba Lintas Unit 1 & 2',
        'lingkup'           => 'lintas_unit',
        'unit_pengaju_id'   => null,
        'unit_terlibat_ids' => [1, 2],
        'tanggal_mulai'     => '2026-12-20',
        'status'            => 'disetujui',
        'pengaju_user_id'   => $humasYayasan->id,
    ]);

    Sanctum::actingAs($humasUnit1);
    $this->putJson("/api/perencanaan/{$kegLintas->id}/dokumentasi", [
        'lokasi_kegiatan' => 'Lapangan PG',
    ])->assertOk();

    Sanctum::actingAs($humasUnit3);
    $this->putJson("/api/perencanaan/{$kegLintas->id}/dokumentasi", [
        'lokasi_kegiatan' => 'Lapangan SD',
    ])->assertStatus(403);

    // 2. Interaksi unit Boarding (unit_id 6) boleh dilihat Kepsek SMP (unit 4), ditolak Kepsek SD (unit 3)
    $interaksiBoarding = Interaksi::create([
        'master_user_id'    => $humasYayasan->id,
        'unit_id'           => 6,
        'tanggal_interaksi' => now(),
        'jenis_interaksi'   => 'Laporan Internal',
        'topik_interaksi'   => 'Laporan Asrama',
        'sumber_interaksi'  => 'Portal Internal',
        'status'            => 'tercatat',
    ]);

    Sanctum::actingAs($kepsekSmp);
    $this->getJson("/api/interaksi/{$interaksiBoarding->id}")->assertOk();

    Sanctum::actingAs($kepsekSd);
    $this->getJson("/api/interaksi/{$interaksiBoarding->id}")->assertStatus(403);

    // 3. MasukanController::store menolak humas_unit #1 membuat masukan di atas interaksi unit #3
    $interaksiUnit3 = Interaksi::create([
        'master_user_id'    => $humasUnit3->id,
        'unit_id'           => 3,
        'tanggal_interaksi' => now(),
        'jenis_interaksi'   => 'Tatap Muka',
        'topik_interaksi'   => 'Keluhan Unit SD',
        'sumber_interaksi'  => 'Tamu',
        'status'            => 'tercatat',
    ]);

    Sanctum::actingAs($humasUnit1);
    $this->postJson('/api/masukan', [
        'interaksi_id'   => $interaksiUnit3->id,
        'jenis_masukan'  => 'Keluhan',
        'judul_masukan'  => 'Test Lintas Unit Ilegal',
        'isi_masukan'    => 'Isi masukan',
        'sumber_masukan' => 'Manual',
    ])->assertStatus(403);
});
