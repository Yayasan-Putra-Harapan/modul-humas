<?php

/**
 * RoleAccessSimulationTest.php
 * ============================================================
 * Tahap 6 — Pengujian Hak Akses 4 Role (End-to-End Simulation)
 *
 * Skenario yang dicakup:
 *  A. Humas Unit  — data scoping, CRUD, anti-IDOR
 *  B. Kepala Sekolah — readonly, persetujuan terbatas per unit
 *  C. Humas Yayasan — akses lintas unit, hapus interaksi
 *  D. Ketua Yayasan — readonly total, beri arahan
 *  E. /api/user    — format respons yang benar per role
 * ============================================================
 */

use App\Models\Interaksi;
use App\Models\Masukan;
use App\Models\PerencanaanKegiatan;
use App\Models\Publikasi;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

// ─── Helper factories ────────────────────────────────────────

function makeUser(string $role, ?int $unitId = null): User
{
    $user = User::factory()->create([
        'unit_id'             => $unitId,
        'wajib_ganti_password' => false,
        'akses_aktif'          => true,
    ]);
    $user->assignRole($role);
    return $user;
}

function makeInteraksi(int $unitId, int $userId): Interaksi
{
    return Interaksi::create([
        'unit_id'           => $unitId,
        'master_user_id'    => $userId,
        'tanggal_interaksi' => now(),
        'jenis_interaksi'   => 'Pertemuan',
        'topik_interaksi'   => "Interaksi unit {$unitId}",
        'sumber_interaksi'  => 'Tatap Muka',
    ]);
}

function makeMasukan(int $interaksiId): Masukan
{
    return Masukan::create([
        'interaksi_id'  => $interaksiId,
        'jenis_masukan' => 'Keluhan',
        'judul_masukan' => 'Test Masukan',
        'isi_masukan'   => 'Detail isi masukan',
        'sumber_masukan' => 'Tatap Muka',
        'prioritas'     => 'normal',
        'status_masukan' => 'baru',
    ]);
}

function makePublikasi(int $unitId, int $userId, string $status = 'draft'): Publikasi
{
    return Publikasi::create([
        'judul_publikasi'  => "Publikasi Unit {$unitId}",
        'isi_publikasi'    => 'Isi konten publikasi',
        'jenis_publikasi'  => 'Kegiatan',
        'unit_pengaju_id'  => $unitId,
        'cakupan_unit_id'  => $unitId,
        'pengaju_user_id'  => $userId,
        'status_publikasi' => $status,
    ]);
}

// ─── Setup ───────────────────────────────────────────────────

beforeEach(function () {
    (new RoleSeeder())->run();
    (new PermissionSeeder())->run();
    (new RolePermissionSeeder())->run();
    app()[PermissionRegistrar::class]->forgetCachedPermissions();
});

// ─────────────────────────────────────────────────────────────
// KELOMPOK A: HUMAS UNIT
// ─────────────────────────────────────────────────────────────

test('[A1] humas_unit hanya melihat interaksi unit sendiri via API', function () {
    $humasA = makeUser('humas_unit', 1);
    $humasB = makeUser('humas_unit', 2);

    $ia = makeInteraksi(1, $humasA->id);
    $ib = makeInteraksi(2, $humasB->id);

    Sanctum::actingAs($humasA);
    $response = $this->getJson('/api/interaksi');
    $response->assertStatus(200);

    // Response menggunakan paginator Laravel: data.data berisi array record
    $ids = collect($response->json('data.data'))->pluck('id');
    expect($ids)->toContain($ia->id)->not->toContain($ib->id);
});

test('[A2] humas_unit tidak bisa akses interaksi unit lain via ID langsung (anti-IDOR)', function () {
    $humasA = makeUser('humas_unit', 1);
    $humasB = makeUser('humas_unit', 2);

    $ib = makeInteraksi(2, $humasB->id);

    Sanctum::actingAs($humasA);
    $this->getJson("/api/interaksi/{$ib->id}")->assertStatus(403);
});

test('[A3] humas_unit bisa membuat interaksi pada unitnya', function () {
    $humasA = makeUser('humas_unit', 1);

    Sanctum::actingAs($humasA);
    $response = $this->postJson('/api/interaksi', [
        'unit_id'           => 1,
        'master_user_id'    => $humasA->id,
        'tanggal_interaksi' => now()->toDateString(),
        'jenis_interaksi'   => 'Konsultasi',
        'topik_interaksi'   => 'PPDB SMP',
        'sumber_interaksi'  => 'WhatsApp',
    ]);
    $response->assertStatus(201);
});

