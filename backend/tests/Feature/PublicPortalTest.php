<?php

use App\Models\Interaksi;
use App\Models\Masukan;
use App\Models\Notifikasi;
use App\Models\PerencanaanKegiatan;
use App\Models\Publikasi;
use App\Models\Survei;
use App\Models\SurveiRespon;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    (new RoleSeeder())->run();
    (new PermissionSeeder())->run();
    (new RolePermissionSeeder())->run();
    app()[PermissionRegistrar::class]->forgetCachedPermissions();
});

function makePublicTestUser(string $role, ?int $unitId = null): User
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

test('publikasi dengan auto_publish langsung berstatus dipublikasikan saat disetujui dan tampil di public api', function () {
    $humas1  = makePublicTestUser('humas_unit', 1);
    $kepsek1 = makePublicTestUser('kepala_sekolah', 1);

    // 1. Publikasi dengan auto_publish = true
    Sanctum::actingAs($humas1);
    $resAuto = $this->postJson('/api/publikasi', [
        'judul_publikasi' => 'Berita Auto Tayang PPDB',
        'isi_publikasi'   => 'Pendaftaran gelombang 1 telah dibuka.',
        'jenis_publikasi' => 'Informasi',
        'auto_publish'    => true,
    ])->assertStatus(201);
    $idAuto = $resAuto->json('data.id');
    $this->postJson("/api/publikasi/{$idAuto}/submit")->assertStatus(200);

    // 2. Publikasi tanpa auto_publish
    $resManual = $this->postJson('/api/publikasi', [
        'judul_publikasi' => 'Berita Manual Draft',
        'isi_publikasi'   => 'Masih menunggu penjadwalan tayang.',
        'jenis_publikasi' => 'Pengumuman',
        'auto_publish'    => false,
    ])->assertStatus(201);
    $idManual = $resManual->json('data.id');
    $this->postJson("/api/publikasi/{$idManual}/submit")->assertStatus(200);

    // Kepala sekolah menyetujui keduanya
    Sanctum::actingAs($kepsek1);
    $approveAuto = $this->putJson("/api/publikasi/{$idAuto}/setujui")->assertStatus(200);
    expect($approveAuto->json('data.status_publikasi'))->toBe('dipublikasikan');
    expect($approveAuto->json('data.published_at'))->not->toBeNull();

    $approveManual = $this->putJson("/api/publikasi/{$idManual}/setujui")->assertStatus(200);
    expect($approveManual->json('data.status_publikasi'))->toBe('disetujui');

    // Verifikasi endpoint publik (tanpa auth) hanya menampilkan yang dipublikasikan
    auth()->forgetGuards();
    $publicList = $this->getJson('/api/public/publikasi')->assertStatus(200);
    $titles = collect($publicList->json('data.data'))->pluck('judul_publikasi');
    expect($titles)
        ->toContain('Berita Auto Tayang PPDB')
        ->not->toContain('Berita Manual Draft');

    $slug = $approveAuto->json('data.slug');
    $this->getJson("/api/public/publikasi/{$slug}")
        ->assertStatus(200)
        ->assertJsonPath('data.judul_publikasi', 'Berita Auto Tayang PPDB');
});

