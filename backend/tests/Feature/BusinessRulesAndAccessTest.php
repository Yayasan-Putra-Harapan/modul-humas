<?php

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

beforeEach(function () {
    (new RoleSeeder())->run();
    (new PermissionSeeder())->run();
    (new RolePermissionSeeder())->run();
    app()[PermissionRegistrar::class]->forgetCachedPermissions();
});

test('data scoping membatasi kueri humas_unit hanya pada unit miliknya', function () {
    $humasSmp = User::factory()->create(['unit_id' => 1, 'role' => 'humas_unit']);
    $humasSmp->assignRole('humas_unit');

    $humasSma = User::factory()->create(['unit_id' => 2, 'role' => 'humas_unit']);
    $humasSma->assignRole('humas_unit');

    $humasYayasan = User::factory()->create(['unit_id' => null, 'role' => 'humas_yayasan']);
    $humasYayasan->assignRole('humas_yayasan');

    // Buat data interaksi SMP & SMA
    $interaksiSmp = Interaksi::create([
        'unit_id' => 1,
        'master_user_id' => $humasSmp->id,
        'tanggal_interaksi' => now(),
        'jenis_interaksi' => 'Pertemuan',
        'topik_interaksi' => 'Koordinasi Orang Tua SMP',
        'sumber_interaksi' => 'Tatap Muka',
    ]);

    $interaksiSma = Interaksi::create([
        'unit_id' => 2,
        'master_user_id' => $humasSma->id,
        'tanggal_interaksi' => now(),
        'jenis_interaksi' => 'Pertemuan',
        'topik_interaksi' => 'Koordinasi Orang Tua SMA',
        'sumber_interaksi' => 'Tatap Muka',
    ]);

    // Humas SMP hanya melihat interaksi SMP
    $smpList = Interaksi::forUser($humasSmp)->pluck('id');
    expect($smpList)->toContain($interaksiSmp->id)
        ->and($smpList)->not->toContain($interaksiSma->id);

    // Humas Yayasan melihat seluruh interaksi
    $yayasanList = Interaksi::forUser($humasYayasan)->pluck('id');
    expect($yayasanList)->toContain($interaksiSmp->id)
        ->and($yayasanList)->toContain($interaksiSma->id);
});

test('alur persetujuan publikasi unit hanya boleh disetujui oleh kepala sekolah unit terkait', function () {
    $humasSmp = User::factory()->create(['unit_id' => 1, 'role' => 'humas_unit', 'wajib_ganti_password' => false, 'akses_aktif' => true]);
    $humasSmp->assignRole('humas_unit');

    $kepsekSmp = User::factory()->create(['unit_id' => 1, 'role' => 'kepala_sekolah', 'wajib_ganti_password' => false, 'akses_aktif' => true]);
    $kepsekSmp->assignRole('kepala_sekolah');

    $kepsekSma = User::factory()->create(['unit_id' => 2, 'role' => 'kepala_sekolah', 'wajib_ganti_password' => false, 'akses_aktif' => true]);
    $kepsekSma->assignRole('kepala_sekolah');

    $publikasiSmp = Publikasi::create([
        'judul_publikasi' => 'Pentas Seni SMP',
        'isi_publikasi' => 'Detail pentas seni SMP',
        'jenis_publikasi' => 'Kegiatan',
        'unit_pengaju_id' => 1,
        'cakupan_unit_id' => 1,
        'pengaju_user_id' => $humasSmp->id,
        'status_publikasi' => 'menunggu_persetujuan',
    ]);

    // 1. Kepsek SMA mencoba menyetujui publikasi SMP -> DITOLAK (403)
    Sanctum::actingAs($kepsekSma);
    $responseWrongKepsek = $this->putJson("/api/publikasi/{$publikasiSmp->id}/setujui", [
        'catatan' => 'Mencoba menyetujui',
    ]);
    $responseWrongKepsek->assertStatus(403);

    // 2. Kepsek SMP yang berwenang menyetujui -> BERHASIL (200)
    Sanctum::actingAs($kepsekSmp);
    $responseRightKepsek = $this->putJson("/api/publikasi/{$publikasiSmp->id}/setujui", [
        'catatan' => 'Disetujui untuk dipublikasi.',
    ]);
    $responseRightKepsek->assertStatus(200);

    expect($publikasiSmp->fresh()->status_publikasi)->toBe('disetujui');

    // 3. Humas SMP menerbitkan publikasi yang sudah disetujui -> BERHASIL (200)
    Sanctum::actingAs($humasSmp);
    $responsePublish = $this->putJson("/api/publikasi/{$publikasiSmp->id}/publish");
    $responsePublish->assertStatus(200);

    expect($publikasiSmp->fresh()->status_publikasi)->toBe('dipublikasikan');
});