test('[A4] humas_unit tidak bisa mengakses endpoint perencanaan.approve (403)', function () {
    $humasA  = makeUser('humas_unit', 1);
    $kepsekA = makeUser('kepala_sekolah', 1);

    $kegiatan = PerencanaanKegiatan::create([
        'nama_kegiatan'    => 'Outbound SMP',
        'lingkup'          => 'unit',
        'unit_terlibat_ids' => [1],
        'tanggal_mulai'    => now()->addDays(7)->toDateString(),
        'pengaju_user_id'  => $humasA->id,
        'status'           => 'menunggu_persetujuan',
    ]);
    // Buat baris persetujuan manual dengan semua kolom wajib
    $kegiatan->persetujuan()->create([
        'unit_id'         => 1,
        'pejabat_user_id' => $kepsekA->id,
        'peran_pejabat'   => 'kepala_sekolah',
        'status_persetujuan' => 'menunggu',
    ]);

    // humas_unit tidak punya permission perencanaan.approve → 403 dari middleware
    Sanctum::actingAs($humasA);
    $this->putJson("/api/perencanaan/{$kegiatan->id}/setujui")->assertStatus(403);
});

test('[A5] humas_unit tidak bisa mengakses masukan unit lain (anti-IDOR)', function () {
    $humasA = makeUser('humas_unit', 1);
    $humasB = makeUser('humas_unit', 2);

    $ib      = makeInteraksi(2, $humasB->id);
    $masukan = makeMasukan($ib->id);

    Sanctum::actingAs($humasA);
    $this->getJson("/api/masukan/{$masukan->id}")->assertStatus(403);
});

// ─────────────────────────────────────────────────────────────
// KELOMPOK B: KEPALA SEKOLAH
// ─────────────────────────────────────────────────────────────

test('[B1] kepala_sekolah tidak bisa mencatat interaksi (403)', function () {
    $kepsekA = makeUser('kepala_sekolah', 1);

    Sanctum::actingAs($kepsekA);
    $this->postJson('/api/interaksi', [
        'unit_id'           => 1,
        'master_user_id'    => $kepsekA->id,
        'tanggal_interaksi' => now()->toDateString(),
        'jenis_interaksi'   => 'Rapat',
        'topik_interaksi'   => 'Rapat Koordinasi',
        'sumber_interaksi'  => 'Tatap Muka',
    ])->assertStatus(403);
});

test('[B2] kepala_sekolah hanya melihat publikasi unit miliknya', function () {
    $humasA  = makeUser('humas_unit', 1);
    $humasB  = makeUser('humas_unit', 2);
    $kepsekA = makeUser('kepala_sekolah', 1);

    $pubA = makePublikasi(1, $humasA->id, 'menunggu_persetujuan');
    $pubB = makePublikasi(2, $humasB->id, 'menunggu_persetujuan');

    Sanctum::actingAs($kepsekA);
    $response = $this->getJson('/api/publikasi');
    $response->assertStatus(200);

    // Response menggunakan paginator Laravel: data.data berisi array record
    $ids = collect($response->json('data.data'))->pluck('id');
    expect($ids)->toContain($pubA->id)->not->toContain($pubB->id);
});

test('[B3] kepala_sekolah tidak bisa menyetujui publikasi unit lain (403)', function () {
    $humasB = makeUser('humas_unit', 2);
    $kepsekA = makeUser('kepala_sekolah', 1);

    $pubB = makePublikasi(2, $humasB->id, 'menunggu_persetujuan');

    Sanctum::actingAs($kepsekA);
    $this->putJson("/api/publikasi/{$pubB->id}/setujui", [
        'catatan' => 'Mencoba menyetujui unit lain',
    ])->assertStatus(403);
});

test('[B4] kepala_sekolah bisa menyetujui perencanan unit miliknya', function () {
    $humasA  = makeUser('humas_unit', 1);
    $kepsekA = makeUser('kepala_sekolah', 1);

    $kegiatan = PerencanaanKegiatan::create([
        'nama_kegiatan'    => 'Pameran SMP',
        'lingkup'          => 'unit',
        'unit_terlibat_ids' => [1],
        'tanggal_mulai'    => now()->addDays(5)->toDateString(),
        'pengaju_user_id'  => $humasA->id,
        'status'           => 'menunggu_persetujuan',
    ]);
    $kegiatan->persetujuan()->create([
        'unit_id'            => 1,
        'pejabat_user_id'    => $kepsekA->id,
        'peran_pejabat'      => 'kepala_sekolah',
        'status_persetujuan' => 'menunggu',
    ]);

    Sanctum::actingAs($kepsekA);
    $this->putJson("/api/perencanaan/{$kegiatan->id}/setujui")
         ->assertStatus(200);

    expect($kegiatan->fresh()->status)->toBe('disetujui');
});