test('masyarakat umum dapat mengirim kritik masukan dan mengisi survei aktif tanpa login', function () {
    $humas1 = makePublicTestUser('humas_unit', 1);

    // 1. Kirim kritik/masukan publik
    $resMas = $this->postJson('/api/public/masukan', [
        'nama_pengirim'   => 'Bapak Hendro',
        'kontak_pengirim' => '08123456789',
        'unit_id'         => 1,
        'jenis_masukan'   => 'Saran',
        'judul_masukan'   => 'Area Parkir Penjemputan',
        'isi_masukan'     => 'Mohon ditambah peneduh di area tunggu penjemputan.',
    ])->assertStatus(201);

    expect($resMas->json('kode_referensi'))->toStartWith('MAS-');
    expect(Interaksi::where('sumber_interaksi', 'Website Publik')->where('unit_id', 1)->count())->toBe(1);
    expect(Masukan::where('judul_masukan', 'Area Parkir Penjemputan')->count())->toBe(1);
    expect(Notifikasi::where('user_id', $humas1->id)->count())->toBe(1);

    // 2. Survei aktif vs draft
    $surveiAktif = Survei::create([
        'unit_id'         => 1,
        'pembuat_user_id' => $humas1->id,
        'judul'           => 'Survei Kepuasan Website',
        'pertanyaan'      => [
            ['id' => 'q1', 'teks' => 'Kemudahan mencari info', 'tipe' => 'rating'],
            ['id' => 'q2', 'teks' => 'Saran tambahan', 'tipe' => 'teks'],
        ],
        'status'          => 'aktif',
    ]);

    $surveiDraft = Survei::create([
        'unit_id'         => 1,
        'pembuat_user_id' => $humas1->id,
        'judul'           => 'Survei Internal Draft',
        'pertanyaan'      => [['id' => 'q1', 'teks' => 'Tes', 'tipe' => 'teks']],
        'status'          => 'draft',
    ]);

    $listSurvei = $this->getJson('/api/public/survei')->assertStatus(200);
    $juduls = collect($listSurvei->json('data'))->pluck('judul');
    expect($juduls)->toContain('Survei Kepuasan Website')->not->toContain('Survei Internal Draft');

    // Simulasi request browser cross-origin dari Landing Page / Portal Publik (Origin & Referer localhost:3000) tanpa X-XSRF-TOKEN
    $this->withHeaders([
        'Origin'  => 'http://localhost:3000',
        'Referer' => 'http://localhost:3000/publik',
    ])->postJson("/api/public/survei/{$surveiAktif->id}/respon", [
        'nama_responden' => 'Ibu Rina',
        'jawaban'        => ['q1' => 5, 'q2' => 'Informasi sangat jelas.'],
    ])->assertStatus(201)
        ->assertJsonPath('data.rata_rata_skor', 5);

    // Sinkronisasi respon tinggi ke Interaksi & Notifikasi Humas
    expect(Interaksi::where('jenis_interaksi', 'Pengisian Survei')->where('status', 'selesai')->count())->toBe(1);
    expect(Notifikasi::where('user_id', $humas1->id)->where('url', "/survei/{$surveiAktif->id}/hasil")->count())->toBe(1);

    // Respon skor rendah (<= 2.5) otomatis memicu eskalasi ke Masukan prioritas tinggi
    $this->postJson("/api/public/survei/{$surveiAktif->id}/respon", [
        'nama_responden' => 'Bapak Tono',
        'jawaban'        => ['q1' => 2, 'q2' => 'Informasi jadwal kurang lengkap.'],
    ])->assertStatus(201)
        ->assertJsonPath('data.rata_rata_skor', 2);

    expect(Masukan::where('judul_masukan', 'like', 'Skor Survei Rendah%')->where('prioritas', 'tinggi')->count())->toBe(1);

    // Rekap hasil survei menampilkan rata-rata per pertanyaan & total respon
    Sanctum::actingAs($humas1);
    $hasil = $this->getJson("/api/survei/{$surveiAktif->id}/hasil")->assertStatus(200);
    expect($hasil->json('data.total_respon'))->toBe(2);
    expect($hasil->json('data.rata_rata_skor'))->toBe(3.5);
    expect($hasil->json('data.rekap_pertanyaan.0.rata_rata'))->toBe(3.5);

    $this->postJson("/api/public/survei/{$surveiDraft->id}/respon", [
        'nama_responden' => 'Ibu Rina',
        'jawaban'        => ['q1' => 'Tes'],
    ])->assertStatus(422);

    expect(SurveiRespon::where('survei_id', $surveiAktif->id)->count())->toBe(2);
});

test('pengisian survei menolak pengisi anonim dan menyimpan identitas peran serta kontak responden', function () {
    $humas = makePublicTestUser('humas_yayasan');

    $survei = Survei::create([
        'unit_id'         => null,
        'pembuat_user_id' => $humas->id,
        'judul'           => 'Survei Parenting',
        'pertanyaan'      => [['id' => 'q1', 'teks' => 'Kepuasan', 'tipe' => 'rating']],
        'status'          => 'aktif',
    ]);

    foreach (['Anonim', 'anonymous', 'Tanpa Nama', '-', 'Guest'] as $namaAnonim) {
        $this->postJson("/api/public/survei/{$survei->id}/respon", [
            'nama_responden' => $namaAnonim,
            'jawaban'        => ['q1' => 4],
        ])->assertStatus(422);
    }

    Sanctum::actingAs($humas);
    $this->postJson("/api/survei/{$survei->id}/respon", [
        'nama_responden' => 'Anonim',
        'jawaban'        => ['q1' => 5],
    ])->assertStatus(422);

    $this->postJson("/api/public/survei/{$survei->id}/respon", [
        'nama_responden'   => 'Ibu Kartika Sari',
        'peran_responden'  => 'Wali Murid',
        'kontak_responden' => '081234567890',
        'jawaban'          => ['q1' => 5],
    ])->assertStatus(201);

    $hasil = $this->getJson("/api/survei/{$survei->id}/hasil")->assertOk();
    expect($hasil->json('data.respon.0.nama_responden'))->toBe('Ibu Kartika Sari');
    expect($hasil->json('data.respon.0.peran_responden'))->toBe('Wali Murid');
    expect($hasil->json('data.respon.0.kontak_responden'))->toBe('081234567890');
});

