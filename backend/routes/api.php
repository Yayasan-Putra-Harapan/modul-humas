<?php

use App\Http\Controllers\Api\AgendaController;
use App\Http\Controllers\Api\AgendaRelasiController;
use App\Http\Controllers\Api\ChecklistAktivitasController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\FaqController;
use App\Http\Controllers\Api\GantiPasswordController;
use App\Http\Controllers\Api\InteraksiController;
use App\Http\Controllers\Api\LaporanController;
use App\Http\Controllers\Api\LiveChatController;
use App\Http\Controllers\Api\MasukanController;
use App\Http\Controllers\Api\MitraController;
use App\Http\Controllers\Api\NotifikasiController;
use App\Http\Controllers\Api\PenggunaController;
use App\Http\Controllers\Api\PerencanaanKegiatanController;
use App\Http\Controllers\Api\PortalInternalController;
use App\Http\Controllers\Api\PortalWalmurV1Controller;
use App\Http\Controllers\Api\ProspekController;
use App\Http\Controllers\Api\PublicPortalController;
use App\Http\Controllers\Api\PublikasiController;
use App\Http\Controllers\Api\StakeholderController;
use App\Http\Controllers\Api\SurveiController;
use App\Http\Controllers\Api\WaliMuridIntegrasiController;
use App\Services\SsoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Status konfigurasi SSO OIDC Yayasan untuk frontend login
Route::get('/auth/sso/status', function (SsoService $sso) {
    return response()->json([
        'enabled'      => $sso->isEnabled(),
        'redirect_url' => url('/auth/redirect'),
    ]);
});

// ==========================================
// Public API — Landing Page & Masyarakat Umum (Tanpa Login, Rate Limited)
// ==========================================
Route::prefix('public')->middleware('throttle:60,1')->group(function () {
    Route::get('/units', [PublicPortalController::class, 'units']);
    Route::get('/publikasi', [PublicPortalController::class, 'publikasiIndex']);
    Route::get('/publikasi/{slugOrId}', [PublicPortalController::class, 'publikasiShow']);
    Route::get('/galeri', [PublicPortalController::class, 'galeriIndex']);
    Route::get('/agenda', [PublicPortalController::class, 'agendaIndex']);
    Route::post('/masukan', [PublicPortalController::class, 'masukanStore']);
    Route::get('/survei', [PublicPortalController::class, 'surveiIndex']);
    Route::post('/survei/{survei}/respon', [PublicPortalController::class, 'surveiRespon']);
});

// ==========================================
// @deprecated Integrasi Legacy — Modul Wali Murid (pertahankan sementara untuk kompatibilitas mundur;
// integrasi utama Portal Wali Murid memakai /api/v1/*)
// ==========================================
Route::prefix('integrasi/wali-murid')->group(function () {
    Route::post('/tiket', [WaliMuridIntegrasiController::class, 'terimaTiket']);
    Route::get('/tiket/{tiketId}/status', [WaliMuridIntegrasiController::class, 'statusTiket']);
    Route::post('/chat', [WaliMuridIntegrasiController::class, 'terimaPesanChat']);
    Route::get('/chat/{kodeSesi}', [WaliMuridIntegrasiController::class, 'riwayatChat']);
});

// ==========================================
// Integrasi API v1 — Portal Wali Murid (HumasClient + Webhook HMAC)
// ==========================================
Route::prefix('v1')->middleware('throttle:120,1')->group(function () {
    Route::get('/status', [PortalWalmurV1Controller::class, 'status']);
    Route::post('/tiket', [PortalWalmurV1Controller::class, 'storeTiket']);
    Route::post('/tiket/{ticketId}/pesan', [PortalWalmurV1Controller::class, 'storePesan']);
    Route::get('/tiket/{ticketId}', [PortalWalmurV1Controller::class, 'showTiket']);
});

// Data pengguna yang sedang login
Route::middleware(['auth:sanctum', 'active.user'])->get('/user', function (Request $request) {
    $user = $request->user();

    return response()->json([
        'id' => $user->id,
        'name' => $user->name,
        'email' => $user->email,
        'unit_id' => $user->unit_id,
        'role' => $user->role,
        'roles' => $user->getRoleNames(),
        'permissions' => $user->getAllPermissions()->pluck('name'),
        'is_yayasan_scope' => $user->isYayasanScope(),
        'is_unit_scope' => $user->isUnitScope(),
    ]);
});

