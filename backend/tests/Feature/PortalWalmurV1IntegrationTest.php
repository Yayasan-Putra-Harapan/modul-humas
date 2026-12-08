<?php

use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\Interaksi;
use App\Models\Masukan;
use App\Models\Notifikasi;
use App\Models\User;
use App\Services\WaliMuridWebhookService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    (new RoleSeeder())->run();
    (new PermissionSeeder())->run();
    (new RolePermissionSeeder())->run();
    app()[PermissionRegistrar::class]->forgetCachedPermissions();

    config()->set('services.wali_murid.token', 'portal-walmur-test-bearer-token');
    config()->set('services.wali_murid.webhook_url', 'http://app_wali_murid/webhook/humas');
    config()->set('services.wali_murid.webhook_secret', str_repeat('a', 32));
});

function createPortalWalmurActor(string $role, ?int $unitId = null): User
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

test('endpoint v1 status menolak token salah dan menerima bearer token valid', function () {
    $this->getJson('/api/v1/status')
        ->assertStatus(401);

    $this->withToken('token-ngawur')
        ->getJson('/api/v1/status')
        ->assertStatus(401);

    $this->withToken('portal-walmur-test-bearer-token')
        ->getJson('/api/v1/status')
        ->assertOk()
        ->assertExactJson([
            'status'  => 'ok',
            'layanan' => 'humas',
        ]);
});

test('post v1 tiket membuat sesi live chat, interaksi, masukan, notifikasi dan idempoten', function () {
    $humas = createPortalWalmurActor('humas_yayasan');
    $clientMsgId = (string) Str::uuid();
    $waliRef     = (string) Str::uuid();
    $anakRef     = (string) Str::uuid();

    $payload = [
        'client_msg_id' => $clientMsgId,
        'kategori'      => 'administrasi',
        'judul'         => 'Konfirmasi Jadwal Daftar Ulang',
        'isi'           => 'Assalamualaikum, mohon info jam layanan daftar ulang hari Sabtu.',
        'wali_ref'      => $waliRef,
        'anak_ref'      => $anakRef,
        'lampiran'      => [
            [
                'nama'   => 'bukti.pdf',
                'mime'   => 'application/pdf',
                'ukuran' => 12450,
            ],
        ],
    ];

    $first = $this->withToken('portal-walmur-test-bearer-token')
        ->postJson('/api/v1/tiket', $payload);

    $first->assertStatus(201)
        ->assertJsonStructure(['ticket_id', 'msg_id']);

    $ticketId = $first->json('ticket_id');
    $msgId    = $first->json('msg_id');

    expect($ticketId)->toStartWith('PWM-');
    expect(strlen($ticketId))->toBeLessThanOrEqual(64);
    expect(strlen($msgId))->toBeLessThanOrEqual(64);

    // Pastikan tersimpan di ChatSession, ChatMessage, Interaksi, Masukan, Notifikasi
    $session = ChatSession::where('kode_sesi', $ticketId)->first();
    expect($session)->not->toBeNull();
    expect($session->external_wali_ref)->toBe($waliRef);
    expect($session->external_anak_ref)->toBe($anakRef);
    expect($session->kategori)->toBe('administrasi');
    expect($session->status)->toBe('terbuka');
    expect($session->interaksi_id)->not->toBeNull();

    $message = ChatMessage::where('client_msg_id', $clientMsgId)->first();
    expect($message)->not->toBeNull();
    expect($message->external_msg_id)->toBe($msgId);
    expect($message->sender_type)->toBe('stakeholder');
    expect($message->lampiran)->toHaveCount(1);

    expect(Masukan::where('tiket_wali_murid_id', $ticketId)->exists())->toBeTrue();
    expect(Interaksi::where('id', $session->interaksi_id)->exists())->toBeTrue();
    expect(Notifikasi::where('user_id', $humas->id)->exists())->toBeTrue();

    // Uji idempotensi dengan client_msg_id sama
    $retry = $this->withToken('portal-walmur-test-bearer-token')
        ->postJson('/api/v1/tiket', $payload);

    $retry->assertStatus(200)
        ->assertExactJson([
            'ticket_id' => $ticketId,
            'msg_id'    => $msgId,
        ]);

    expect(ChatSession::where('kode_sesi', $ticketId)->count())->toBe(1);
    expect(ChatMessage::where('client_msg_id', $clientMsgId)->count())->toBe(1);
});