test('perencanaan kegiatan lintas unit membutuhkan persetujuan seluruh kepala sekolah terlibat', function () {
    $humasYayasan = User::factory()->create(['unit_id' => null, 'role' => 'humas_yayasan', 'wajib_ganti_password' => false, 'akses_aktif' => true]);
    $humasYayasan->assignRole('humas_yayasan');

    $kepsekSmp = User::factory()->create(['unit_id' => 1, 'role' => 'kepala_sekolah', 'wajib_ganti_password' => false, 'akses_aktif' => true]);
    $kepsekSmp->assignRole('kepala_sekolah');

    $kepsekSma = User::factory()->create(['unit_id' => 2, 'role' => 'kepala_sekolah', 'wajib_ganti_password' => false, 'akses_aktif' => true]);
    $kepsekSma->assignRole('kepala_sekolah');

    // Humas Yayasan membuat kegiatan lintas unit (SMP & SMA)
    $kegiatan = PerencanaanKegiatan::create([
        'nama_kegiatan' => 'Pameran Karya SMP & SMA',
        'lingkup' => 'lintas_unit',
        'unit_terlibat_ids' => [1, 2],
        'tanggal_mulai' => now()->addDays(10)->toDateString(),
        'pengaju_user_id' => $humasYayasan->id,
        'status' => 'draft',
    ]);

    // Submit kegiatan
    Sanctum::actingAs($humasYayasan);
    $submitResponse = $this->postJson("/api/perencanaan/{$kegiatan->id}/submit");
    $submitResponse->assertStatus(200);

    // Harus terbentuk 2 baris persetujuan untuk 2 kepsek
    expect($kegiatan->persetujuan()->count())->toBe(2);

    // Kepsek SMP menyetujui
    Sanctum::actingAs($kepsekSmp);
    $responseKepsek1 = $this->putJson("/api/perencanaan/{$kegiatan->id}/setujui");
    $responseKepsek1->assertStatus(200);

    // Status kegiatan HARUS TETAP 'menunggu_persetujuan' karena Kepsek SMA belum menyetujui
    expect($kegiatan->fresh()->status)->toBe('menunggu_persetujuan');

    // Kepsek SMA menyetujui
    Sanctum::actingAs($kepsekSma);
    $responseKepsek2 = $this->putJson("/api/perencanaan/{$kegiatan->id}/setujui");
    $responseKepsek2->assertStatus(200);

    // Setelah seluruh pejabat menyetujui, status kegiatan berubah menjadi 'disetujui'
    expect($kegiatan->fresh()->status)->toBe('disetujui');
});

test('kepala sekolah hanya dapat memberikan arahan masukan pada unit miliknya', function () {
    $humasSmp = User::factory()->create(['unit_id' => 1, 'role' => 'humas_unit']);
    $humasSmp->assignRole('humas_unit');

    $kepsekSmp = User::factory()->create(['unit_id' => 1, 'role' => 'kepala_sekolah', 'wajib_ganti_password' => false, 'akses_aktif' => true]);
    $kepsekSmp->assignRole('kepala_sekolah');

    $kepsekSma = User::factory()->create(['unit_id' => 2, 'role' => 'kepala_sekolah', 'wajib_ganti_password' => false, 'akses_aktif' => true]);
    $kepsekSma->assignRole('kepala_sekolah');

    $interaksi = Interaksi::create([
        'unit_id' => 1,
        'master_user_id' => $humasSmp->id,
        'tanggal_interaksi' => now(),
        'jenis_interaksi' => 'Keluhan',
        'topik_interaksi' => 'Fasilitas Lab SMP',
        'sumber_interaksi' => 'Kotak Saran',
    ]);

    $masukan = Masukan::create([
        'interaksi_id' => $interaksi->id,
        'jenis_masukan' => 'Keluhan',
        'judul_masukan' => 'AC Lab SMP Kurang Dingin',
        'isi_masukan' => 'Perlu servis AC berkala',
        'sumber_masukan' => 'Kotak Saran',
        'prioritas' => 'normal',
        'status_masukan' => 'baru',
    ]);

    // Kepsek SMA mencoba memberi arahan ke masukan SMP -> 403 Ditolak
    Sanctum::actingAs($kepsekSma);
    $responseKepsekSma = $this->putJson("/api/masukan/{$masukan->id}/arahan", [
        'arahan_pimpinan' => 'Perbaiki segera',
    ]);
    $responseKepsekSma->assertStatus(403);

    // Kepsek SMP memberi arahan -> 200 Berhasil
    Sanctum::actingAs($kepsekSmp);
    $responseKepsekSmp = $this->putJson("/api/masukan/{$masukan->id}/arahan", [
        'arahan_pimpinan' => 'Segera hubungi tim teknisi untuk perbaikan.',
    ]);
    $responseKepsekSmp->assertStatus(200);

    $masukan->refresh();
    expect($masukan->arahan_pimpinan)->toBe('Segera hubungi tim teknisi untuk perbaikan.')
        ->and($masukan->pemberi_arahan_user_id)->toBe($kepsekSmp->id)
        ->and($masukan->status_masukan)->toBe('diproses');
});

