<?php

use App\Models\Interaksi;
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

function makeBidangUser(string $role, ?int $unitId = null): User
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

test('perencanaan kegiatan mendukung bidang humas, anggaran opsional, dan filter per bidang', function () {
    $humas = makeBidangUser('humas_yayasan');
    Sanctum::actingAs($humas);

    $this->postJson('/api/perencanaan', [
        'nama_kegiatan' => 'Seminar Parenting Semester Ganjil',
        'lingkup'       => 'yayasan',
        'bidang_humas'  => 'parenting',
        'tanggal_mulai' => '2026-08-10',
        'anggaran'      => null,
        'lokasi_kegiatan' => 'Aula Utama Yayasan',
    ])->assertStatus(201);

    $this->postJson('/api/perencanaan', [
        'nama_kegiatan' => 'Gerakan Wakaf & ZIS Akhir Tahun',
        'lingkup'       => 'yayasan',
        'bidang_humas'  => 'lembaga_zis',
        'tanggal_mulai' => '2026-12-01',
    ])->assertStatus(201);

    $filtered = $this->getJson('/api/perencanaan?bidang=parenting')->assertOk();
    expect($filtered->json('data.data'))->toHaveCount(1);
    expect($filtered->json('data.data.0.bidang_humas'))->toBe('parenting');
    expect($filtered->json('data.data.0.lokasi_kegiatan'))->toBe('Aula Utama Yayasan');
});

test('pic atau bagian dokumentasi dapat memperbarui dokumentasi kegiatan sementara pengguna lain ditolak', function () {
    $humas = makeBidangUser('humas_unit', 1);
    $pic   = makeBidangUser('staf_internal', 1);
    $other = makeBidangUser('staf_internal', 1);

    $kegiatan = PerencanaanKegiatan::create([
        'nama_kegiatan'     => 'Kajian Rutin Masjid Sekolah',
        'lingkup'           => 'unit',
        'bidang_humas'      => 'masjid_sekolah',
        'tahun_perencanaan' => 2026,
        'unit_pengaju_id'   => 1,
        'unit_terlibat_ids' => [1],
        'tanggal_mulai'     => '2026-09-01',
        'pic_name'          => $pic->name,
        'pic_user_id'       => $pic->id,
        'pengaju_user_id'   => $humas->id,
        'status'            => 'disetujui',
    ]);

    // Staf lain yang bukan PIC ditolak (403)
    Sanctum::actingAs($other);
    $this->putJson("/api/perencanaan/{$kegiatan->id}/dokumentasi", [
        'tautan_dokumentasi' => 'https://drive.google.com/unauthorized',
    ])->assertStatus(403);

    // PIC yang ditunjuk boleh mengisi dokumentasi & jumlah peserta
    Sanctum::actingAs($pic);
    $this->putJson("/api/perencanaan/{$kegiatan->id}/dokumentasi", [
        'tautan_dokumentasi'           => 'https://drive.google.com/folder-masjid',
        'penanggung_jawab_dokumentasi' => 'Tim Dokumentasi Putra Harapan',
        'jumlah_peserta'               => 240,
        'catatan_dokumentasi'          => 'Foto dan video lengkap tersimpan di Drive.',
    ])->assertOk();

    $fresh = $kegiatan->fresh();
    expect($fresh->tautan_dokumentasi)->toBe('https://drive.google.com/folder-masjid');
    expect($fresh->penanggung_jawab_dokumentasi)->toBe('Tim Dokumentasi Putra Harapan');
    expect($fresh->jumlah_peserta)->toBe(240);
});

test('interaksi mendukung bidang humas dan ekspor csv kegiatan memuat bidang serta dokumentasi', function () {
    $humas = makeBidangUser('humas_yayasan');
    Sanctum::actingAs($humas);

    $this->postJson('/api/interaksi', [
        'tanggal_interaksi' => '2026-10-05 09:00:00',
        'jenis_interaksi'   => 'Koordinasi',
        'bidang_humas'      => 'kerja_sama_lembaga',
        'topik_interaksi'   => 'MoU Klinik Mitra Sekolah',
        'sumber_interaksi'  => 'Tatap Muka',
    ])->assertStatus(201);

    $list = $this->getJson('/api/interaksi?bidang=kerja_sama_lembaga')->assertOk();
    expect($list->json('data.data'))->toHaveCount(1);
    expect($list->json('data.data.0.bidang_humas'))->toBe('kerja_sama_lembaga');

    PerencanaanKegiatan::create([
        'nama_kegiatan'                => 'Open House Marketing PPDB',
        'lingkup'                      => 'yayasan',
        'bidang_humas'                 => 'marketing_ppdb',
        'tahun_perencanaan'            => 2026,
        'tanggal_mulai'                => '2026-11-10',
        'jumlah_peserta'               => 300,
        'tautan_dokumentasi'           => 'https://drive.google.com/ppdb',
        'penanggung_jawab_dokumentasi' => 'Divisi Dokumentasi',
        'pengaju_user_id'              => $humas->id,
        'status'                       => 'selesai',
    ]);

    $csvResponse = $this->get('/api/laporan/export?kategori=kegiatan')->assertOk();
    $csv = $csvResponse->streamedContent();
    expect($csv)->toContain('Bidang Humas');
    expect($csv)->toContain('Tautan Dokumentasi');
    expect($csv)->toContain('marketing_ppdb');
    expect($csv)->toContain('https://drive.google.com/ppdb');
});