test('[B5] kepala_sekolah tidak bisa menyetujui perencanaan unit lain (403)', function () {
    $humasA  = makeUser('humas_unit', 1);
    $kepsekA = makeUser('kepala_sekolah', 1);
    $kepsekB = makeUser('kepala_sekolah', 2);

    $kegiatan = PerencanaanKegiatan::create([
        'nama_kegiatan'    => 'Karya Wisata Unit B',
        'lingkup'          => 'unit',
        'unit_terlibat_ids' => [2],
        'tanggal_mulai'    => now()->addDays(5)->toDateString(),
        'pengaju_user_id'  => $humasA->id,
        'status'           => 'menunggu_persetujuan',
    ]);
    $kegiatan->persetujuan()->create([
        'unit_id'            => 2,
        'pejabat_user_id'    => $kepsekB->id,
        'peran_pejabat'      => 'kepala_sekolah',
        'status_persetujuan' => 'menunggu',
    ]);

    // Kepsek unit A mencoba menyetujui kegiatan unit B → 403
    Sanctum::actingAs($kepsekA);
    $this->putJson("/api/perencanaan/{$kegiatan->id}/setujui")
         ->assertStatus(403);
});

// ─────────────────────────────────────────────────────────────
// KELOMPOK C: HUMAS YAYASAN
// ─────────────────────────────────────────────────────────────

test('[C1] humas_yayasan melihat interaksi seluruh unit', function () {
    $humasA = makeUser('humas_unit', 1);
    $humasB = makeUser('humas_unit', 2);
    $humasY = makeUser('humas_yayasan');

    $ia = makeInteraksi(1, $humasA->id);
    $ib = makeInteraksi(2, $humasB->id);

    Sanctum::actingAs($humasY);
    $response = $this->getJson('/api/interaksi');
    $response->assertStatus(200);

    // Response menggunakan paginator Laravel: data.data berisi array record
    $ids = collect($response->json('data.data'))->pluck('id');
    expect($ids)->toContain($ia->id)->toContain($ib->id);
});

test('[C2] humas_yayasan bisa menghapus interaksi unit manapun', function () {
    $humasA = makeUser('humas_unit', 1);
    $humasY = makeUser('humas_yayasan');

    $ia = makeInteraksi(1, $humasA->id);

    Sanctum::actingAs($humasY);
    $this->deleteJson("/api/interaksi/{$ia->id}")->assertStatus(200);
});

test('[C3] humas_unit hanya bisa menghapus interaksi unit sendiri (403 jika bukan miliknya)', function () {
    $humasA = makeUser('humas_unit', 1);
    $humasB = makeUser('humas_unit', 2);

    $ib = makeInteraksi(2, $humasB->id);

    Sanctum::actingAs($humasA);
    $this->deleteJson("/api/interaksi/{$ib->id}")->assertStatus(403);
});

test('[C4] humas_yayasan bisa membuat dan mengirimkan kegiatan lintas unit', function () {
    $humasY  = makeUser('humas_yayasan');
    // Siapkan kepala sekolah untuk unit 1 dan 2 agar submit bisa buat baris persetujuan
    $kepsek1 = makeUser('kepala_sekolah', 1);
    $kepsek2 = makeUser('kepala_sekolah', 2);

    Sanctum::actingAs($humasY);
    $createResponse = $this->postJson('/api/perencanaan', [
        'nama_kegiatan'    => 'Festival Yayasan 2026',
        'lingkup'          => 'lintas_unit',
        'unit_terlibat_ids' => [1, 2],
        'tanggal_mulai'    => now()->addDays(30)->toDateString(),
    ]);
    $createResponse->assertStatus(201);

    $kegiatanId = $createResponse->json('data.id');

    $submitResponse = $this->postJson("/api/perencanaan/{$kegiatanId}/submit");
    $submitResponse->assertStatus(200);

    // Harus ada 2 baris persetujuan — satu per kepala_sekolah dari unit terlibat
    $kegiatan = PerencanaanKegiatan::find($kegiatanId);
    expect($kegiatan->persetujuan()->count())->toBe(2);
});

// ─────────────────────────────────────────────────────────────
// KELOMPOK D: KETUA YAYASAN
// ─────────────────────────────────────────────────────────────