test('publikasi unit boarding school wajib disetujui kepala sekolah smp dan kepala sekolah sma', function () {
    $humasBoarding = User::factory()->create(['unit_id' => 6, 'role' => 'humas_unit', 'wajib_ganti_password' => false, 'akses_aktif' => true]);
    $humasBoarding->assignRole('humas_unit');

    $kepsekSd = User::factory()->create(['unit_id' => 3, 'role' => 'kepala_sekolah', 'wajib_ganti_password' => false, 'akses_aktif' => true]);
    $kepsekSd->assignRole('kepala_sekolah');

    $kepsekSmp = User::factory()->create(['unit_id' => 4, 'role' => 'kepala_sekolah', 'wajib_ganti_password' => false, 'akses_aktif' => true]);
    $kepsekSmp->assignRole('kepala_sekolah');

    $kepsekSma = User::factory()->create(['unit_id' => 5, 'role' => 'kepala_sekolah', 'wajib_ganti_password' => false, 'akses_aktif' => true]);
    $kepsekSma->assignRole('kepala_sekolah');

    Sanctum::actingAs($humasBoarding);
    $create = $this->postJson('/api/publikasi', [
        'judul_publikasi' => 'Kegiatan Tahfidz Boarding School',
        'isi_publikasi'   => 'Jadwal wisuda tahfidz asrama putra & putri.',
        'jenis_publikasi' => 'Kegiatan',
        'auto_publish'    => true,
    ])->assertStatus(201);

    $pubId = $create->json('data.id');
    $this->postJson("/api/publikasi/{$pubId}/submit")->assertStatus(200);

    // Kepsek SD tidak berwenang menyetujui publikasi Boarding -> 403
    Sanctum::actingAs($kepsekSd);
    $this->putJson("/api/publikasi/{$pubId}/setujui")->assertStatus(403);

    // Kepsek SMP menyetujui -> masih menunggu persetujuan Kepsek SMA
    Sanctum::actingAs($kepsekSmp);
    $step1 = $this->putJson("/api/publikasi/{$pubId}/setujui", ['catatan' => 'ACC SMP'])->assertStatus(200);
    expect($step1->json('data.status_publikasi'))->toBe('menunggu_persetujuan');

    // Kepsek SMA menyetujui -> lengkap, langsung dipublikasikan karena auto_publish = true
    Sanctum::actingAs($kepsekSma);
    $step2 = $this->putJson("/api/publikasi/{$pubId}/setujui", ['catatan' => 'ACC SMA'])->assertStatus(200);
    expect($step2->json('data.status_publikasi'))->toBe('dipublikasikan');
});

