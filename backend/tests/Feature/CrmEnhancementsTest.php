<?php

use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\Interaksi;
use App\Models\Masukan;
use App\Models\Notifikasi;
use App\Models\Publikasi;
use App\Models\Survei;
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

function makeCrmUser(string $role, ?int $unitId = null): User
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

// 1. Survei & Evaluasi
test('survei dibuat humas unit, diisi responden, dan hasilnya terbatas per unit', function () {
    $humas1  = makeCrmUser('humas_unit', 1);
    $humas2  = makeCrmUser('humas_unit', 2);
    $kepsek1 = makeCrmUser('kepala_sekolah', 1);

    Sanctum::actingAs($humas1);
    $createRes = $this->postJson('/api/survei', [
        'judul'      => 'Survei Kepuasan Orang Tua SMP',
        'pertanyaan' => [
            ['id' => 'q1', 'teks' => 'Pelayanan informasi sekolah', 'tipe' => 'rating'],
            ['id' => 'q2', 'teks' => 'Saran perbaikan', 'tipe' => 'teks'],
        ],
    ]);
    $createRes->assertStatus(201);
    $surveiId = $createRes->json('data.id');

    // Submit 2 respon
    $this->postJson("/api/survei/{$surveiId}/respon", [
        'nama_responden' => 'Ibu Ani',
        'jawaban'        => ['q1' => 5, 'q2' => 'Sangat baik'],
    ])->assertStatus(201);

    $this->postJson("/api/survei/{$surveiId}/respon", [
        'nama_responden' => 'Bapak Budi',
        'jawaban'        => ['q1' => 3, 'q2' => 'Cukup'],
    ])->assertStatus(201);

    // Kepala Sekolah unit 1 bisa melihat hasil & rata-rata skor = 4
    Sanctum::actingAs($kepsek1);
    $this->getJson("/api/survei/{$surveiId}/hasil")
        ->assertStatus(200)
        ->assertJsonPath('data.total_respon', 2)
        ->assertJsonPath('data.rata_rata_skor', 4);

    // Kepala Sekolah tidak bisa membuat survei baru (403)
    $this->postJson('/api/survei', [
        'judul'      => 'Survei Ilegal',
        'pertanyaan' => [['id' => 'q1', 'teks' => 'Tes', 'tipe' => 'rating']],
    ])->assertStatus(403);

    // Humas unit 2 tidak bisa melihat hasil survei unit 1 (403 Anti-IDOR)
    Sanctum::actingAs($humas2);
    $this->getJson("/api/survei/{$surveiId}/hasil")->assertStatus(403);
});

// 2. Notifikasi In-App otomatis saat submit publikasi
test('submit publikasi unit mengirim notifikasi ke kepala sekolah unit terkait dan bisa ditandai dibaca', function () {
    $humas1  = makeCrmUser('humas_unit', 1);
    $kepsek1 = makeCrmUser('kepala_sekolah', 1);

    $pub = Publikasi::create([
        'judul_publikasi'  => 'Penerimaan Siswa Baru SMP',
        'isi_publikasi'    => 'Detail PPDB',
        'jenis_publikasi'  => 'Pengumuman',
        'unit_pengaju_id'  => 1,
        'cakupan_unit_id'  => 1,
        'pengaju_user_id'  => $humas1->id,
        'status_publikasi' => 'draft',
    ]);

    Sanctum::actingAs($humas1);
    $this->postJson("/api/publikasi/{$pub->id}/submit")->assertStatus(200);

    Sanctum::actingAs($kepsek1);
    $notifRes = $this->getJson('/api/notifikasi')->assertStatus(200);
    expect($notifRes->json('unread_count'))->toBe(1);

    $this->putJson('/api/notifikasi/baca-semua')->assertStatus(200);
    expect($this->getJson('/api/notifikasi')->json('unread_count'))->toBe(0);
});

// 3. Konversi Live Chat menjadi Masukan
test('humas unit dapat mengonversi sesi live chat menjadi masukan baru', function () {
    $humas1  = makeCrmUser('humas_unit', 1);
    $kepsek1 = makeCrmUser('kepala_sekolah', 1);

    $session = ChatSession::create([
        'kode_sesi'       => 'CHAT-CONV-01',
        'unit_id'         => 1,
        'nama_pengirim'   => 'Ibu Rina',
        'tipe_pengirim'   => 'wali_murid',
        'topik'           => 'Keterlambatan Info Jadwal',
        'status'          => 'berlangsung',
        'last_message_at' => now(),
    ]);

    ChatMessage::create([
        'chat_session_id' => $session->id,
        'sender_type'     => 'stakeholder',
        'sender_name'     => 'Ibu Rina',
        'pesan'           => 'Mohon info jadwal ujian dipercepat.',
    ]);

    // Kepala sekolah tidak punya interaksi.create -> 403
    Sanctum::actingAs($kepsek1);
    $this->postJson("/api/chat/{$session->id}/konversi", ['target' => 'masukan'])
        ->assertStatus(403);

    // Humas unit 1 mengonversi chat ke masukan -> 201
    Sanctum::actingAs($humas1);
    $res = $this->postJson("/api/chat/{$session->id}/konversi", [
        'target'    => 'masukan',
        'prioritas' => 'tinggi',
    ])->assertStatus(201);

    expect(Interaksi::where('jenis_interaksi', 'Live Chat')->count())->toBe(1);
    expect(Masukan::where('sumber_masukan', 'Live Chat')->count())->toBe(1);
    expect($res->json('data.masukan.prioritas'))->toBe('tinggi');
});

// 4. Laporan Ringkasan & Ekspor CSV
test('laporan ringkasan terfilter scope dan ekspor csv dibatasi oleh permission laporan.export', function () {
    $humas1  = makeCrmUser('humas_unit', 1);
    $kepsek1 = makeCrmUser('kepala_sekolah', 1);

    Interaksi::create([
        'unit_id'           => 1,
        'master_user_id'    => $humas1->id,
        'tanggal_interaksi' => now(),
        'jenis_interaksi'   => 'Pertemuan',
        'topik_interaksi'   => 'Laporan Test',
        'sumber_interaksi'  => 'Tatap Muka',
    ]);

    Sanctum::actingAs($humas1);
    $this->getJson('/api/laporan/ringkasan')
        ->assertStatus(200)
        ->assertJsonPath('data.interaksi', 1);

    $exportRes = $this->get('/api/laporan/export?kategori=interaksi');
    $exportRes->assertStatus(200);
    expect($exportRes->headers->get('content-type'))->toContain('text/csv');

    // Kepala sekolah boleh melihat ringkasan, tetapi dilarang ekspor (403)
    Sanctum::actingAs($kepsek1);
    $this->getJson('/api/laporan/ringkasan')->assertStatus(200);
    $this->getJson('/api/laporan/export?kategori=interaksi')->assertStatus(403);
});
