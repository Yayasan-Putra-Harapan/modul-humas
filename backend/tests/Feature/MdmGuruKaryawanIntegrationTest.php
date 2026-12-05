<?php

use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    (new RoleSeeder())->run();
    (new PermissionSeeder())->run();
    (new RolePermissionSeeder())->run();
    app()[PermissionRegistrar::class]->forgetCachedPermissions();
    Cache::flush();

    config([
        'services.mdm.base_url' => 'https://mdm.test/api/v1',
        'services.mdm.token'    => 'test-mdm-token',
    ]);

    Http::fake([
        'https://mdm.test/api/v1/units*' => Http::response([
            'data' => [
                ['id' => 1, 'kode_unit' => 'PG', 'nama_unit' => 'Playgroup Putra Harapan', 'jenjang' => 'PG', 'is_aktif' => true],
                ['id' => 4, 'kode_unit' => 'SMP', 'nama_unit' => 'SMP Putra Harapan', 'jenjang' => 'SMP', 'is_aktif' => true],
                ['id' => 5, 'kode_unit' => 'SMA', 'nama_unit' => 'SMA Putra Harapan', 'jenjang' => 'SMA', 'is_aktif' => true],
            ],
            'meta' => ['last_page' => 1],
        ], 200),
        'https://mdm.test/api/v1/karyawan*' => Http::response([
            'data' => [
                [
                    'id'        => 9,
                    'nip'       => 'STAF-009',
                    'nama'      => 'Dayana Gerlach',
                    'email'     => 'dayana@example.org',
                    'unit_id'   => 1,
                    'unit'      => ['id' => 1, 'nama_unit' => 'Playgroup Putra Harapan'],
                    'role'      => 'staf',
                    'roles'     => ['staf'],
                    'is_aktif'  => true,
                ],
                [
                    'id'        => 15,
                    'nip'       => 'RANGKAP-015',
                    'nama'      => 'Walker Reynolds',
                    'email'     => 'walker@example.org',
                    'unit_id'   => 5,
                    'unit'      => ['id' => 5, 'nama_unit' => 'SMA Putra Harapan'],
                    'role'      => 'staf',
                    'roles'     => ['guru', 'staf'],
                    'is_aktif'  => true,
                ],
                [
                    'id'        => 20,
                    'nip'       => 'KS-020',
                    'nama'      => 'Na Jaemin',
                    'email'     => 'jaemin@example.org',
                    'unit_id'   => 1,
                    'unit'      => ['id' => 1, 'nama_unit' => 'Playgroup Putra Harapan'],
                    'role'      => 'kepala_sekolah',
                    'roles'     => ['kepala_sekolah'],
                    'is_aktif'  => true,
                ],
            ],
            'meta' => ['last_page' => 1],
        ], 200),
        'https://mdm.test/api/v1/guru*' => Http::response([
            'data' => [
                [
                    'id'        => 10,
                    'nip'       => 'GURU-010',
                    'nama'      => 'Prof. Nat Mueller',
                    'email'     => 'nat.mueller@example.org',
                    'unit_id'   => 4,
                    'unit'      => ['id' => 4, 'nama_unit' => 'SMP Putra Harapan'],
                    'role'      => 'guru',
                    'roles'     => ['guru'],
                    'is_aktif'  => true,
                ],
                [
                    'id'        => 15,
                    'nip'       => 'RANGKAP-015',
                    'nama'      => 'Walker Reynolds',
                    'email'     => 'walker@example.org',
                    'unit_id'   => 5,
                    'unit'      => ['id' => 5, 'nama_unit' => 'SMA Putra Harapan'],
                    'role'      => 'staf',
                    'roles'     => ['guru', 'staf'],
                    'is_aktif'  => true,
                ],
            ],
            'meta' => ['last_page' => 1],
        ], 200),
    ]);
});

test('pengguna controller menggabungkan dan mendeduplikasi data guru dan karyawan dari mdm serta mendukung penunjukan rangkap humas', function () {
    $admin = User::factory()->create(['role' => 'admin_modul', 'akses_aktif' => true]);
    $admin->assignRole('admin_modul');

    Sanctum::actingAs($admin);

    // 1. Daftar pegawai aktif menggabungkan /karyawan (9, 15, 20) + /guru (10, 15) tanpa duplikat ID 15 -> total 4
    $list = $this->getJson('/api/pengguna/karyawan-aktif')->assertStatus(200);
    $rows = collect($list->json('data'));

    expect($rows)->toHaveCount(4);
    expect($rows->firstWhere('id', 10)['kategori_kepegawaian'])->toBe('Guru');
    expect($rows->firstWhere('id', 9)['kategori_kepegawaian'])->toBe('Karyawan / Staf');
    expect($rows->firstWhere('id', 15)['kategori_kepegawaian'])->toBe('Guru & Staf');

    // 2. Guru dari endpoint /guru dapat ditunjuk merangkap sebagai Humas Unit
    $this->postJson('/api/pengguna/buat-akun', [
        'mdm_karyawan_id' => 10,
        'role'            => 'humas_unit',
    ])->assertStatus(201)
      ->assertJsonPath('data.role', 'humas_unit')
      ->assertJsonPath('data.unit_id', 4);

    // 3. Staf dari endpoint /karyawan dapat ditunjuk merangkap sebagai Humas Unit atau Humas Yayasan
    $this->postJson('/api/pengguna/buat-akun', [
        'mdm_karyawan_id' => 9,
        'role'            => 'humas_yayasan',
    ])->assertStatus(201)
      ->assertJsonPath('data.role', 'humas_yayasan')
      ->assertJsonPath('data.unit_id', null);

    // 4. Pegawai rangkap Guru & Staf juga dapat dijadikan PIC staf_internal
    $this->postJson('/api/pengguna/buat-akun', [
        'mdm_karyawan_id' => 15,
        'role'            => 'staf_internal',
    ])->assertStatus(201)
      ->assertJsonPath('data.role', 'staf_internal')
      ->assertJsonPath('data.unit_id', 5);
});

test('pic picker (/api/karyawan-aktif) menampilkan guru dari endpoint /guru maupun staf dari /karyawan', function () {
    $humas = User::factory()->create(['role' => 'humas_unit', 'unit_id' => 4, 'akses_aktif' => true]);
    $humas->assignRole('humas_unit');

    Sanctum::actingAs($humas);
    $res = $this->getJson('/api/karyawan-aktif')->assertStatus(200);
    $names = collect($res->json('data'))->pluck('nama');

    expect($names)->toContain('Prof. Nat Mueller')
        ->and($names)->toContain('Dayana Gerlach')
        ->and($names)->toContain('Walker Reynolds');
});