// Endpoint yang memerlukan autentikasi & status akun aktif
Route::middleware(['auth:sanctum', 'active.user'])->group(function () {

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('permission:dashboard.view');

    // Pengelolaan pengguna (Admin Modul)
    Route::get('/pengguna/karyawan-aktif', [PenggunaController::class, 'karyawanAktif'])
        ->middleware('permission:pengguna.view');

    Route::post('/pengguna/buat-akun', [PenggunaController::class, 'buatAkun'])
        ->middleware('role:admin_modul');

    Route::put('/pengguna/{user}/role', [PenggunaController::class, 'ubahRole'])
        ->middleware('role:admin_modul');

    Route::put('/pengguna/{user}/toggle-akses', [PenggunaController::class, 'toggleAkses'])
        ->middleware('role:admin_modul');

    // Ganti password
    Route::put('/ganti-password', [GantiPasswordController::class, 'update']);

    // ==========================================
    // Modul Interaksi Stakeholder (Bab 4.3)
    // ==========================================
    Route::get('/interaksi', [InteraksiController::class, 'index'])
        ->middleware('permission:interaksi.view');

    Route::post('/interaksi', [InteraksiController::class, 'store'])
        ->middleware('permission:interaksi.create');

    Route::post('/interaksi/{interaksi}/eskalasi', [InteraksiController::class, 'eskalasiKeMasukan'])
        ->middleware('permission:interaksi.create');

    Route::get('/interaksi/{interaksi}', [InteraksiController::class, 'show'])
        ->middleware('permission:interaksi.view');

    Route::put('/interaksi/{interaksi}', [InteraksiController::class, 'update'])
        ->middleware('permission:interaksi.update');

    Route::delete('/interaksi/{interaksi}', [InteraksiController::class, 'destroy'])
        ->middleware('permission:interaksi.delete');

    // ==========================================
    // Modul Masukan & Tindak Lanjut (Bab 4.4)
    // ==========================================
    Route::get('/masukan', [MasukanController::class, 'index'])
        ->middleware('permission:masukan.view');

    Route::post('/masukan', [MasukanController::class, 'store'])
        ->middleware('permission:masukan.create');

    Route::get('/masukan/{masukan}', [MasukanController::class, 'show'])
        ->middleware('permission:masukan.view');

    // Arahan pimpinan (Kepala Sekolah / Ketua Yayasan)
    Route::put('/masukan/{masukan}/arahan', [MasukanController::class, 'giveDirection'])
        ->middleware('permission:masukan.give_direction');

    // Tindak lanjut oleh Humas
    Route::post('/masukan/{masukan}/tindak-lanjut', [MasukanController::class, 'storeTindakLanjut'])
        ->middleware('permission:masukan.follow_up');

    // ==========================================
    // Modul Perencanaan Kegiatan (Bab 4.6)
    // ==========================================
    Route::get('/perencanaan', [PerencanaanKegiatanController::class, 'index'])
        ->middleware('permission:perencanaan.view');

    Route::get('/perencanaan/referensi-tahun-lalu', [PerencanaanKegiatanController::class, 'referensiTahunLalu'])
        ->middleware('permission:perencanaan.view');

    Route::post('/perencanaan', [PerencanaanKegiatanController::class, 'store'])
        ->middleware('permission:perencanaan.create');

    Route::get('/perencanaan/{perencanaan}', [PerencanaanKegiatanController::class, 'show'])
        ->middleware('permission:perencanaan.view');

    Route::put('/perencanaan/{perencanaan}', [PerencanaanKegiatanController::class, 'update'])
        ->middleware('permission:perencanaan.update');

    Route::post('/perencanaan/{perencanaan}/submit', [PerencanaanKegiatanController::class, 'submit'])
        ->middleware('permission:perencanaan.submit');

    // Persetujuan pimpinan (multi-pejabat)
    Route::put('/perencanaan/{perencanaan}/setujui', [PerencanaanKegiatanController::class, 'setujui'])
        ->middleware('permission:perencanaan.approve');

    Route::put('/perencanaan/{perencanaan}/tolak', [PerencanaanKegiatanController::class, 'tolak'])
        ->middleware('permission:perencanaan.reject');

    // Evaluasi & Dokumentasi kegiatan
    Route::put('/perencanaan/{perencanaan}/evaluasi', [PerencanaanKegiatanController::class, 'evaluasi'])
        ->middleware('permission:perencanaan.evaluate');

    Route::put('/perencanaan/{perencanaan}/dokumentasi', [PerencanaanKegiatanController::class, 'updateDokumentasi']);

    // Checklist aktivitas per kegiatan (Humas, Pimpinan read-only, dan PIC kegiatan yang ditunjuk)
    Route::get('/perencanaan/{perencanaan}/checklist', [ChecklistAktivitasController::class, 'index']);
    Route::post('/perencanaan/{perencanaan}/checklist', [ChecklistAktivitasController::class, 'store']);
    Route::put('/perencanaan/{perencanaan}/checklist/{checklist}', [ChecklistAktivitasController::class, 'update']);
    Route::put('/perencanaan/{perencanaan}/checklist/{checklist}/toggle', [ChecklistAktivitasController::class, 'toggle']);
    Route::delete('/perencanaan/{perencanaan}/checklist/{checklist}', [ChecklistAktivitasController::class, 'destroy']);

    // ==========================================
    // Modul Publikasi (Bab 4.8)
    // ==========================================
    Route::get('/publikasi', [PublikasiController::class, 'index'])
        ->middleware('permission:publikasi.view');

    Route::post('/publikasi', [PublikasiController::class, 'store'])
        ->middleware('permission:publikasi.create');

    Route::get('/publikasi/{publikasi}', [PublikasiController::class, 'show'])
        ->middleware('permission:publikasi.view');

    Route::put('/publikasi/{publikasi}', [PublikasiController::class, 'update'])
        ->middleware('permission:publikasi.update');

    Route::post('/publikasi/{publikasi}/submit', [PublikasiController::class, 'submit'])
        ->middleware('permission:publikasi.submit');

    // Persetujuan pimpinan
    Route::put('/publikasi/{publikasi}/setujui', [PublikasiController::class, 'setujui'])
        ->middleware('permission:publikasi.approve');

    Route::put('/publikasi/{publikasi}/tolak', [PublikasiController::class, 'tolak'])
        ->middleware('permission:publikasi.reject');

    // Penayangan resmi setelah disetujui
    Route::put('/publikasi/{publikasi}/publish', [PublikasiController::class, 'publish'])
        ->middleware('permission:publikasi.publish');

    // Hapus publikasi draft / ditolak
    Route::delete('/publikasi/{publikasi}', [PublikasiController::class, 'destroy'])
        ->middleware('permission:publikasi.delete');

    // ==========================================
    // Modul Stakeholder — Read-Only dari MDM (Bab 4.2)
    // ==========================================

    // Status koneksi & referensi unit MDM (semua role yang login)
    Route::get('/mdm/status', [StakeholderController::class, 'status']);
    Route::get('/mdm/units', [StakeholderController::class, 'units']);

    // Daftar & detail stakeholder
    Route::get('/stakeholder', [StakeholderController::class, 'index'])
        ->middleware('permission:stakeholder.view');

    Route::get('/stakeholder/{tipe}/{id}', [StakeholderController::class, 'show'])
        ->middleware('permission:stakeholder.view');

    // Karyawan aktif — untuk PIC picker di Perencanaan Kegiatan
    Route::get('/karyawan-aktif', [StakeholderController::class, 'karyawanAktif'])
        ->middleware('permission:stakeholder.view');

    // ==========================================
    // Modul Live Chat (Bab 4 & Bab 5)
    // ==========================================
    Route::get('/chat', [LiveChatController::class, 'index'])
        ->middleware('permission:chat.view');

    Route::post('/chat', [LiveChatController::class, 'store'])
        ->middleware('permission:chat.send_message');

    Route::get('/chat/petugas', [LiveChatController::class, 'petugasList'])
        ->middleware('permission:chat.assign');

    Route::get('/chat/{chatSession}', [LiveChatController::class, 'show'])
        ->middleware('permission:chat.view');

    Route::post('/chat/{chatSession}/pesan', [LiveChatController::class, 'sendMessage'])
        ->middleware('permission:chat.send_message');

    Route::put('/chat/{chatSession}/assign', [LiveChatController::class, 'assign'])
        ->middleware('permission:chat.assign');

    Route::put('/chat/{chatSession}/take-over', [LiveChatController::class, 'takeOver'])
        ->middleware('permission:chat.take_over');

    Route::put('/chat/{chatSession}/tutup', [LiveChatController::class, 'tutup'])
        ->middleware('permission:chat.send_message');

    Route::post('/chat/{chatSession}/konversi', [LiveChatController::class, 'konversi'])
        ->middleware('permission:interaksi.create');

    // ==========================================
    // Modul Survei & Evaluasi (Bab 4.7)
    // ==========================================
    Route::get('/survei', [SurveiController::class, 'index'])
        ->middleware('permission:survei.view');

    Route::post('/survei', [SurveiController::class, 'store'])
        ->middleware('permission:survei.create');

    Route::get('/survei/{survei}', [SurveiController::class, 'show'])
        ->middleware('permission:survei.view');

    Route::put('/survei/{survei}', [SurveiController::class, 'update'])
        ->middleware('permission:survei.update');

    Route::delete('/survei/{survei}', [SurveiController::class, 'destroy'])
        ->middleware('permission:survei.delete');

    Route::post('/survei/{survei}/respon', [SurveiController::class, 'submitRespon'])
        ->middleware('permission:survei.view');

    Route::get('/survei/{survei}/hasil', [SurveiController::class, 'hasil'])
        ->middleware('permission:survei.view_results');

    // ==========================================
    // Notifikasi In-App
    // ==========================================
    Route::get('/notifikasi', [NotifikasiController::class, 'index'])
        ->middleware('permission:notifikasi.view');

    Route::put('/notifikasi/baca-semua', [NotifikasiController::class, 'markAllRead'])
        ->middleware('permission:notifikasi.mark_read');

    Route::put('/notifikasi/{notifikasi}/baca', [NotifikasiController::class, 'markRead'])
        ->middleware('permission:notifikasi.mark_read');

    // ==========================================
    // Laporan & Ekspor CSV (Bab 4.10)
    // ==========================================
    Route::get('/laporan/ringkasan', [LaporanController::class, 'ringkasan'])
        ->middleware('permission:laporan.view');

    Route::get('/laporan/export', [LaporanController::class, 'export'])
        ->middleware('permission:laporan.export');

    // ==========================================
    // Fitur Tambahan Humas: Kalender, Prospek PPDB, FAQ & Mitra
    // ==========================================
    Route::get('/kalender', [AgendaController::class, 'kalender'])
        ->middleware('permission:perencanaan.view');

    Route::get('/prospek', [ProspekController::class, 'index'])
        ->middleware('permission:interaksi.view');
    Route::post('/prospek', [ProspekController::class, 'store'])
        ->middleware('permission:interaksi.create');
    Route::put('/prospek/{prospek}/tahap', [ProspekController::class, 'updateTahap'])
        ->middleware('permission:interaksi.update');
    Route::put('/prospek/{prospek}/follow-up', [ProspekController::class, 'updateFollowUp'])
        ->middleware('permission:interaksi.update');
    Route::delete('/prospek/{prospek}', [ProspekController::class, 'destroy'])
        ->middleware('permission:interaksi.delete');

    Route::get('/relasi-agenda', [AgendaRelasiController::class, 'index'])
        ->middleware('permission:interaksi.view');
    Route::post('/relasi-agenda', [AgendaRelasiController::class, 'store'])
        ->middleware('permission:interaksi.create');
    Route::put('/relasi-agenda/{agendaRelasi}', [AgendaRelasiController::class, 'update'])
        ->middleware('permission:interaksi.update');
    Route::put('/relasi-agenda/{agendaRelasi}/realisasi', [AgendaRelasiController::class, 'realisasi'])
        ->middleware('permission:interaksi.update');
    Route::delete('/relasi-agenda/{agendaRelasi}', [AgendaRelasiController::class, 'destroy'])
        ->middleware('permission:interaksi.delete');

    Route::get('/faq', [FaqController::class, 'index'])
        ->middleware('permission:chat.view');
    Route::post('/faq', [FaqController::class, 'store'])
        ->middleware('permission:chat.send_message');
    Route::delete('/faq/{faq}', [FaqController::class, 'destroy'])
        ->middleware('permission:chat.send_message');

    Route::get('/mitra', [MitraController::class, 'index'])
        ->middleware('permission:stakeholder.view');
    Route::post('/mitra', [MitraController::class, 'store'])
        ->middleware('permission:interaksi.create');
    Route::delete('/mitra/{id}', [MitraController::class, 'destroy'])
        ->middleware('permission:interaksi.delete');

    // ==========================================
    // Portal Internal (Guru / Wali Kelas / PIC Kegiatan)
    // ==========================================
    Route::get('/portal-internal/ringkasan', [PortalInternalController::class, 'ringkasan'])
        ->middleware('permission:portal_internal.view');
    Route::post('/portal-internal/lapor', [PortalInternalController::class, 'lapor'])
        ->middleware('permission:portal_internal.lapor');
    Route::put('/portal-internal/kegiatan/{perencanaan}/evaluasi', [PortalInternalController::class, 'evaluasiPic'])
        ->middleware('permission:portal_internal.pic');
});
