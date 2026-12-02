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

function makeExtUser(string $role, ?int $unitId = null): User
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

test('kalender agenda mengembalikan kegiatan terjadwal sesuai scope unit', function () {
    $humas1 = makeExtUser('humas_unit', 1);
    $humas2 = makeExtUser('humas_unit', 2);

    PerencanaanKegiatan::create([
        'nama_kegiatan'     => 'Open House SMP',
        'lingkup'           => 'unit',
        'unit_pengaju_id'   => 1,
        'unit_terlibat_ids' => [1],
        'tanggal_mulai'     => '2026-11-20',
        'pengaju_user_id'   => $humas1->id,
        'status'            => 'disetujui',
    ]);

    PerencanaanKegiatan::create([
        'nama_kegiatan'     => 'Pentas SMA',
        'lingkup'           => 'unit',
        'unit_pengaju_id'   => 2,
        'unit_terlibat_ids' => [2],
        'tanggal_mulai'     => '2026-11-20',
        'pengaju_user_id'   => $humas2->id,
        'status'            => 'disetujui',
    ]);

    Sanctum::actingAs($humas1);
    $res = $this->getJson('/api/kalender?bulan=11&tahun=2026')->assertStatus(200);
    expect(collect($res->json('data'))->pluck('nama_kegiatan'))
        ->toContain('Open House SMP')
        ->not->toContain('Pentas SMA');
});

test('prospek ppdb terisolasi per unit dan bisa naik tahap pipeline', function () {
    $humas1 = makeExtUser('humas_unit', 1);
    $humas2 = makeExtUser('humas_unit', 2);

    Sanctum::actingAs($humas1);
    $create = $this->postJson('/api/prospek', [
        'nama_calon'   => 'Rafi Pratama',
        'asal_sekolah' => 'SDN 01',
        'kontak'       => '08123456789',
    ])->assertStatus(201);

    $id = $create->json('data.id');

    $this->putJson("/api/prospek/{$id}/tahap", ['tahap' => 'konsultasi'])
        ->assertStatus(200)
        ->assertJsonPath('data.tahap', 'konsultasi');

    // Unit 2 tidak boleh mengubah tahap prospek Unit 1 -> 403
    Sanctum::actingAs($humas2);
    $this->putJson("/api/prospek/{$id}/tahap", ['tahap' => 'mendaftar'])
        ->assertStatus(403);
});

test('faq live chat yayasan terlihat oleh unit dan faq unit terisolasi', function () {
    $yayasan = makeExtUser('humas_yayasan');
    $humas1  = makeExtUser('humas_unit', 1);
    $humas2  = makeExtUser('humas_unit', 2);

    Sanctum::actingAs($yayasan);
    $this->postJson('/api/faq', [
        'kategori'   => 'Umum',
        'pertanyaan' => 'Alamat Yayasan',
        'jawaban'    => 'Jl. Putra Harapan No. 1',
    ])->assertStatus(201);

    Sanctum::actingAs($humas1);
    $this->postJson('/api/faq', [
        'kategori'   => 'PPDB SMP',
        'pertanyaan' => 'Biaya SMP',
        'jawaban'    => 'Info biaya SMP tersedia di TU.',
    ])->assertStatus(201);

    Sanctum::actingAs($humas2);
    $faqs = collect($this->getJson('/api/faq')->assertStatus(200)->json('data'))->pluck('pertanyaan');
    expect($faqs)->toContain('Alamat Yayasan')->not->toContain('Biaya SMP');
});

test('mitra eksternal dan kanal tayang publikasi tersimpan dengan benar', function () {
    $humas1 = makeExtUser('humas_unit', 1);

    Sanctum::actingAs($humas1);
    $this->postJson('/api/mitra', [
        'nama_mitra'    => 'Radar Pendidikan',
        'kategori'      => 'Media / Pers',
        'kontak_person' => 'Pak Joko',
    ])->assertStatus(201);

    $pub = Publikasi::create([
        'judul_publikasi'  => 'Juara Olimpiade',
        'isi_publikasi'    => 'Detail berita',
        'jenis_publikasi'  => 'Berita',
        'unit_pengaju_id'  => 1,
        'cakupan_unit_id'  => 1,
        'pengaju_user_id'  => $humas1->id,
        'status_publikasi' => 'disetujui',
    ]);

    $res = $this->putJson("/api/publikasi/{$pub->id}/publish", [
        'kanal_tayang'       => ['Website Yayasan', 'Instagram'],
        'tautan_dokumentasi' => 'https://putraharapan.my.id/berita/olimpiade',
    ])->assertStatus(200);

    expect($res->json('data.kanal_tayang'))->toBe(['Website Yayasan', 'Instagram']);
});