test('balasan pesan portal wali murid idempoten dan membuka kembali sesi selesai', function () {
    createPortalWalmurActor('humas_yayasan');

    $awal = $this->withToken('portal-walmur-test-bearer-token')
        ->postJson('/api/v1/tiket', [
            'client_msg_id' => (string) Str::uuid(),
            'kategori'      => 'keluhan',
            'judul'         => 'Kendala Kartu Akses',
            'isi'           => 'Kartu akses gerbang tidak terbaca.',
            'wali_ref'      => (string) Str::uuid(),
        ])
        ->assertStatus(201);

    $ticketId = $awal->json('ticket_id');

    // Simulasikan sesi sempat ditutup
    ChatSession::where('kode_sesi', $ticketId)->update(['status' => 'selesai']);
    Masukan::where('tiket_wali_murid_id', $ticketId)->update(['status_masukan' => 'selesai']);

    $msg2Uuid = (string) Str::uuid();
    $balasan = $this->withToken('portal-walmur-test-bearer-token')
        ->postJson("/api/v1/tiket/{$ticketId}/pesan", [
            'client_msg_id' => $msg2Uuid,
            'isi'           => 'Sudah saya coba lagi hari ini, masih error.',
        ]);

    $balasan->assertStatus(201)->assertJsonStructure(['msg_id']);

    expect(ChatSession::where('kode_sesi', $ticketId)->value('status'))->toBe('terbuka');
    expect(Masukan::where('tiket_wali_murid_id', $ticketId)->value('status_masukan'))->toBe('diproses');

    // Ulangi client_msg_id yang sama -> harus idempoten (200)
    $this->withToken('portal-walmur-test-bearer-token')
        ->postJson("/api/v1/tiket/{$ticketId}/pesan", [
            'client_msg_id' => $msg2Uuid,
            'isi'           => 'Sudah saya coba lagi hari ini, masih error.',
        ])
        ->assertStatus(200)
        ->assertExactJson(['msg_id' => $balasan->json('msg_id')]);
});