test('[D1] ketua_yayasan bisa melihat seluruh interaksi (read-only)', function () {
    $humasA = makeUser('humas_unit', 1);
    $humasB = makeUser('humas_unit', 2);
    $ketua  = makeUser('ketua_yayasan');

    $ia = makeInteraksi(1, $humasA->id);
    $ib = makeInteraksi(2, $humasB->id);

    Sanctum::actingAs($ketua);
    $response = $this->getJson('/api/interaksi');
    $response->assertStatus(200);

    // Response menggunakan paginator Laravel: data.data berisi array record
    $ids = collect($response->json('data.data'))->pluck('id');
    expect($ids)->toContain($ia->id)->toContain($ib->id);
});

test('[D2] ketua_yayasan tidak bisa mencatat interaksi (403)', function () {
    $ketua = makeUser('ketua_yayasan');

    Sanctum::actingAs($ketua);
    $this->postJson('/api/interaksi', [
        'unit_id'           => 1,
        'master_user_id'    => $ketua->id,
        'tanggal_interaksi' => now()->toDateString(),
        'jenis_interaksi'   => 'Rapat',
        'topik_interaksi'   => 'Kebijakan Yayasan',
        'sumber_interaksi'  => 'Tatap Muka',
    ])->assertStatus(403);
});

test('[D3] ketua_yayasan bisa memberikan arahan pada masukan lintas unit', function () {
    $humasA  = makeUser('humas_unit', 1);
    $humasB  = makeUser('humas_unit', 2);
    $ketua   = makeUser('ketua_yayasan');

    // Masukan dari unit A
    $ia      = makeInteraksi(1, $humasA->id);
    $masukanA = makeMasukan($ia->id);

    // Masukan dari unit B
    $ib      = makeInteraksi(2, $humasB->id);
    $masukanB = makeMasukan($ib->id);

    Sanctum::actingAs($ketua);

    // Ketua bisa beri arahan ke masukan unit A
    $this->putJson("/api/masukan/{$masukanA->id}/arahan", [
        'arahan_pimpinan' => 'Segera ditangani oleh unit A',
    ])->assertStatus(200);

    // Ketua bisa beri arahan ke masukan unit B juga
    $this->putJson("/api/masukan/{$masukanB->id}/arahan", [
        'arahan_pimpinan' => 'Koordinasikan dengan unit B',
    ])->assertStatus(200);
});

test('[D4] ketua_yayasan tidak bisa menghapus publikasi (403)', function () {
    $humasA = makeUser('humas_unit', 1);
    $ketua  = makeUser('ketua_yayasan');

    $pub = makePublikasi(1, $humasA->id);

    Sanctum::actingAs($ketua);
    $this->deleteJson("/api/publikasi/{$pub->id}")->assertStatus(403);
});

// ─────────────────────────────────────────────────────────────
// KELOMPOK E: ENDPOINT /api/user
// ─────────────────────────────────────────────────────────────

test('[E1] /api/user mengembalikan format lengkap untuk humas_unit', function () {
    $user = makeUser('humas_unit', 1);

    Sanctum::actingAs($user);
    $response = $this->getJson('/api/user');
    $response->assertStatus(200)
             ->assertJsonStructure([
                 'id', 'name', 'unit_id', 'roles', 'permissions',
                 'is_yayasan_scope', 'is_unit_scope',
             ])
             ->assertJsonPath('is_unit_scope', true)
             ->assertJsonPath('is_yayasan_scope', false)
             ->assertJsonPath('unit_id', 1);
});

test('[E2] /api/user mengembalikan is_yayasan_scope=true untuk humas_yayasan', function () {
    $user = makeUser('humas_yayasan');

    Sanctum::actingAs($user);
    $response = $this->getJson('/api/user');
    $response->assertStatus(200)
             ->assertJsonPath('is_yayasan_scope', true)
             ->assertJsonPath('is_unit_scope', false)
             ->assertJsonPath('unit_id', null);
});

test('[E3] /api/user mengembalikan is_yayasan_scope=true untuk ketua_yayasan', function () {
    $user = makeUser('ketua_yayasan');

    Sanctum::actingAs($user);
    $response = $this->getJson('/api/user');
    $response->assertStatus(200)
             ->assertJsonPath('is_yayasan_scope', true)
             ->assertJsonPath('is_unit_scope', false);
});

test('[E4] /api/user menyertakan daftar permissions yang tidak kosong', function () {
    $user = makeUser('humas_unit', 1);

    Sanctum::actingAs($user);
    $response = $this->getJson('/api/user');
    $permissions = $response->json('permissions');

    expect($permissions)->toBeArray()->not->toBeEmpty();
    expect(in_array('interaksi.view', $permissions))->toBeTrue();
    expect(in_array('interaksi.view_all', $permissions))->toBeFalse(); // humas_unit tidak punya ini
});
