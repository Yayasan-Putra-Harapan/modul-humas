<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChecklistAktivitas;
use App\Models\Notifikasi;
use App\Models\PerencanaanKegiatan;
use App\Models\PersetujuanPerencanaan;
use App\Models\User;
use App\Services\MasterDataService;
use App\Services\SsoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PerencanaanKegiatanController extends Controller
{
    /**
     * Menampilkan daftar perencanaan kegiatan sesuai cakupan unit pengguna.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = PerencanaanKegiatan::forUser($user)
            ->with([
                'pengaju:id,name,email',
                'persetujuan.pejabat:id,name,email,role,unit_id',
                'referensi:id,nama_kegiatan,tahun_perencanaan,keputusan_evaluasi,catatan_evaluasi,rekomendasi_tahun_berikutnya',
            ])
            ->withCount([
                'checklist as checklist_total',
                'checklist as checklist_selesai' => fn ($q) => $q->where('is_selesai', true),
            ])
            ->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('lingkup')) {
            $query->where('lingkup', $request->query('lingkup'));
        }

        if ($request->filled('bidang')) {
            $query->where('bidang_humas', $request->query('bidang'));
        }

        if ($request->filled('tahun')) {
            $query->where('tahun_perencanaan', (int) $request->query('tahun'));
        }

        $perencanaan = $query->paginate(15);

        return response()->json([
            'status' => 'success',
            'data' => $perencanaan,
        ]);
    }

    /**
     * Daftar kegiatan tahun sebelumnya sebagai referensi penyusunan kegiatan baru.
     */
    public function referensiTahunLalu(Request $request): JsonResponse
    {
        $user = $request->user();
        $tahunSekarang = (int) $request->query('tahun_sekarang', date('Y'));

        $kegiatan = PerencanaanKegiatan::forUser($user)
            ->where(function ($q) use ($tahunSekarang) {
                $q->where('tahun_perencanaan', '<', $tahunSekarang)
                    ->orWhere('status', 'selesai');
            })
            ->where(function ($q) {
                $q->whereNull('keputusan_evaluasi')
                    ->orWhere('keputusan_evaluasi', '!=', 'tidak_dilanjutkan');
            })
            ->orderByDesc('tahun_perencanaan')
            ->orderByDesc('tanggal_mulai')
            ->limit(50)
            ->get([
                'id',
                'nama_kegiatan',
                'tujuan',
                'lingkup',
                'bidang_humas',
                'tahun_perencanaan',
                'unit_pengaju_id',
                'unit_terlibat_ids',
                'pic_name',
                'pic_user_id',
                'anggaran',
                'lokasi_kegiatan',
                'deskripsi',
                'tautan_dokumentasi',
                'penanggung_jawab_dokumentasi',
                'status',
                'catatan_evaluasi',
                'keputusan_evaluasi',
                'rekomendasi_tahun_berikutnya',
            ]);

        return response()->json([
            'status' => 'success',
            'data' => $kegiatan,
        ]);
    }

    /**
     * Menampilkan detail perencanaan kegiatan dengan proteksi Anti-IDOR.
     */
    public function show(Request $request, PerencanaanKegiatan $perencanaan): JsonResponse
    {
        $user = $request->user();

        if ($user->isUnitScope() && $perencanaan->pic_user_id !== $user->id) {
            $supervisedIds = $user->hasRole('kepala_sekolah') && $user->unit_id
                ? app(MasterDataService::class)->getSupervisedUnitIdsFor($user->unit_id)
                : [$user->unit_id];

            $isInvolved = in_array($perencanaan->unit_pengaju_id, $supervisedIds, true) ||
                (is_array($perencanaan->unit_terlibat_ids) && in_array($user->unit_id, $perencanaan->unit_terlibat_ids));

            if (!$isInvolved) {
                return response()->json([
                    'message' => 'Anda tidak memiliki hak akses untuk melihat data kegiatan unit lain.',
                ], 403);
            }
        }

        $perencanaan->load([
            'pengaju:id,name,email',
            'persetujuan.pejabat:id,name,email,role,unit_id',
            'referensi:id,nama_kegiatan,tahun_perencanaan,keputusan_evaluasi,catatan_evaluasi,rekomendasi_tahun_berikutnya',
            'checklist.diselesaikanOleh:id,name',
        ])->loadCount([
            'checklist as checklist_total',
            'checklist as checklist_selesai' => fn ($q) => $q->where('is_selesai', true),
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $perencanaan,
        ]);
    }

    /**
     * Menyimpan rancangan perencanaan kegiatan baru.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'nama_kegiatan' => 'required|string|max:255',
            'tujuan' => 'nullable|string',
            'lingkup' => 'required|string|in:unit,yayasan,lintas_unit,lintas_unit_besar',
            'bidang_humas' => 'nullable|string|max:60',
            'tahun_perencanaan' => 'nullable|integer|min:2020|max:2100',
            'referensi_kegiatan_id' => 'nullable|integer|exists:perencanaan_kegiatan,id',
            'unit_terlibat_ids' => 'nullable|array',
            'tanggal_mulai' => 'required|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
            'waktu_kegiatan' => 'nullable|string|max:50',
            'tampil_di_publik' => 'nullable|boolean',
            'pic_name' => 'nullable|string|max:255',
            'pic_user_id' => 'nullable|integer',
            'pic_mdm_karyawan_id' => 'nullable|integer',
            'anggaran' => 'nullable|numeric|min:0',
            'lokasi_kegiatan' => 'nullable|string|max:255',
            'jumlah_peserta' => 'nullable|integer|min:0',
            'deskripsi' => 'nullable|string',
            'tautan_dokumentasi' => 'nullable|string|max:500',
            'catatan_dokumentasi' => 'nullable|string',
            'penanggung_jawab_dokumentasi' => 'nullable|string|max:255',
            'checklist' => 'nullable|array',
            'checklist.*.judul_tugas' => 'required_with:checklist|string|max:255',
            'checklist.*.tahap' => 'nullable|string|in:persiapan,pelaksanaan,pasca_kegiatan',
            'checklist.*.penanggung_jawab' => 'nullable|string|max:255',
            'checklist.*.batas_waktu' => 'nullable|date',
        ]);

        $this->resolvePicFromMdm($validated);

        $checklistItems = $validated['checklist'] ?? [];
        unset($validated['checklist']);

        if ($user->hasRole('humas_unit')) {
            // Humas Unit hanya dapat merencanakan kegiatan lingkup unit sendiri
            $validated['lingkup'] = 'unit';
            $validated['unit_pengaju_id'] = $user->unit_id;
            $validated['unit_terlibat_ids'] = [$user->unit_id];
        } else {
            // Humas Yayasan
            $validated['unit_pengaju_id'] = null;
        }

        $validated['pengaju_user_id'] = $user->id;
        $validated['tahun_perencanaan'] = $validated['tahun_perencanaan'] ?? (int) date('Y');
        $validated['status'] = 'draft';
        $validated['tampil_di_publik'] = (bool) ($validated['tampil_di_publik'] ?? false);

        $perencanaan = PerencanaanKegiatan::create($validated);

        foreach (array_values($checklistItems) as $idx => $item) {
            ChecklistAktivitas::create([
                'perencanaan_id'   => $perencanaan->id,
                'judul_tugas'      => $item['judul_tugas'],
                'tahap'            => $item['tahap'] ?? 'persiapan',
                'penanggung_jawab' => $item['penanggung_jawab'] ?? ($perencanaan->pic_name ?: null),
                'batas_waktu'      => $item['batas_waktu'] ?? null,
                'is_selesai'       => false,
                'urutan'           => $idx + 1,
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Rancangan kegiatan berhasil disimpan sebagai draft.',
            'data' => $perencanaan->load('checklist'),
        ], 201);
    }

    /**
     * Memperbarui rancangan perencanaan kegiatan (draft/ditolak).
     */
    public function update(Request $request, PerencanaanKegiatan $perencanaan): JsonResponse
    {
        $user = $request->user();

        if ($user->isUnitScope() && $perencanaan->unit_pengaju_id !== $user->unit_id) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $validated = $request->validate([
            'nama_kegiatan' => 'sometimes|string|max:255',
            'tujuan' => 'nullable|string',
            'lingkup' => 'sometimes|string|in:unit,yayasan,lintas_unit,lintas_unit_besar',
            'bidang_humas' => 'nullable|string|max:60',
            'tahun_perencanaan' => 'nullable|integer|min:2020|max:2100',
            'referensi_kegiatan_id' => 'nullable|integer|exists:perencanaan_kegiatan,id',
            'unit_terlibat_ids' => 'nullable|array',
            'tanggal_mulai' => 'sometimes|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
            'waktu_kegiatan' => 'nullable|string|max:50',
            'tampil_di_publik' => 'sometimes|boolean',
            'pic_name' => 'nullable|string|max:255',
            'pic_user_id' => 'nullable|integer',
            'pic_mdm_karyawan_id' => 'nullable|integer',
            'anggaran' => 'nullable|numeric|min:0',
            'lokasi_kegiatan' => 'nullable|string|max:255',
            'jumlah_peserta' => 'nullable|integer|min:0',
            'deskripsi' => 'nullable|string',
            'tautan_dokumentasi' => 'nullable|string|max:500',
            'catatan_dokumentasi' => 'nullable|string',
            'penanggung_jawab_dokumentasi' => 'nullable|string|max:255',
        ]);

        $this->resolvePicFromMdm($validated);

        $perencanaan->update($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Perencanaan kegiatan berhasil diperbarui.',
            'data' => $perencanaan->fresh(['pengaju:id,name,email', 'persetujuan.pejabat']),
        ]);
    }

    /**
     * Mengajukan perencanaan kegiatan untuk persetujuan (membuat rekam persetujuan multi-pejabat).
     */
    public function submit(Request $request, PerencanaanKegiatan $perencanaan): JsonResponse
    {
        $user = $request->user();

        if ($user->isUnitScope() && $perencanaan->unit_pengaju_id !== $user->unit_id) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        if (!in_array($perencanaan->status, ['draft', 'ditolak'])) {
            return response()->json([
                'message' => 'Hanya kegiatan berstatus draft atau ditolak yang dapat diajukan.',
            ], 422);
        }

        // Hapus antrean persetujuan lama jika pengajuan ulang
        $perencanaan->persetujuan()->delete();

        // Tentukan pejabat yang wajib menyetujui berdasarkan aturan bisnis Bab 4.6
        if ($perencanaan->lingkup === 'unit') {
            // 1 Unit -> Kepsek unit terkait (khusus Boarding -> Kepsek SMP dan Kepsek SMA)
            $approverUnitIds = app(MasterDataService::class)->getApproverUnitIdsFor($perencanaan->unit_pengaju_id);
            $kepseks = User::role('kepala_sekolah')->whereIn('unit_id', $approverUnitIds)->get();
            foreach ($kepseks as $kepsek) {
                PersetujuanPerencanaan::create([
                    'perencanaan_id' => $perencanaan->id,
                    'pejabat_user_id' => $kepsek->id,
                    'peran_pejabat' => 'kepala_sekolah',
                    'unit_id' => $kepsek->unit_id,
                    'status_persetujuan' => 'menunggu',
                ]);
            }
        } elseif ($perencanaan->lingkup === 'yayasan') {
            // Tingkat Yayasan -> Ketua Yayasan
            $ketuaYayasan = User::role('ketua_yayasan')->first();
            if ($ketuaYayasan) {
                PersetujuanPerencanaan::create([
                    'perencanaan_id' => $perencanaan->id,
                    'pejabat_user_id' => $ketuaYayasan->id,
                    'peran_pejabat' => 'ketua_yayasan',
                    'unit_id' => null,
                    'status_persetujuan' => 'menunggu',
                ]);
            }
        } elseif ($perencanaan->lingkup === 'lintas_unit') {
            // Lintas Unit -> Seluruh Kepala Sekolah yang terlibat
            $unitIds = $perencanaan->unit_terlibat_ids ?? [];
            $kepseks = User::role('kepala_sekolah')->whereIn('unit_id', $unitIds)->get();
            foreach ($kepseks as $kepsek) {
                PersetujuanPerencanaan::create([
                    'perencanaan_id' => $perencanaan->id,
                    'pejabat_user_id' => $kepsek->id,
                    'peran_pejabat' => 'kepala_sekolah',
                    'unit_id' => $kepsek->unit_id,
                    'status_persetujuan' => 'menunggu',
                ]);
            }
        } elseif ($perencanaan->lingkup === 'lintas_unit_besar') {
            // Lintas Unit Skala Besar -> Seluruh Kepala Sekolah terkait DAN Ketua Yayasan
            $unitIds = $perencanaan->unit_terlibat_ids ?? [];
            $kepseks = User::role('kepala_sekolah')->whereIn('unit_id', $unitIds)->get();
            foreach ($kepseks as $kepsek) {
                PersetujuanPerencanaan::create([
                    'perencanaan_id' => $perencanaan->id,
                    'pejabat_user_id' => $kepsek->id,
                    'peran_pejabat' => 'kepala_sekolah',
                    'unit_id' => $kepsek->unit_id,
                    'status_persetujuan' => 'menunggu',
                ]);
            }
            $ketuaYayasan = User::role('ketua_yayasan')->first();
            if ($ketuaYayasan) {
                PersetujuanPerencanaan::create([
                    'perencanaan_id' => $perencanaan->id,
                    'pejabat_user_id' => $ketuaYayasan->id,
                    'peran_pejabat' => 'ketua_yayasan',
                    'unit_id' => null,
                    'status_persetujuan' => 'menunggu',
                ]);
            }
        }

        $perencanaan->update(['status' => 'menunggu_persetujuan']);

        // Kirim notifikasi ke seluruh pejabat yang wajib menyetujui
        foreach ($perencanaan->persetujuan()->pluck('pejabat_user_id') as $pejabatId) {
            Notifikasi::kirim($pejabatId, 'Persetujuan Perencanaan Kegiatan', "Kegiatan '{$perencanaan->nama_kegiatan}' menunggu persetujuan Anda.", 'persetujuan', "/perencanaan-kegiatan/{$perencanaan->id}");
        }

        if ($perencanaan->pic_user_id) {
            Notifikasi::kirim(
                $perencanaan->pic_user_id,
                'Penunjukan PIC Kegiatan',
                "Anda ditunjuk sebagai PIC untuk '{$perencanaan->nama_kegiatan}' (sedang menunggu persetujuan pimpinan).",
                'info',
                '/portal-internal'
            );
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Perencanaan kegiatan berhasil diajukan untuk persetujuan pimpinan.',
            'data' => $perencanaan->fresh(['persetujuan.pejabat']),
        ]);
    }

    /**
     * Pejabat berwenang menyetujui bagiannya.
     */
    public function setujui(Request $request, PerencanaanKegiatan $perencanaan): JsonResponse
    {
        $user = $request->user();

        $request->validate([
            'catatan' => 'nullable|string',
        ]);

        $persetujuan = PersetujuanPerencanaan::where('perencanaan_id', $perencanaan->id)
            ->where('pejabat_user_id', $user->id)
            ->first();

        if (!$persetujuan) {
            return response()->json([
                'message' => 'Anda tidak terdaftar sebagai pihak yang wajib menyetujui kegiatan ini.',
            ], 403);
        }

        $persetujuan->update([
            'status_persetujuan' => 'disetujui',
            'catatan' => $request->input('catatan'),
            'tanggal_persetujuan' => now(),
        ]);

        // Periksa apakah SEMUA pihak yang diwajibkan telah menyetujui (Bab 4.6)
        $belumSelesai = PersetujuanPerencanaan::where('perencanaan_id', $perencanaan->id)
            ->where('status_persetujuan', '!=', 'disetujui')
            ->count();

        if ($belumSelesai === 0) {
            $perencanaan->update(['status' => 'disetujui']);

            if ($perencanaan->pic_user_id) {
                Notifikasi::kirim(
                    $perencanaan->pic_user_id,
                    'Kegiatan Disetujui - Tugas PIC',
                    "Kegiatan '{$perencanaan->nama_kegiatan}' telah disetujui pimpinan dan siap Anda laksanakan sebagai PIC.",
                    'info',
                    '/portal-internal'
                );
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Persetujuan berhasil dicatat.' . ($belumSelesai === 0 ? ' Seluruh persetujuan lengkap, kegiatan disetujui.' : ' Menunggu pejabat lainnya.'),
            'data' => $perencanaan->fresh(['persetujuan.pejabat']),
        ]);
    }

    /**
     * Pejabat berwenang menolak perencanaan kegiatan.
     */
    public function tolak(Request $request, PerencanaanKegiatan $perencanaan): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'catatan' => 'required|string',
        ]);

        $persetujuan = PersetujuanPerencanaan::where('perencanaan_id', $perencanaan->id)
            ->where('pejabat_user_id', $user->id)
            ->first();

        if (!$persetujuan) {
            return response()->json([
                'message' => 'Anda tidak terdaftar sebagai pihak yang wajib menyetujui kegiatan ini.',
            ], 403);
        }

        $persetujuan->update([
            'status_persetujuan' => 'ditolak',
            'catatan' => $validated['catatan'],
            'tanggal_persetujuan' => now(),
        ]);

        // Satu penolakan langsung mengembalikan status kegiatan menjadi ditolak (Bab 4.6)
        $perencanaan->update(['status' => 'ditolak']);

        return response()->json([
            'status' => 'success',
            'message' => 'Perencanaan kegiatan ditolak dan dikembalikan untuk diperbaiki.',
            'data' => $perencanaan->fresh(['persetujuan.pejabat']),
        ]);
    }

    /**
     * Evaluasi kegiatan setelah selesai.
     */
    public function evaluasi(Request $request, PerencanaanKegiatan $perencanaan): JsonResponse
    {
        $user = $request->user();

        if ($user->isUnitScope() && $perencanaan->unit_pengaju_id !== $user->unit_id) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $validated = $request->validate([
            'catatan_evaluasi' => 'required|string',
            'keputusan_evaluasi' => 'nullable|string|in:dilanjutkan_tahun_berikutnya,dilanjutkan_dengan_perbaikan,tidak_dilanjutkan',
            'rekomendasi_tahun_berikutnya' => 'nullable|string',
            'jumlah_peserta' => 'nullable|integer|min:0',
            'tautan_dokumentasi' => 'nullable|string|max:500',
            'catatan_dokumentasi' => 'nullable|string',
            'penanggung_jawab_dokumentasi' => 'nullable|string|max:255',
        ]);

        $perencanaan->update([
            'catatan_evaluasi' => $validated['catatan_evaluasi'],
            'keputusan_evaluasi' => $validated['keputusan_evaluasi'] ?? 'dilanjutkan_tahun_berikutnya',
            'rekomendasi_tahun_berikutnya' => $validated['rekomendasi_tahun_berikutnya'] ?? null,
            'jumlah_peserta' => array_key_exists('jumlah_peserta', $validated) ? $validated['jumlah_peserta'] : $perencanaan->jumlah_peserta,
            'tautan_dokumentasi' => array_key_exists('tautan_dokumentasi', $validated) ? $validated['tautan_dokumentasi'] : $perencanaan->tautan_dokumentasi,
            'catatan_dokumentasi' => array_key_exists('catatan_dokumentasi', $validated) ? $validated['catatan_dokumentasi'] : $perencanaan->catatan_dokumentasi,
            'penanggung_jawab_dokumentasi' => array_key_exists('penanggung_jawab_dokumentasi', $validated) ? $validated['penanggung_jawab_dokumentasi'] : $perencanaan->penanggung_jawab_dokumentasi,
            'status' => 'selesai',
        ]);

        if ($perencanaan->unit_pengaju_id && $perencanaan->lingkup === 'unit') {
            Notifikasi::kirimUntukRole('kepala_sekolah', $perencanaan->unit_pengaju_id, 'Evaluasi Kegiatan Selesai', "Evaluasi kegiatan '{$perencanaan->nama_kegiatan}' telah dilengkapi.", 'info', "/perencanaan-kegiatan/{$perencanaan->id}");
        } else {
            Notifikasi::kirimUntukRole('ketua_yayasan', null, 'Evaluasi Kegiatan Selesai', "Evaluasi kegiatan '{$perencanaan->nama_kegiatan}' telah dilengkapi.", 'info', "/perencanaan-kegiatan/{$perencanaan->id}");
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Evaluasi kegiatan berhasil disimpan.',
            'data' => $perencanaan,
        ]);
    }

    /**
     * Memperbarui catatan dokumentasi & realisasi lapangan (Humas atau PIC / Bagian Dokumentasi kegiatan).
     */
    public function updateDokumentasi(Request $request, PerencanaanKegiatan $perencanaan): JsonResponse
    {
        $user = $request->user();
        $isPic = $perencanaan->pic_user_id !== null && $perencanaan->pic_user_id === $user->id;
        $hasHumasPerm = $user->can('perencanaan.update') || $user->can('perencanaan.evaluate');

        if (!$hasHumasPerm && !$isPic) {
            return response()->json(['message' => 'Anda tidak berwenang memperbarui dokumentasi kegiatan ini.'], 403);
        }

        if (!$isPic && $user->isUnitScope()) {
            $terlibatIds = array_map('intval', is_array($perencanaan->unit_terlibat_ids) ? $perencanaan->unit_terlibat_ids : []);
            $allowedUnit = (int) $perencanaan->unit_pengaju_id === (int) $user->unit_id
                || in_array((int) $user->unit_id, $terlibatIds, true);

            if (!$allowedUnit) {
                return response()->json(['message' => 'Akses ditolak untuk kegiatan unit lain.'], 403);
            }
        }

        $validated = $request->validate([
            'lokasi_kegiatan'              => 'nullable|string|max:255',
            'jumlah_peserta'               => 'nullable|integer|min:0',
            'tautan_dokumentasi'           => 'nullable|string|max:500',
            'catatan_dokumentasi'          => 'nullable|string',
            'penanggung_jawab_dokumentasi' => 'nullable|string|max:255',
        ]);

        $perencanaan->update($validated);

        return response()->json([
            'status'  => 'success',
            'message' => 'Dokumentasi kegiatan berhasil disimpan.',
            'data'    => $perencanaan->fresh(),
        ]);
    }

    /**
     * Sinkronkan nama & pic_user_id dari MDM; otomatis buatkan akun staf_internal bila belum terdaftar
     * sehingga guru/staf yang ditunjuk sebagai PIC langsung dapat membuka Portal Guru & PIC.
     */
    private function resolvePicFromMdm(array &$validated): void
    {
        if (!empty($validated['pic_mdm_karyawan_id'])) {
            $mdmId = (int) $validated['pic_mdm_karyawan_id'];
            $karyawanMdm = app(MasterDataService::class)->findKaryawan($mdmId);

            if ($karyawanMdm) {
                $validated['pic_name'] = $karyawanMdm['nama'] ?? ($validated['pic_name'] ?? null);
            }

            if (empty($validated['pic_user_id'])) {
                $picUser = User::where('mdm_karyawan_id', $mdmId)->first();
                if (!$picUser && $karyawanMdm && ($karyawanMdm['is_aktif'] ?? true)) {
                    $picUser = app(SsoService::class)->provisionInternalStaffFromMdm($karyawanMdm, $mdmId);
                }
                $validated['pic_user_id'] = $picUser?->id;
            }
        }

        unset($validated['pic_mdm_karyawan_id']);
    }
}