test('balasan dan penutupan chat oleh humas mengirim webhook hmac-sha256 dan sinkron get v1 tiket', function () {
    Http::fake([
        'http://app_wali_murid/webhook/humas' => Http::response(['status' => 'ok'], 200),
    ]);

    $humas = createPortalWalmurActor('humas_yayasan');

    $tiket = $this->withToken('portal-walmur-test-bearer-token')
        ->postJson('/api/v1/tiket', [
            'client_msg_id' => (string) Str::uuid(),
            'kategori'      => 'akademik',
            'judul'         => 'Jadwal Pembagian Rapor',
            'isi'           => 'Kapan pembagian rapor semester ganjil?',
            'wali_ref'      => (string) Str::uuid(),
        ])
        ->assertStatus(201);

    $ticketId = $tiket->json('ticket_id');
    $session  = ChatSession::where('kode_sesi', $ticketId)->firstOrFail();

    Sanctum::actingAs($humas);

    // Humas membalas via /api/chat/{id}/pesan
    $this->postJson("/api/chat/{$session->id}/pesan", [
        'pesan' => 'Waalaikumsalam, pembagian rapor dilaksanakan Sabtu pukul 08.00 WIB.',
    ])->assertStatus(201);

    // Humas menutup chat via PUT /api/chat/{id}/tutup (membuat pesan 'sistem' internal + webhook selesai)
    $this->putJson("/api/chat/{$session->id}/tutup")
        ->assertOk();

    // Verifikasi 2 webhook HMAC-SHA256 terkirim sesuai spesifikasi WebhookHumasController portal-walmur
    $secret = (string) config('services.wali_murid.webhook_secret');
    $recorded = [];

    Http::assertSentCount(2);
    Http::assertSent(function (HttpClientRequest $req) use ($secret, &$recorded) {
        $ts  = $req->header('X-Humas-Timestamp')[0] ?? '';
        $sig = $req->header('X-Humas-Signature')[0] ?? '';
        $raw = $req->body();

        $expected = hash_hmac('sha256', $ts . '.' . $raw, $secret);
        expect(hash_equals($expected, $sig))->toBeTrue();

        $recorded[] = json_decode($raw, true);

        return $req->url() === 'http://app_wali_murid/webhook/humas';
    });

    expect($recorded[0]['humas_ticket_id'])->toBe($ticketId);
    expect($recorded[0]['status'])->toBe('diproses');
    expect($recorded[0]['isi'])->toContain('Sabtu pukul 08.00 WIB');

    expect($recorded[1]['humas_ticket_id'])->toBe($ticketId);
    expect($recorded[1]['status'])->toBe('selesai');

    // Verifikasi GET /api/v1/tiket/{ticketId} sesuai skema HumasClient (hanya dari: wali | humas)
    $sync = $this->withToken('portal-walmur-test-bearer-token')
        ->getJson("/api/v1/tiket/{$ticketId}")
        ->assertOk();

    expect($sync->json('ticket_id'))->toBe($ticketId);
    expect($sync->json('status'))->toBe('selesai');
    expect($sync->json('pesan'))->toHaveCount(2);
    expect($sync->json('pesan.0.dari'))->toBe('wali');
    expect($sync->json('pesan.1.dari'))->toBe('humas');
});

test('arahan pimpinan pada masukan portal wali murid otomatis diteruskan ke live chat dan webhook', function () {
    Http::fake([
        'http://app_wali_murid/webhook/humas' => Http::response(['status' => 'ok'], 200),
    ]);

    $ketuaYayasan = createPortalWalmurActor('ketua_yayasan');

    $tiket = $this->withToken('portal-walmur-test-bearer-token')
        ->postJson('/api/v1/tiket', [
            'client_msg_id' => (string) Str::uuid(),
            'kategori'      => 'fasilitas',
            'judul'         => 'Perbaikan AC Kelas',
            'isi'           => 'AC di ruang kelas 5B kurang dingin.',
            'wali_ref'      => (string) Str::uuid(),
        ])
        ->assertStatus(201);

    $ticketId = $tiket->json('ticket_id');
    $masukan  = Masukan::where('tiket_wali_murid_id', $ticketId)->firstOrFail();

    Sanctum::actingAs($ketuaYayasan);

    $this->putJson("/api/masukan/{$masukan->id}/arahan", [
        'arahan_pimpinan' => 'Segera jadwalkan teknisi AC hari ini juga.',
    ])->assertOk();

    Http::assertSent(function (HttpClientRequest $req) use ($ticketId) {
        $data = json_decode($req->body(), true);

        return ($data['humas_ticket_id'] ?? null) === $ticketId
            && ($data['status'] ?? null) === 'diproses'
            && str_contains($data['isi'] ?? '', 'Arahan Pimpinan');
    });
});

test('resolve webhook url otomatis memangkas akhiran /api dari base_url jika webhook_url kosong', function () {
    config()->set('services.wali_murid.webhook_url', null);
    config()->set('services.wali_murid.base_url', 'http://app_wali_murid/api');

    $service = app(WaliMuridWebhookService::class);
    expect($service->resolveWebhookUrl())->toBe('http://app_wali_murid/webhook/humas');
});