test('masukan prioritas tinggi lebih dari 24 jam menandai is_sla_overdue', function () {
    $humas1 = makeExtUser('humas_unit', 1);
    $interaksi = Interaksi::create([
        'unit_id'           => 1,
        'master_user_id'    => $humas1->id,
        'tanggal_interaksi' => now()->subDays(2),
        'jenis_interaksi'   => 'Keluhan',
        'topik_interaksi'   => 'Atap Bocor',
        'sumber_interaksi'  => 'Tatap Muka',
    ]);

    $masukan = Masukan::create([
        'interaksi_id'   => $interaksi->id,
        'jenis_masukan'  => 'Keluhan',
        'judul_masukan'  => 'Atap Kelas Bocor',
        'isi_masukan'    => 'Perlu perbaikan segera',
        'sumber_masukan' => 'Tatap Muka',
        'prioritas'      => 'mendesak',
        'status_masukan' => 'baru',
    ]);
    $masukan->created_at = now()->subHours(30);
    $masukan->save();

    expect($masukan->fresh()->is_sla_overdue)->toBeTrue();
});

test('penjadwalan dan realisasi relasi stakeholder (donatur & follow-up ppdb) terintegrasi ke interaksi dan kalender', function () {
    $humas1 = makeExtUser('humas_unit', 1);
    $humas2 = makeExtUser('humas_unit', 2);

    Sanctum::actingAs($humas1);

    // 1. Prospek PPDB + Jadwal Follow-Up & Realisasi
    $prospek = $this->postJson('/api/prospek', [
        'nama_calon'       => 'Bagus Santoso',
        'asal_sekolah'     => 'SDN 2',
        'kontak'           => '081299988877',
        'jadwal_follow_up' => now()->format('Y-m-d 10:00:00'),
    ])->assertStatus(201);
    $prospekId = $prospek->json('data.id');
    expect($prospek->json('data.status_follow_up'))->toBe('terjadwal');

    $this->putJson("/api/prospek/{$prospekId}/follow-up", [
        'status_follow_up'    => 'terealisasi',
        'realisasi_follow_up' => 'Calon wali murid hadir observasi dan menyetujui pendaftaran.',
    ])->assertStatus(200)
        ->assertJsonPath('data.status_follow_up', 'terealisasi');

    // 2. Agenda Relasi Donatur + Realisasi -> otomatis membuat Interaksi
    $agenda = $this->postJson('/api/relasi-agenda', [
        'tipe_stakeholder'  => 'donatur',
        'nama_stakeholder'  => 'PT Mitra Peduli Bangsa',
        'kontak'            => '081122334455',
        'judul_agenda'      => 'Presentasi Program Beasiswa',
        'tujuan'            => 'Pengajuan dukungan beasiswa siswa',
        'tanggal_jadwal'    => now()->format('Y-m-d 14:00:00'),
        'lokasi_atau_kanal' => 'Kantor Donatur',
    ])->assertStatus(201);
    $agendaId = $agenda->json('data.id');

    $real = $this->putJson("/api/relasi-agenda/{$agendaId}/realisasi", [
        'hasil_realisasi'       => 'Donatur menyetujui dukungan dana beasiswa 10 siswa.',
        'nilai_dukungan'        => 12000000,
        'rencana_tindak_lanjut' => 'Kirimkan berkas perjanjian kerja sama minggu depan.',
    ])->assertStatus(200);

    expect($real->json('data.status'))->toBe('terealisasi');
    expect($real->json('data.interaksi_id'))->not->toBeNull();
    expect(Interaksi::where('id', $real->json('data.interaksi_id'))->value('status'))->toBe('perlu_tindak_lanjut');

    // 3. Kalender Agenda menampilkan kedua jadwal tersebut
    $cal = $this->getJson('/api/kalender?bulan=' . now()->month . '&tahun=' . now()->year)->assertStatus(200);
    expect(collect($cal->json('relasi_jadwal'))->pluck('nama_stakeholder'))
        ->toContain('PT Mitra Peduli Bangsa')
        ->toContain('Bagus Santoso');

    // 4. Unit 2 dilarang mengakses/mengubah agenda relasi Unit 1 (Anti-IDOR)
    Sanctum::actingAs($humas2);
    $this->putJson("/api/relasi-agenda/{$agendaId}/realisasi", [
        'hasil_realisasi' => 'Coba ubah lintas unit',
    ])->assertStatus(403);
});