test('publikasi boarding smp hanya disetujui kepsek smp, boarding sma hanya kepsek sma, dan lintas unit yayasan wajib semua kepsek terkait', function () {
    $humasBoarding = User::factory()->create(['unit_id' => 6, 'role' => 'humas_unit', 'wajib_ganti_password' => false, 'akses_aktif' => true]);
    $humasBoarding->assignRole('humas_unit');

    $humasYayasan = User::factory()->create(['unit_id' => null, 'role' => 'humas_yayasan', 'wajib_ganti_password' => false, 'akses_aktif' => true]);
    $humasYayasan->assignRole('humas_yayasan');

    $kepsekSd = User::factory()->create(['unit_id' => 3, 'role' => 'kepala_sekolah', 'wajib_ganti_password' => false, 'akses_aktif' => true]);
    $kepsekSd->assignRole('kepala_sekolah');

    $kepsekSmp = User::factory()->create(['unit_id' => 4, 'role' => 'kepala_sekolah', 'wajib_ganti_password' => false, 'akses_aktif' => true]);
    $kepsekSmp->assignRole('kepala_sekolah');

    $kepsekSma = User::factory()->create(['unit_id' => 5, 'role' => 'kepala_sekolah', 'wajib_ganti_password' => false, 'akses_aktif' => true]);
    $kepsekSma->assignRole('kepala_sekolah');

    $ketuaYayasan = User::factory()->create(['unit_id' => null, 'role' => 'ketua_yayasan', 'wajib_ganti_password' => false, 'akses_aktif' => true]);
    $ketuaYayasan->assignRole('ketua_yayasan');

    // A. Humas Boarding ajukan Boarding SMP -> hanya Kepsek SMP yang bisa ACC (Kepsek SMA -> 403)
    Sanctum::actingAs($humasBoarding);
    $pubSmp = $this->postJson('/api/publikasi', [
        'judul_publikasi'  => 'Kajian Boarding SMP',
        'isi_publikasi'    => 'Kajian khusus santri SMP.',
        'jenis_publikasi'  => 'Kegiatan',
        'cakupan_boarding' => 'smp',
    ])->assertStatus(201)->json('data.id');
    $this->postJson("/api/publikasi/{$pubSmp}/submit")->assertStatus(200);

    Sanctum::actingAs($kepsekSma);
    $this->putJson("/api/publikasi/{$pubSmp}/setujui")->assertStatus(403);

    Sanctum::actingAs($kepsekSmp);
    $this->putJson("/api/publikasi/{$pubSmp}/setujui")
        ->assertStatus(200)
        ->assertJsonPath('data.status_publikasi', 'disetujui');

    // B. Humas Yayasan ajukan Boarding SMA -> hanya Kepsek SMA yang bisa ACC (Kepsek SMP -> 403)
    Sanctum::actingAs($humasYayasan);
    $pubSma = $this->postJson('/api/publikasi', [
        'judul_publikasi'  => 'Olimpiade Boarding SMA',
        'isi_publikasi'    => 'Persiapan OSN santri SMA.',
        'jenis_publikasi'  => 'Prestasi',
        'cakupan_unit_id'  => 6,
        'cakupan_boarding' => 'sma',
    ])->assertStatus(201)->json('data.id');
    $this->postJson("/api/publikasi/{$pubSma}/submit")->assertStatus(200);

    Sanctum::actingAs($kepsekSmp);
    $this->putJson("/api/publikasi/{$pubSma}/setujui")->assertStatus(403);

    Sanctum::actingAs($kepsekSma);
    $this->putJson("/api/publikasi/{$pubSma}/setujui")
        ->assertStatus(200)
        ->assertJsonPath('data.status_publikasi', 'disetujui');

    // C. Humas Yayasan ajukan lintas unit SD & SMP -> wajib Kepsek SD dan Kepsek SMP
    Sanctum::actingAs($humasYayasan);
    $pubLintas = $this->postJson('/api/publikasi', [
        'judul_publikasi'  => 'Lomba Lintas Unit SD-SMP',
        'isi_publikasi'    => 'Kolaborasi SD dan SMP.',
        'jenis_publikasi'  => 'Kegiatan',
        'cakupan_unit_ids' => [3, 4],
    ])->assertStatus(201)->json('data.id');
    $this->postJson("/api/publikasi/{$pubLintas}/submit")->assertStatus(200);

    Sanctum::actingAs($kepsekSma);
    $this->putJson("/api/publikasi/{$pubLintas}/setujui")->assertStatus(403);

    Sanctum::actingAs($kepsekSd);
    $this->putJson("/api/publikasi/{$pubLintas}/setujui")
        ->assertStatus(200)
        ->assertJsonPath('data.status_publikasi', 'menunggu_persetujuan');

    Sanctum::actingAs($kepsekSmp);
    $this->putJson("/api/publikasi/{$pubLintas}/setujui")
        ->assertStatus(200)
        ->assertJsonPath('data.status_publikasi', 'disetujui');

    // D. Humas Yayasan ajukan Seluruh Yayasan -> disetujui Ketua Yayasan
    Sanctum::actingAs($humasYayasan);
    $pubYys = $this->postJson('/api/publikasi', [
        'judul_publikasi' => 'Pengumuman Resmi Yayasan',
        'isi_publikasi'   => 'Libur awal tahun ajaran.',
        'jenis_publikasi' => 'Pengumuman',
    ])->assertStatus(201)->json('data.id');
    $this->postJson("/api/publikasi/{$pubYys}/submit")->assertStatus(200);

    Sanctum::actingAs($kepsekSd);
    $this->putJson("/api/publikasi/{$pubYys}/setujui")->assertStatus(403);

    Sanctum::actingAs($ketuaYayasan);
    $this->putJson("/api/publikasi/{$pubYys}/setujui")
        ->assertStatus(200)
        ->assertJsonPath('data.status_publikasi', 'disetujui');
});