test('banyak tiket wali murid bertopik sama otomatis terhitung sebagai satu masukan', function () {
    createPortalWalmurActor('humas_yayasan');

    $t1 = $this->withToken('portal-walmur-test-bearer-token')
        ->postJson('/api/v1/tiket', [
            'client_msg_id' => (string) Str::uuid(),
            'kategori'      => 'fasilitas',
            'judul'         => 'AC Kelas 5B Rusak',
            'isi'           => 'AC di ruang 5B mati sejak pagi.',
            'wali_ref'      => (string) Str::uuid(),
        ])
        ->assertStatus(201);

    $t2 = $this->withToken('portal-walmur-test-bearer-token')
        ->postJson('/api/v1/tiket', [
            'client_msg_id' => (string) Str::uuid(),
            'kategori'      => 'fasilitas',
            'judul'         => '  ac kelas 5b rusak ',
            'isi'           => 'Anak saya juga bilang AC 5B panas sekali.',
            'wali_ref'      => (string) Str::uuid(),
        ])
        ->assertStatus(201);

    expect(ChatSession::count())->toBe(2);
    expect(Masukan::count())->toBe(1);

    $masukan = Masukan::firstOrFail();
    expect($masukan->chatSessions()->count())->toBe(2);

    $s1 = ChatSession::where('kode_sesi', $t1->json('ticket_id'))->firstOrFail();
    $s2 = ChatSession::where('kode_sesi', $t2->json('ticket_id'))->firstOrFail();
    expect($s1->masukan_id)->toBe($masukan->id);
    expect($s2->masukan_id)->toBe($masukan->id);
});

test('humas dapat menggabungkan chat berbeda kalimat ke satu masukan induk dan arahan terkirim ke semua tiket terkait', function () {
    Http::fake([
        'http://app_wali_murid/webhook/humas' => Http::response(['status' => 'ok'], 200),
    ]);

    $humas = createPortalWalmurActor('humas_yayasan');
    $ketua = createPortalWalmurActor('ketua_yayasan');

    $t1 = $this->withToken('portal-walmur-test-bearer-token')
        ->postJson('/api/v1/tiket', [
            'client_msg_id' => (string) Str::uuid(),
            'kategori'      => 'fasilitas',
            'judul'         => 'Lampu Koridor Lantai 2 Mati',
            'isi'           => 'Koridor lantai 2 gelap saat sore.',
            'wali_ref'      => (string) Str::uuid(),
        ])
        ->assertStatus(201);

    $t2 = $this->withToken('portal-walmur-test-bearer-token')
        ->postJson('/api/v1/tiket', [
            'client_msg_id' => (string) Str::uuid(),
            'kategori'      => 'fasilitas',
            'judul'         => 'Ruang Atas Gelap Lampu Padam',
            'isi'           => 'Lampu lorong lantai dua mati ya?',
            'wali_ref'      => (string) Str::uuid(),
        ])
        ->assertStatus(201);

    expect(Masukan::count())->toBe(2);

    $masukanInduk = Masukan::where('tiket_wali_murid_id', $t1->json('ticket_id'))->firstOrFail();
    $session2     = ChatSession::where('kode_sesi', $t2->json('ticket_id'))->firstOrFail();

    Sanctum::actingAs($humas);

    // Humas menggabungkan percakapan ke-2 ke Masukan induk
    $this->postJson("/api/chat/{$session2->id}/konversi", [
        'target'     => 'masukan',
        'masukan_id' => $masukanInduk->id,
    ])->assertStatus(201);

    expect(Masukan::count())->toBe(1);
    expect($masukanInduk->fresh()->chatSessions()->count())->toBe(2);

    // Ketua Yayasan memberi arahan pada 1 Masukan induk -> kedua tiket Portal Walmur menerima webhook
    Sanctum::actingAs($ketua);

    $this->putJson("/api/masukan/{$masukanInduk->id}/arahan", [
        'arahan_pimpinan' => 'Teknisi listrik segera periksa MCB lantai 2.',
    ])->assertOk();

    Http::assertSentCount(2);
    $sentTicketIds = collect(Http::recorded())
        ->map(fn ($pair) => json_decode($pair[0]->body(), true)['humas_ticket_id'] ?? null)
        ->all();

    expect($sentTicketIds)->toContain($t1->json('ticket_id'));
    expect($sentTicketIds)->toContain($t2->json('ticket_id'));
});

