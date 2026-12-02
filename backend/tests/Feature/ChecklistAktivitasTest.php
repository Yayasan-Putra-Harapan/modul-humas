<?php

use App\Models\ChecklistAktivitas;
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

function makeChecklistUser(string $role, ?int $unitId = null): User
{
    $user = User::factory()->create([
        'unit_id'     => $unitId,
        'role'        => $role,
        'akses_aktif' => true,
    ]);
    $user->assignRole($role);
    return $user;
}

test('humas unit dapat membuat perencanaan dengan checklist awal, mencentang progres, dan status otomatis berjalan', function () {
    $humas1 = makeChecklistUser('humas_unit', 1);
    $humas2 = makeChecklistUser('humas_unit', 2);
    $kepsek1 = makeChecklistUser('kepala_sekolah', 1);

    Sanctum::actingAs($humas1);
    $createRes = $this->postJson('/api/perencanaan', [
        'nama_kegiatan' => 'Seminar Parenting Unit 1',
        'lingkup'       => 'unit',
        'tanggal_mulai' => now()->addDays(7)->toDateString(),
        'checklist'     => [
            ['judul_tugas' => 'Booking aula sekolah', 'tahap' => 'persiapan'],
            ['judul_tugas' => 'Cetak daftar hadir orang tua', 'tahap' => 'pelaksanaan'],
        ],
    ])->assertStatus(201);

    $kegId = $createRes->json('data.id');
    expect(ChecklistAktivitas::where('perencanaan_id', $kegId)->count())->toBe(2);

    // Tambah item ke-3 via endpoint checklist
    $addRes = $this->postJson("/api/perencanaan/{$kegId}/checklist", [
        'judul_tugas' => 'Dokumentasi & notulensi hasil',
        'tahap'       => 'pasca_kegiatan',
    ])->assertStatus(201);

    expect($addRes->json('checklist_total'))->toBe(3)
        ->and($addRes->json('progres_persen'))->toBe(0);

    // Humas unit lain ditolak (403 Anti-IDOR)
    Sanctum::actingAs($humas2);
    $this->getJson("/api/perencanaan/{$kegId}/checklist")->assertStatus(403);
    $this->postJson("/api/perencanaan/{$kegId}/checklist", ['judul_tugas' => 'Ilegal'])->assertStatus(403);

    // Kepala sekolah boleh melihat checklist tetapi tidak boleh mengubah (read-only 403)
    Sanctum::actingAs($kepsek1);
    $this->getJson("/api/perencanaan/{$kegId}/checklist")->assertStatus(200);
    $this->postJson("/api/perencanaan/{$kegId}/checklist", ['judul_tugas' => 'Ubah paksa'])->assertStatus(403);

    // Simulasikan kegiatan sudah disetujui pimpinan, lalu centang 1 item -> status kegiatan otomatis 'berjalan'
    PerencanaanKegiatan::find($kegId)->update(['status' => 'disetujui']);
    $firstChecklistId = ChecklistAktivitas::where('perencanaan_id', $kegId)->first()->id;

    Sanctum::actingAs($humas1);
    $toggleRes = $this->putJson("/api/perencanaan/{$kegId}/checklist/{$firstChecklistId}/toggle")
        ->assertStatus(200);

    expect($toggleRes->json('checklist_selesai'))->toBe(1)
        ->and($toggleRes->json('checklist_total'))->toBe(3)
        ->and($toggleRes->json('progres_persen'))->toBe(33)
        ->and($toggleRes->json('kegiatan_status'))->toBe('berjalan');

    // Uncheck kembali -> status kembali ke 'disetujui'
    $untoggleRes = $this->putJson("/api/perencanaan/{$kegId}/checklist/{$firstChecklistId}/toggle")
        ->assertStatus(200);

    expect($untoggleRes->json('checklist_selesai'))->toBe(0)
        ->and($untoggleRes->json('kegiatan_status'))->toBe('disetujui');
});

