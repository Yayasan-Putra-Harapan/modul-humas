<?php

use App\Models\ChatSession;
use App\Models\Interaksi;
use App\Models\Masukan;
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

function createChatTestUser(string $role, ?int $unitId = null): User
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

// ─────────────────────────────────────────────────────────────
// BAGIAN 1: PENERUSAN TIKET MODUL WALI MURID
// ─────────────────────────────────────────────────────────────

test('tiket dari modul wali murid ditolak jika token integrasi salah', function () {
    $this->postJson('/api/integrasi/wali-murid/tiket', [
        'tiket_wali_murid_id' => 'TKT-001',
        'nama_pengirim'       => 'Bapak Ahmad',
        'judul_masukan'       => 'Jadwal Ekskul',
        'isi_masukan'         => 'Mohon info jadwal ekskul basket.',
    ], ['X-Integration-Token' => 'token-salah'])->assertStatus(401);
});

test('tiket dari modul wali murid otomatis menjadi interaksi dan masukan serta idempoten', function () {
    $token = config('services.wali_murid.token');

    $payload = [
        'tiket_wali_murid_id' => 'TKT-WM-2026-001',
        'unit_id'             => 1,
        'nama_pengirim'       => 'Ibu Sari',
        'kontak_pengirim'     => '081234567890',
        'jenis_masukan'       => 'Pertanyaan',
        'judul_masukan'       => 'Jadwal Pembagian Rapor',
        'isi_masukan'         => 'Kapan pembagian rapor semester ganjil SMP?',
        'prioritas'           => 'normal',
    ];

    // Kirim pertama -> 201 Created
    $res1 = $this->postJson('/api/integrasi/wali-murid/tiket', $payload, [
        'X-Integration-Token' => $token,
    ]);
    $res1->assertStatus(201);

    expect(Masukan::where('tiket_wali_murid_id', 'TKT-WM-2026-001')->count())->toBe(1);

    // Kirim ulang tiket sama -> 200 Idempoten (tidak duplikat)
    $res2 = $this->postJson('/api/integrasi/wali-murid/tiket', $payload, [
        'X-Integration-Token' => $token,
    ]);
    $res2->assertStatus(200);
    expect(Masukan::where('tiket_wali_murid_id', 'TKT-WM-2026-001')->count())->toBe(1);

    // Cek status tiket dari endpoint integrasi
    $statusRes = $this->getJson('/api/integrasi/wali-murid/tiket/TKT-WM-2026-001/status', [
        'X-Integration-Token' => $token,
    ]);
    $statusRes->assertStatus(200)
        ->assertJsonPath('data.status_masukan', 'baru')
        ->assertJsonPath('data.tiket_wali_murid_id', 'TKT-WM-2026-001');
});

test('tiket wali murid unit 1 hanya muncul pada masukan humas_unit 1', function () {
    $token = config('services.wali_murid.token');
    $humas1 = createChatTestUser('humas_unit', 1);
    $humas2 = createChatTestUser('humas_unit', 2);

    $this->postJson('/api/integrasi/wali-murid/tiket', [
        'tiket_wali_murid_id' => 'TKT-UNIT-1',
        'unit_id'             => 1,
        'nama_pengirim'       => 'Wali Murid SMP',
        'judul_masukan'       => 'Info Seragam SMP',
        'isi_masukan'         => 'Detail seragam olahraga.',
    ], ['X-Integration-Token' => $token])->assertStatus(201);

    Sanctum::actingAs($humas1);
    $list1 = $this->getJson('/api/masukan')->assertStatus(200)->json('data.data');
    expect(collect($list1)->pluck('tiket_wali_murid_id'))->toContain('TKT-UNIT-1');

    Sanctum::actingAs($humas2);
    $list2 = $this->getJson('/api/masukan')->assertStatus(200)->json('data.data');
    expect(collect($list2)->pluck('tiket_wali_murid_id'))->not->toContain('TKT-UNIT-1');
});

// ─────────────────────────────────────────────────────────────
// BAGIAN 2: LIVE CHAT & HAK AKSES
// ─────────────────────────────────────────────────────────────