test('field unit dari portal walmur memetakan tiket ke humas unit tujuan dan memisahkan masukan antar unit', function () {
    Cache::put('mdm:units:' . md5('[]'), [
        ['id' => 1, 'kode_unit' => 'PG', 'nama_unit' => 'Playgroup Putra Harapan', 'jenjang' => 'PG'],
        ['id' => 2, 'kode_unit' => 'TK', 'nama_unit' => 'TK Putra Harapan', 'jenjang' => 'TK'],
        ['id' => 3, 'kode_unit' => 'SD', 'nama_unit' => 'SD Putra Harapan', 'jenjang' => 'SD'],
        ['id' => 4, 'kode_unit' => 'SMP', 'nama_unit' => 'SMP Putra Harapan', 'jenjang' => 'SMP'],
        ['id' => 5, 'kode_unit' => 'SMA', 'nama_unit' => 'SMA Putra Harapan', 'jenjang' => 'SMA'],
        ['id' => 6, 'kode_unit' => 'BOARDING', 'nama_unit' => 'Boarding School Putra Harapan', 'jenjang' => 'BOARDING'],
    ], now()->addMinutes(5));

    $humasSmp      = createPortalWalmurActor('humas_unit', 4);
    $humasSma      = createPortalWalmurActor('humas_unit', 5);
    $humasBoarding = createPortalWalmurActor('humas_unit', 6);
    $humasYayasan  = createPortalWalmurActor('humas_yayasan');

    // 1. Keluhan unit SMP -> masuk ke humas_unit #4
    $tSmp = $this->withToken('portal-walmur-test-bearer-token')
        ->postJson('/api/v1/tiket', [
            'client_msg_id' => (string) Str::uuid(),
            'kategori'      => 'fasilitas',
            'unit'          => 'SMP',
            'judul'         => 'AC Kelas Rusak',
            'isi'           => 'AC kelas 7A mati sejak pagi.',
            'wali_ref'      => (string) Str::uuid(),
        ])
        ->assertStatus(201);

    // 2. Judul sama tapi unit SMA -> tetap terpisah sebagai masukan ke-2 di unit #5
    $tSma = $this->withToken('portal-walmur-test-bearer-token')
        ->postJson('/api/v1/tiket', [
            'client_msg_id' => (string) Str::uuid(),
            'kategori'      => 'fasilitas',
            'unit'          => 'SMA',
            'judul'         => 'AC Kelas Rusak',
            'isi'           => 'AC kelas 10B mati juga.',
            'wali_ref'      => (string) Str::uuid(),
        ])
        ->assertStatus(201);

    // 3. Keluhan BOARDING_SMP & BOARDING_SMA -> diarahkan ke unit BOARDING (#6)
    $tBoardingSmp = $this->withToken('portal-walmur-test-bearer-token')
        ->postJson('/api/v1/tiket', [
            'client_msg_id' => (string) Str::uuid(),
            'kategori'      => 'asrama',
            'unit'          => 'BOARDING_SMP',
            'judul'         => 'Air Kamar Mandi Asrama',
            'isi'           => 'Aliran air asrama putra lantai 1 kecil.',
            'wali_ref'      => (string) Str::uuid(),
        ])
        ->assertStatus(201);

    // 4. Keluhan UMUM -> unit_id null, masuk ke humas_yayasan
    $tUmum = $this->withToken('portal-walmur-test-bearer-token')
        ->postJson('/api/v1/tiket', [
            'client_msg_id' => (string) Str::uuid(),
            'kategori'      => 'lainnya',
            'unit'          => 'UMUM',
            'judul'         => 'Info Beasiswa Yayasan',
            'isi'           => 'Mohon informasi jadwal pendaftaran beasiswa.',
            'wali_ref'      => (string) Str::uuid(),
        ])
        ->assertStatus(201);

    $sSmp      = ChatSession::where('kode_sesi', $tSmp->json('ticket_id'))->firstOrFail();
    $sSma      = ChatSession::where('kode_sesi', $tSma->json('ticket_id'))->firstOrFail();
    $sBoarding = ChatSession::where('kode_sesi', $tBoardingSmp->json('ticket_id'))->firstOrFail();
    $sUmum     = ChatSession::where('kode_sesi', $tUmum->json('ticket_id'))->firstOrFail();

    expect($sSmp->unit_id)->toBe(4);
    expect($sSma->unit_id)->toBe(5);
    expect($sBoarding->unit_id)->toBe(6);
    expect($sUmum->unit_id)->toBeNull();

    // Masukan SMP vs SMA terpisah karena unit_id berbeda
    expect(Masukan::count())->toBe(4);

    // Notifikasi masuk ke humas_unit masing-masing (UMUM ke humas_yayasan)
    expect(Notifikasi::where('user_id', $humasSmp->id)->count())->toBe(1);
    expect(Notifikasi::where('user_id', $humasSma->id)->count())->toBe(1);
    expect(Notifikasi::where('user_id', $humasBoarding->id)->count())->toBe(1);
    expect(Notifikasi::where('user_id', $humasYayasan->id)->count())->toBe(1);

    // Scope Live Chat: Humas SMP hanya melihat sesi SMP
    Sanctum::actingAs($humasSmp);
    $chatSmp = $this->getJson('/api/chat')->assertOk()->json('data.data');
    expect(collect($chatSmp)->pluck('kode_sesi')->all())->toBe([$sSmp->kode_sesi]);
});