test('public agenda hanya menampilkan kegiatan yang disetujui pimpinan dan ditandai tampil di publik', function () {
    Cache::put('mdm:units:' . md5('[]'), [
        ['id' => 1, 'kode_unit' => 'PAUD', 'nama_unit' => 'PAUD Putra Harapan'],
        ['id' => 3, 'kode_unit' => 'SD', 'nama_unit' => 'SD Putra Harapan'],
        ['id' => 4, 'kode_unit' => 'SMP', 'nama_unit' => 'SMP Putra Harapan'],
    ], now()->addMinutes(5));

    $humas = makePublicTestUser('humas_yayasan');
    Sanctum::actingAs($humas);

    // 1. Disetujui + tampil_di_publik = true -> HARUS TAMPIL
    $publik = PerencanaanKegiatan::create([
        'nama_kegiatan'      => 'Open House PAUD dan SD',
        'tujuan'             => 'Kunjungan kelas dan tanya jawab bersama orang tua.',
        'lingkup'            => 'lintas_unit',
        'bidang_humas'       => 'marketing_ppdb',
        'tahun_perencanaan'  => 2026,
        'unit_terlibat_ids'  => [1, 3],
        'tanggal_mulai'      => '2026-11-17',
        'tanggal_selesai'    => '2026-11-17',
        'waktu_kegiatan'     => '08.00',
        'lokasi_kegiatan'    => 'Kompleks Yayasan Putra Harapan',
        'status'             => 'disetujui',
        'tampil_di_publik'   => true,
        'pengaju_user_id'    => $humas->id,
    ]);

    // 2. Disetujui + tampil_di_publik = false (internal) -> TIDAK TAMPIL
    PerencanaanKegiatan::create([
        'nama_kegiatan'      => 'Rapat Koordinasi Internal Humas',
        'lingkup'            => 'yayasan',
        'tahun_perencanaan'  => 2026,
        'tanggal_mulai'      => '2026-11-18',
        'status'             => 'disetujui',
        'tampil_di_publik'   => false,
        'pengaju_user_id'    => $humas->id,
    ]);

    // 3. Masih menunggu_persetujuan meski tampil_di_publik = true -> TIDAK TAMPIL
    PerencanaanKegiatan::create([
        'nama_kegiatan'      => 'Trial Class SMP Belum ACC',
        'lingkup'            => 'unit',
        'unit_pengaju_id'    => 4,
        'tahun_perencanaan'  => 2026,
        'tanggal_mulai'      => '2026-11-22',
        'status'             => 'menunggu_persetujuan',
        'tampil_di_publik'   => true,
        'pengaju_user_id'    => $humas->id,
    ]);

    auth()->forgetGuards();

    $res = $this->getJson('/api/public/agenda?tahun=2026&bulan=11')->assertOk();
    $rows = $res->json('data.data');

    expect($rows)->toHaveCount(1);
    expect($rows[0]['id'])->toBe($publik->id);
    expect($rows[0]['nama_kegiatan'])->toBe('Open House PAUD dan SD');
    expect($rows[0]['waktu_kegiatan'])->toBe('08.00');
    expect($rows[0]['lokasi_kegiatan'])->toBe('Kompleks Yayasan Putra Harapan');
    expect($rows[0]['label_unit'])->toBe('PAUD & SD');

    // Filter unit_id = 4 (SMP) tidak mengembalikan kegiatan PAUD & SD
    $resSmp = $this->getJson('/api/public/agenda?unit_id=4')->assertOk();
    expect($resSmp->json('data.data'))->toHaveCount(0);
});

test('publikasi mendukung upload gambar sampul yang otomatis tampil di public publikasi dan galeri', function () {
    Storage::fake('public');

    $humas = makePublicTestUser('humas_yayasan');
    $ketua = makePublicTestUser('ketua_yayasan');

    Sanctum::actingAs($humas);

    $resCreate = $this->post('/api/publikasi', [
        'judul_publikasi' => 'Liputan Open House 2026',
        'isi_publikasi'   => 'Dokumentasi meriahnya Open House Putra Harapan.',
        'jenis_publikasi' => 'Kegiatan',
        'auto_publish'    => '1',
        'gambar'          => UploadedFile::fake()->image('open-house.jpg', 800, 600),
    ])->assertStatus(201);

    $pubId = $resCreate->json('data.id');
    $pub = Publikasi::findOrFail($pubId);
    expect($pub->gambar_path)->not->toBeNull();
    Storage::disk('public')->assertExists($pub->gambar_path);

    // Ajukan & setujui -> langsung tayang dengan gambar_url
    $this->postJson("/api/publikasi/{$pubId}/submit")->assertOk();
    Sanctum::actingAs($ketua);
    $this->putJson("/api/publikasi/{$pubId}/setujui")->assertOk();

    auth()->forgetGuards();

    $pubRes = $this->getJson('/api/public/publikasi')->assertOk();
    expect($pubRes->json('data.data.0.gambar_url'))->toContain('/storage/' . $pub->gambar_path);

    $galeriRes = $this->getJson('/api/public/galeri')->assertOk();
    expect(collect($galeriRes->json('data.data'))->pluck('judul_publikasi'))
        ->toContain('Liputan Open House 2026');
});