test('pesan chat masuk dari wali murid membuat sesi baru dan bisa dibalas humas unit terkait', function () {
    $token = config('services.wali_murid.token');
    $humas1 = createChatTestUser('humas_unit', 1);
    $humas2 = createChatTestUser('humas_unit', 2);

    $inbound = $this->postJson('/api/integrasi/wali-murid/chat', [
        'unit_id'       => 1,
        'nama_pengirim' => 'Bapak Hendra',
        'topik'         => 'Biaya SPP SMP',
        'pesan'         => 'Halo admin, saya ingin menanyakan rincian SPP bulan ini.',
    ], ['X-Integration-Token' => $token]);

    $inbound->assertStatus(201);
    $sessionId = $inbound->json('data.session.id');
    $kodeSesi  = $inbound->json('data.session.kode_sesi');

    // Otomatis tercatat ke tabel Interaksi
    $session = ChatSession::find($sessionId);
    expect($session->interaksi_id)->not->toBeNull();
    expect(Interaksi::find($session->interaksi_id)->sumber_interaksi)->toBe('Modul Wali Murid');

    // Humas Unit 2 mencoba melihat chat Unit 1 -> 403
    Sanctum::actingAs($humas2);
    $this->getJson("/api/chat/{$sessionId}")->assertStatus(403);

    // Humas Unit 1 membuka & membalas chat -> 200 & 201
    Sanctum::actingAs($humas1);
    $this->getJson("/api/chat/{$sessionId}")->assertStatus(200);
    $this->postJson("/api/chat/{$sessionId}/pesan", [
        'pesan' => 'Baik Bapak Hendra, berikut rincian SPP bulan ini...',
    ])->assertStatus(201);

    $session->refresh();
    expect($session->status)->toBe('berlangsung');
    expect($session->messages()->count())->toBe(2);
    expect(Interaksi::find($session->interaksi_id)->deskripsi)
        ->toContain('Baik Bapak Hendra, berikut rincian SPP bulan ini...');

    // Modul Wali Murid menarik riwayat chat via API
    $pullRes = $this->getJson("/api/integrasi/wali-murid/chat/{$kodeSesi}", [
        'X-Integration-Token' => $token,
    ]);
    $pullRes->assertStatus(200)
        ->assertJsonPath('data.status', 'berlangsung')
        ->assertJsonCount(2, 'data.messages');
});

test('pimpinan (kepala_sekolah & ketua_yayasan) tidak memiliki akses fitur live chat', function () {
    $kepsek = createChatTestUser('kepala_sekolah', 1);
    $ketua  = createChatTestUser('ketua_yayasan');

    Sanctum::actingAs($kepsek);
    $this->getJson('/api/chat')->assertStatus(403);

    Sanctum::actingAs($ketua);
    $this->getJson('/api/chat')->assertStatus(403);
});

test('humas_yayasan dapat menugaskan dan mengambil alih percakapan, sedangkan humas_unit dilarang', function () {
    $humasYayasan = createChatTestUser('humas_yayasan');
    $humasUnit1   = createChatTestUser('humas_unit', 1);

    $session = ChatSession::create([
        'kode_sesi'     => 'CHAT-TEST-01',
        'unit_id'       => 1,
        'nama_pengirim' => 'Ibu Dewi',
        'tipe_pengirim' => 'wali_murid',
        'topik'         => 'Konsultasi Beasiswa',
        'status'        => 'terbuka',
        'last_message_at' => now(),
    ]);

    // Humas Unit tidak boleh assign atau take-over
    Sanctum::actingAs($humasUnit1);
    $this->putJson("/api/chat/{$session->id}/assign", ['assigned_user_id' => $humasUnit1->id])->assertStatus(403);
    $this->putJson("/api/chat/{$session->id}/take-over")->assertStatus(403);

    // Humas Yayasan bisa assign ke Humas Unit 1
    Sanctum::actingAs($humasYayasan);
    $this->putJson("/api/chat/{$session->id}/assign", ['assigned_user_id' => $humasUnit1->id])
        ->assertStatus(200);
    expect($session->fresh()->assigned_user_id)->toBe($humasUnit1->id);

    // Humas Yayasan bisa mengambil alih percakapan
    $this->putJson("/api/chat/{$session->id}/take-over")->assertStatus(200);
    expect($session->fresh()->assigned_user_id)->toBe($humasYayasan->id);
});