test('pemetaan unit portal walmur tetap berjalan dengan fallback saat cache mdm kosong', function () {
    Cache::forget('mdm:units:' . md5('[]'));

    createPortalWalmurActor('humas_unit', 1);
    createPortalWalmurActor('humas_unit', 2);
    createPortalWalmurActor('humas_unit', 6);

    $tPg = $this->withToken('portal-walmur-test-bearer-token')
        ->postJson('/api/v1/tiket', [
            'client_msg_id' => (string) Str::uuid(),
            'kategori'      => 'akademik',
            'unit'          => 'PG',
            'judul'         => 'Jadwal Sentra Playgroup',
            'isi'           => 'Mohon info jadwal kegiatan sentra minggu ini.',
            'wali_ref'      => (string) Str::uuid(),
        ])
        ->assertStatus(201);

    $tTk = $this->withToken('portal-walmur-test-bearer-token')
        ->postJson('/api/v1/tiket', [
            'client_msg_id' => (string) Str::uuid(),
            'kategori'      => 'fasilitas',
            'unit'          => 'TK',
            'judul'         => 'Mainan Halaman TK',
            'isi'           => 'Ayunan di halaman TK perlu dicek bautnya.',
            'wali_ref'      => (string) Str::uuid(),
        ])
        ->assertStatus(201);

    $tBoardingSma = $this->withToken('portal-walmur-test-bearer-token')
        ->postJson('/api/v1/tiket', [
            'client_msg_id' => (string) Str::uuid(),
            'kategori'      => 'asrama',
            'unit'          => 'BOARDING_SMA',
            'judul'         => 'Jadwal Kepulangan Asrama SMA',
            'isi'           => 'Kapan jadwal perizinan pulang akhir bulan?',
            'wali_ref'      => (string) Str::uuid(),
        ])
        ->assertStatus(201);

    expect(ChatSession::where('kode_sesi', $tPg->json('ticket_id'))->value('unit_id'))->toBe(1);
    expect(ChatSession::where('kode_sesi', $tTk->json('ticket_id'))->value('unit_id'))->toBe(2);
    expect(ChatSession::where('kode_sesi', $tBoardingSma->json('ticket_id'))->value('unit_id'))->toBe(6);
});