test('pic kegiatan (staf_internal) dapat melihat, menambah, dan mencentang checklist tugasnya sendiri', function () {
    $humas1 = makeChecklistUser('humas_unit', 1);
    $pic1   = makeChecklistUser('staf_internal', 1);
    $pic2   = makeChecklistUser('staf_internal', 1);

    $keg = PerencanaanKegiatan::create([
        'nama_kegiatan'     => 'Kunjungan Industri Siswa',
        'lingkup'           => 'unit',
        'unit_pengaju_id'   => 1,
        'unit_terlibat_ids' => [1],
        'tanggal_mulai'     => now()->addDays(3)->toDateString(),
        'pic_name'          => $pic1->name,
        'pic_user_id'       => $pic1->id,
        'pengaju_user_id'   => $humas1->id,
        'status'            => 'disetujui',
    ]);

    $item = ChecklistAktivitas::create([
        'perencanaan_id' => $keg->id,
        'judul_tugas'    => 'Konfirmasi bus & surat izin orang tua',
        'tahap'          => 'persiapan',
    ]);

    // PIC lain ditolak (403)
    Sanctum::actingAs($pic2);
    $this->getJson("/api/perencanaan/{$keg->id}/checklist")->assertStatus(403);
    $this->putJson("/api/perencanaan/{$keg->id}/checklist/{$item->id}/toggle")->assertStatus(403);

    // PIC yang ditunjuk dapat menambah & mencentang checklist
    Sanctum::actingAs($pic1);
    $this->postJson("/api/perencanaan/{$keg->id}/checklist", [
        'judul_tugas' => 'Absensi keberangkatan siswa',
        'tahap'       => 'pelaksanaan',
    ])->assertStatus(201);

    $toggle = $this->putJson("/api/perencanaan/{$keg->id}/checklist/{$item->id}/toggle")
        ->assertStatus(200);

    expect($toggle->json('checklist_selesai'))->toBe(1)
        ->and($toggle->json('checklist_total'))->toBe(2)
        ->and($toggle->json('progres_persen'))->toBe(50);

    // Portal internal ringkasan memuat checklist & progres_persen
    $portal = $this->getJson('/api/portal-internal/ringkasan')->assertStatus(200);
    expect($portal->json('data.tugas_pic.0.checklist_total'))->toBe(2)
        ->and($portal->json('data.tugas_pic.0.checklist_selesai'))->toBe(1)
        ->and($portal->json('data.tugas_pic.0.progres_persen'))->toBe(50);
});

test('ekspor csv kegiatan menyertakan kolom progres checklist', function () {
    $humas1 = makeChecklistUser('humas_unit', 1);

    $keg = PerencanaanKegiatan::create([
        'nama_kegiatan'     => 'Lomba Literasi Sekolah',
        'lingkup'           => 'unit',
        'unit_pengaju_id'   => 1,
        'unit_terlibat_ids' => [1],
        'tanggal_mulai'     => now()->toDateString(),
        'pengaju_user_id'   => $humas1->id,
        'status'            => 'berjalan',
    ]);

    ChecklistAktivitas::create([
        'perencanaan_id' => $keg->id,
        'judul_tugas'    => 'Persiapan juri',
        'tahap'          => 'persiapan',
        'is_selesai'     => true,
    ]);

    Sanctum::actingAs($humas1);
    $res = $this->get('/api/laporan/export?kategori=kegiatan')->assertStatus(200);
    $csv = $res->streamedContent();
    expect($csv)->toContain('Checklist Selesai')
        ->and($csv)->toContain('Total Checklist')
        ->and($csv)->toContain('Progres (%)')
        ->and($csv)->toContain('Lomba Literasi Sekolah');
});

test('humas unit yang ditunjuk sebagai pic kegiatan yayasan dapat melihat dan mengelola checklist kegiatannya', function () {
    $humasYayasan = makeChecklistUser('humas_yayasan', null);
    $picHumasUnit5 = makeChecklistUser('humas_unit', 5);

    $kegYayasan = PerencanaanKegiatan::create([
        'nama_kegiatan'     => 'Pameran Yayasan Lintas Unit',
        'lingkup'           => 'yayasan',
        'unit_pengaju_id'   => null,
        'unit_terlibat_ids' => [1, 3],
        'tanggal_mulai'     => now()->addDays(5)->toDateString(),
        'pic_name'          => $picHumasUnit5->name,
        'pic_user_id'       => $picHumasUnit5->id,
        'pengaju_user_id'   => $humasYayasan->id,
        'status'            => 'disetujui',
    ]);

    Sanctum::actingAs($picHumasUnit5);

    // Dapat melihat kegiatan yayasan tempatnya menjadi PIC
    $this->getJson("/api/perencanaan/{$kegYayasan->id}")->assertStatus(200);

    // Dapat menambah, mencentang, dan menghapus checklist
    $add = $this->postJson("/api/perencanaan/{$kegYayasan->id}/checklist", [
        'judul_tugas' => 'Koordinasi stan pameran',
        'tahap'       => 'persiapan',
    ])->assertStatus(201);

    $itemId = $add->json('item.id');

    $this->putJson("/api/perencanaan/{$kegYayasan->id}/checklist/{$itemId}/toggle")
        ->assertStatus(200)
        ->assertJsonPath('progres_persen', 100)
        ->assertJsonPath('kegiatan_status', 'berjalan');

    $this->deleteJson("/api/perencanaan/{$kegYayasan->id}/checklist/{$itemId}")
        ->assertStatus(200)
        ->assertJsonPath('checklist_total', 0)
        ->assertJsonPath('kegiatan_status', 'disetujui');
});
