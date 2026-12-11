<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notifikasi;
use App\Models\PersetujuanPublikasi;
use App\Models\Publikasi;
use App\Models\User;
use App\Services\MasterDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PublikasiController extends Controller
{
    /**
     * Menampilkan daftar publikasi sesuai dengan cakupan unit pengguna (Data Scoping).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = Publikasi::forUser($user)
            ->with(['pengaju:id,name,email', 'persetujuan.pemberiPersetujuan:id,name,email,unit_id'])
            ->latest();

        if ($request->filled('status')) {
            $query->where('status_publikasi', $request->query('status'));
        }

        if ($request->filled('jenis')) {
            $query->where('jenis_publikasi', $request->query('jenis'));
        }

        $publikasi = $query->paginate(15);

        return response()->json([
            'status' => 'success',
            'data' => $publikasi,
        ]);
    }

    /**
     * Menampilkan detail satu publikasi dengan proteksi Anti-IDOR.
     */
    public function show(Request $request, Publikasi $publikasi): JsonResponse
    {
        $user = $request->user();

        if ($user->isUnitScope() && !$publikasi->isAccessibleByUnitUser($user)) {
            return response()->json([
                'message' => 'Anda tidak memiliki hak akses untuk melihat data publikasi unit lain.',
            ], 403);
        }

        $publikasi->load(['pengaju:id,name,email', 'persetujuan.pemberiPersetujuan:id,name,email,unit_id']);

        return response()->json([
            'status' => 'success',
            'data' => $publikasi,
        ]);
    }

    /**
     * Menghitung cakupan unit & daftar unit Kepala Sekolah penyetuju secara konsisten.
     */
    private function resolveCakupanPayload(User $user, array $input): array
    {
        $mdm = app(MasterDataService::class);

        if ($user->hasRole('humas_unit')) {
            $unitId = (int) $user->unit_id;
            $isBoarding = $mdm->isBoardingUnit($unitId);
            $cakupanBoarding = $isBoarding
                ? (in_array($input['cakupan_boarding'] ?? null, ['smp', 'sma', 'smp_sma'], true) ? $input['cakupan_boarding'] : 'smp_sma')
                : null;

            return [
                'unit_pengaju_id'  => $unitId,
                'cakupan_unit_id'  => $unitId,
                'cakupan_boarding' => $cakupanBoarding,
                'cakupan_unit_ids' => $mdm->getApproverUnitIdsFor($unitId, $cakupanBoarding),
            ];
        }

        // Humas Yayasan
        $rawIds = array_values(array_unique(array_filter(array_map('intval', $input['cakupan_unit_ids'] ?? []))));
        $singleUnitId = !empty($input['cakupan_unit_id']) ? (int) $input['cakupan_unit_id'] : null;

        if ($singleUnitId && empty($rawIds)) {
            $isBoarding = $mdm->isBoardingUnit($singleUnitId);
            $cakupanBoarding = $isBoarding
                ? (in_array($input['cakupan_boarding'] ?? null, ['smp', 'sma', 'smp_sma'], true) ? $input['cakupan_boarding'] : 'smp_sma')
                : null;

            return [
                'unit_pengaju_id'  => null,
                'cakupan_unit_id'  => $singleUnitId,
                'cakupan_boarding' => $cakupanBoarding,
                'cakupan_unit_ids' => $mdm->getApproverUnitIdsFor($singleUnitId, $cakupanBoarding),
            ];
        }

        if (!empty($rawIds)) {
            $expanded = [];
            $boardingScope = in_array($input['cakupan_boarding'] ?? null, ['smp', 'sma', 'smp_sma'], true)
                ? $input['cakupan_boarding']
                : 'smp_sma';

            foreach ($rawIds as $uid) {
                foreach ($mdm->getApproverUnitIdsFor($uid, $boardingScope) as $resolvedId) {
                    $expanded[] = $resolvedId;
                }
            }
            $expanded = array_values(array_unique($expanded));

            return [
                'unit_pengaju_id'  => null,
                'cakupan_unit_id'  => count($rawIds) === 1 ? $rawIds[0] : null,
                'cakupan_boarding' => (count($rawIds) === 1 && $mdm->isBoardingUnit($rawIds[0])) ? $boardingScope : null,
                'cakupan_unit_ids' => $expanded,
            ];
        }

        // Seluruh Yayasan -> Ketua Yayasan
        return [
            'unit_pengaju_id'  => null,
            'cakupan_unit_id'  => null,
            'cakupan_boarding' => null,
            'cakupan_unit_ids' => [],
        ];
    }

    /**
     * Menyimpan konten rancangan publikasi baru (Humas Unit / Humas Yayasan).
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'judul_publikasi'    => 'required|string|max:255',
            'isi_publikasi'      => 'required|string',
            'jenis_publikasi'    => 'required|string|max:100',
            'cakupan_unit_id'    => 'nullable|integer',
            'cakupan_boarding'   => 'nullable|in:smp,sma,smp_sma',
            'cakupan_unit_ids'   => 'nullable|array',
            'cakupan_unit_ids.*' => 'integer',
            'auto_publish'       => 'nullable|boolean',
            'kanal_tayang'       => 'nullable|array',
            'tautan_dokumentasi' => 'nullable|string|max:500',
            'gambar'             => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        unset($validated['gambar']);

        $cakupan = $this->resolveCakupanPayload($user, $validated);
        $payload = array_merge($validated, $cakupan, [
            'pengaju_user_id'  => $user->id,
            'status_publikasi' => 'draft',
            'auto_publish'     => (bool) ($validated['auto_publish'] ?? false),
            'slug'             => Str::slug($validated['judul_publikasi']) . '-' . Str::lower(Str::random(5)),
        ]);

        if ($request->hasFile('gambar')) {
            $payload['gambar_path'] = $request->file('gambar')->store('publikasi', 'public');
        }

        $publikasi = Publikasi::create($payload);

        return response()->json([
            'status' => 'success',
            'message' => 'Draf publikasi berhasil dibuat.',
            'data' => $publikasi,
        ], 201);
    }

    /**
     * Memperbarui draf publikasi yang masih draft atau ditolak.
     */
    public function update(Request $request, Publikasi $publikasi): JsonResponse
    {
        $user = $request->user();

        if ($user->isUnitScope() && !$publikasi->isAccessibleByUnitUser($user)) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        if (!in_array($publikasi->status_publikasi, ['draft', 'ditolak'], true)) {
            return response()->json([
                'message' => 'Hanya publikasi berstatus draft atau ditolak yang dapat diubah.',
            ], 422);
        }

        $validated = $request->validate([
            'judul_publikasi'    => 'sometimes|string|max:255',
            'isi_publikasi'      => 'sometimes|string',
            'jenis_publikasi'    => 'sometimes|string|max:100',
            'cakupan_unit_id'    => 'nullable|integer',
            'cakupan_boarding'   => 'nullable|in:smp,sma,smp_sma',
            'cakupan_unit_ids'   => 'nullable|array',
            'cakupan_unit_ids.*' => 'integer',
            'auto_publish'       => 'sometimes|boolean',
            'kanal_tayang'       => 'nullable|array',
            'tautan_dokumentasi' => 'nullable|string|max:500',
            'gambar'             => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'hapus_gambar'       => 'nullable|boolean',
        ]);

        $hapusGambar = (bool) ($validated['hapus_gambar'] ?? false);
        unset($validated['gambar'], $validated['hapus_gambar']);

        if ($request->hasFile('gambar')) {
            $this->deleteStoredImage($publikasi->gambar_path);
            $validated['gambar_path'] = $request->file('gambar')->store('publikasi', 'public');
        } elseif ($hapusGambar) {
            $this->deleteStoredImage($publikasi->gambar_path);
            $validated['gambar_path'] = null;
        }

        if (
            array_key_exists('cakupan_unit_id', $validated) ||
            array_key_exists('cakupan_boarding', $validated) ||
            array_key_exists('cakupan_unit_ids', $validated)
        ) {
            $cakupan = $this->resolveCakupanPayload($user, [
                'cakupan_unit_id'  => $validated['cakupan_unit_id'] ?? $publikasi->cakupan_unit_id,
                'cakupan_boarding' => $validated['cakupan_boarding'] ?? $publikasi->cakupan_boarding,
                'cakupan_unit_ids' => $validated['cakupan_unit_ids'] ?? [],
            ]);
            unset($cakupan['unit_pengaju_id']);
            $validated = array_merge($validated, $cakupan);
        }

        if (isset($validated['judul_publikasi']) && empty($publikasi->slug)) {
            $validated['slug'] = Str::slug($validated['judul_publikasi']) . '-' . Str::lower(Str::random(5));
        }

        $publikasi->update($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Publikasi berhasil diperbarui.',
            'data' => $publikasi->fresh(['pengaju:id,name,email', 'persetujuan.pemberiPersetujuan:id,name,email,unit_id']),
        ]);
    }

    /**
     * Mengajukan publikasi untuk mendapatkan persetujuan pimpinan.
     */
    public function submit(Request $request, Publikasi $publikasi): JsonResponse
    {
        $user = $request->user();

        if ($user->isUnitScope() && !$publikasi->isAccessibleByUnitUser($user)) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        if (!in_array($publikasi->status_publikasi, ['draft', 'ditolak'])) {
            return response()->json([
                'message' => 'Hanya publikasi dengan status draft atau ditolak yang dapat diajukan kembali.',
            ], 422);
        }

        $publikasi->persetujuan()->delete();

        $publikasi->update([
            'status_publikasi' => 'menunggu_persetujuan',
        ]);

        $approverUnitIds = $publikasi->resolveApproverUnitIds();

        // Tentukan pejabat penyetuju & kirim notifikasi:
        // - Ada unit penyetuju (unit tunggal, Boarding SMP/SMA/keduanya, atau lintas unit) -> Kepsek unit terkait
        // - Seluruh yayasan ([]) -> Ketua Yayasan
        if (!empty($approverUnitIds)) {
            $kepseks = User::role('kepala_sekolah')->whereIn('unit_id', $approverUnitIds)->get();

            foreach ($kepseks as $kepsek) {
                PersetujuanPublikasi::create([
                    'publikasi_id'                => $publikasi->id,
                    'pemberi_persetujuan_user_id' => $kepsek->id,
                    'status_persetujuan'          => 'menunggu',
                ]);
                Notifikasi::kirim(
                    $kepsek->id,
                    'Persetujuan Publikasi Unit',
                    "Publikasi '{$publikasi->judul_publikasi}' menunggu persetujuan Anda.",
                    'persetujuan',
                    "/publikasi/{$publikasi->id}"
                );
            }
        } else {
            $ketuaList = User::role('ketua_yayasan')->get();
            foreach ($ketuaList as $ketua) {
                PersetujuanPublikasi::create([
                    'publikasi_id'                => $publikasi->id,
                    'pemberi_persetujuan_user_id' => $ketua->id,
                    'status_persetujuan'          => 'menunggu',
                ]);
                Notifikasi::kirim(
                    $ketua->id,
                    'Persetujuan Publikasi Yayasan',
                    "Publikasi '{$publikasi->judul_publikasi}' menunggu persetujuan Anda.",
                    'persetujuan',
                    "/publikasi/{$publikasi->id}"
                );
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Publikasi berhasil diajukan untuk persetujuan.',
            'data' => $publikasi->fresh(['persetujuan.pemberiPersetujuan:id,name,email,unit_id']),
        ]);
    }

    /**
     * Memvalidasi kewenangan pejabat penyetuju/penolak berdasarkan cakupan publikasi.
     * Mengembalikan array unit_id penyetuju jika cakupan unit/lintas-unit, atau null jika cakupan yayasan.
     */
    private function authorizeApprover(User $user, Publikasi $publikasi): ?array
    {
        $approverUnitIds = $publikasi->resolveApproverUnitIds();

        if (!empty($approverUnitIds)) {
            if (!$user->hasRole('kepala_sekolah') || !in_array((int) $user->unit_id, $approverUnitIds, true)) {
                abort(response()->json([
                    'message' => 'Hanya Kepala Sekolah dari unit yang sesuai dengan cakupan publikasi ini yang berwenang memproses persetujuan.',
                ], 403));
            }
            return $approverUnitIds;
        }

        if (!$user->hasRole('ketua_yayasan')) {
            abort(response()->json([
                'message' => 'Hanya Ketua Yayasan yang berwenang memproses persetujuan publikasi tingkat yayasan.',
            ], 403));
        }

        return null;
    }

    /**
     * Menyetujui publikasi sesuai matriks kewenangan:
     * - PG, TK, SD, SMP, SMA -> Kepsek masing-masing unit.
     * - Boarding -> SMP (Kepsek SMP), SMA (Kepsek SMA), atau SMP & SMA (keduanya wajib setuju).
     * - Lintas Unit -> Seluruh Kepsek unit terkait wajib setuju.
     * - Seluruh Yayasan -> Ketua Yayasan.
     */
    public function setujui(Request $request, Publikasi $publikasi): JsonResponse
    {
        $user = $request->user();

        $request->validate([
            'catatan' => 'nullable|string',
        ]);

        $approverUnitIds = $this->authorizeApprover($user, $publikasi);

        // Pastikan setiap Kepsek wajib (khusus multi-unit / Boarding SMP+SMA) memiliki rekam antrean persetujuan
        if (is_array($approverUnitIds) && count($approverUnitIds) > 1) {
            $kepseks = User::role('kepala_sekolah')->whereIn('unit_id', $approverUnitIds)->get();
            foreach ($kepseks as $kepsek) {
                PersetujuanPublikasi::firstOrCreate(
                    [
                        'publikasi_id'                => $publikasi->id,
                        'pemberi_persetujuan_user_id' => $kepsek->id,
                    ],
                    [
                        'status_persetujuan' => 'menunggu',
                    ]
                );
            }
        }

        PersetujuanPublikasi::updateOrCreate(
            [
                'publikasi_id'                => $publikasi->id,
                'pemberi_persetujuan_user_id' => $user->id,
            ],
            [
                'status_persetujuan'  => 'disetujui',
                'catatan'             => $request->input('catatan'),
                'tanggal_persetujuan' => now(),
            ]
        );

        $belumSelesai = PersetujuanPublikasi::where('publikasi_id', $publikasi->id)
            ->where('status_persetujuan', '!=', 'disetujui')
            ->count();

        if ($belumSelesai === 0) {
            $autoPublished = (bool) $publikasi->auto_publish;

            $publikasi->update([
                'status_publikasi' => $autoPublished ? 'dipublikasikan' : 'disetujui',
                'published_at'     => $autoPublished ? ($publikasi->published_at ?? now()) : $publikasi->published_at,
                'slug'             => $publikasi->slug ?: (Str::slug($publikasi->judul_publikasi) . '-' . $publikasi->id),
            ]);

            if ($publikasi->pengaju_user_id) {
                Notifikasi::kirim(
                    $publikasi->pengaju_user_id,
                    $autoPublished ? 'Publikasi Disetujui & Otomatis Tayang' : 'Publikasi Disetujui Pimpinan',
                    $autoPublished
                        ? "Publikasi '{$publikasi->judul_publikasi}' telah disetujui dan otomatis diterbitkan ke web."
                        : "Publikasi '{$publikasi->judul_publikasi}' telah disetujui dan siap diterbitkan.",
                    'publikasi',
                    "/publikasi/{$publikasi->id}"
                );
            }

            $message = $autoPublished
                ? 'Publikasi disetujui dan otomatis diterbitkan ke web publik.'
                : 'Publikasi berhasil disetujui.';
        } else {
            $message = 'Persetujuan Anda dicatat. Menunggu persetujuan Kepala Sekolah unit lainnya.';
        }

        return response()->json([
            'status'  => 'success',
            'message' => $message,
            'data'    => $publikasi->fresh(['persetujuan.pemberiPersetujuan:id,name,email,unit_id']),
        ]);
    }

    /**
     * Menolak publikasi dengan catatan perbaikan.
     */
    public function tolak(Request $request, Publikasi $publikasi): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'catatan' => 'required|string',
        ]);

        $this->authorizeApprover($user, $publikasi);

        PersetujuanPublikasi::updateOrCreate(
            [
                'publikasi_id'                => $publikasi->id,
                'pemberi_persetujuan_user_id' => $user->id,
            ],
            [
                'status_persetujuan'  => 'ditolak',
                'catatan'             => $validated['catatan'],
                'tanggal_persetujuan' => now(),
            ]
        );

        $publikasi->update([
            'status_publikasi' => 'ditolak',
        ]);

        if ($publikasi->pengaju_user_id) {
            Notifikasi::kirim(
                $publikasi->pengaju_user_id,
                'Publikasi Ditolak / Perlu Revisi',
                "Publikasi '{$publikasi->judul_publikasi}' ditolak oleh {$user->name}: {$validated['catatan']}",
                'publikasi',
                "/publikasi/{$publikasi->id}"
            );
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Publikasi berhasil ditolak dengan catatan perbaikan.',
            'data' => $publikasi->fresh(['persetujuan.pemberiPersetujuan:id,name,email,unit_id']),
        ]);
    }

    /**
     * Menghapus publikasi (hanya draft/ditolak, hanya unit terkait atau Humas Yayasan).
     */
    public function destroy(Request $request, Publikasi $publikasi): JsonResponse
    {
        $user = $request->user();

        // Proteksi Anti-IDOR: unit scope hanya boleh hapus publikasi unitnya
        if ($user->isUnitScope() && $publikasi->unit_pengaju_id !== $user->unit_id) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        // Ketua Yayasan dan Kepala Sekolah tidak boleh menghapus publikasi
        if ($user->hasRole('ketua_yayasan') || $user->hasRole('kepala_sekolah')) {
            return response()->json(['message' => 'Anda tidak memiliki wewenang untuk menghapus publikasi.'], 403);
        }

        if (!in_array($publikasi->status_publikasi, ['draft', 'ditolak'])) {
            return response()->json([
                'message' => 'Publikasi yang sudah diajukan atau diterbitkan tidak dapat dihapus.',
            ], 422);
        }

        $this->deleteStoredImage($publikasi->gambar_path);
        $publikasi->delete();

        return response()->json([
            'status'  => 'success',
            'message' => 'Publikasi berhasil dihapus.',
        ]);
    }

    /**
     * Menerbitkan publikasi (Hanya dapat dilakukan jika status sudah 'disetujui').
     */
    public function publish(Request $request, Publikasi $publikasi): JsonResponse
    {
        $user = $request->user();

        if ($user->isUnitScope() && !$publikasi->isAccessibleByUnitUser($user)) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        if ($publikasi->status_publikasi !== 'disetujui') {
            return response()->json([
                'message' => 'Publikasi belum disetujui oleh pimpinan sehingga belum dapat diterbitkan.',
            ], 422);
        }

        $validated = $request->validate([
            'kanal_tayang'       => 'nullable|array',
            'tautan_dokumentasi' => 'nullable|string|max:500',
        ]);

        $publikasi->update(array_filter([
            'status_publikasi'   => 'dipublikasikan',
            'published_at'       => $publikasi->published_at ?? now(),
            'slug'               => $publikasi->slug ?: (Str::slug($publikasi->judul_publikasi) . '-' . $publikasi->id),
            'kanal_tayang'       => $validated['kanal_tayang'] ?? $publikasi->kanal_tayang,
            'tautan_dokumentasi' => $validated['tautan_dokumentasi'] ?? $publikasi->tautan_dokumentasi,
        ], fn ($v) => $v !== null));

        return response()->json([
            'status' => 'success',
            'message' => 'Publikasi berhasil diterbitkan secara resmi.',
            'data' => $publikasi,
        ]);
    }

    private function deleteStoredImage(?string $path): void
    {
        if (!$path || str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return;
        }

        Storage::disk('public')->delete($path);
    }
}
