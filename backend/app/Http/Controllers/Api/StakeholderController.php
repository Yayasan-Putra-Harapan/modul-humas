<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChatSession;
use App\Models\Interaksi;
use App\Models\User;
use App\Services\MasterDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StakeholderController extends Controller
{
    protected MasterDataService $mdm;

    public function __construct(MasterDataService $mdm)
    {
        $this->mdm = $mdm;
    }

    /**
     * Daftar stakeholder sesuai cakupan pengguna.
     * - humas_unit / kepala_sekolah → stakeholder yang terhubung ke unit miliknya.
     * - humas_yayasan / ketua_yayasan → seluruh stakeholder.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        // Cek ketersediaan MDM terlebih dahulu
        if (!$this->mdm->isAvailable()) {
            return response()->json([
                'status'  => 'unavailable',
                'message' => 'Layanan Master Data sedang tidak dapat dihubungi. Data stakeholder sementara tidak tersedia.',
                'data'    => [],
            ], 503);
        }

        $unitId = $user->isUnitScope() ? $user->unit_id : null;

        $stakeholders = collect($this->mdm->getStakeholders($unitId));

        // Filter berdasarkan pencarian nama
        if ($request->filled('q')) {
            $q = mb_strtolower($request->query('q'));
            $stakeholders = $stakeholders->filter(
                fn($s) => str_contains(mb_strtolower($s['nama']), $q)
            );
        }

        // Filter berdasarkan tipe (orang_tua / siswa)
        if ($request->filled('tipe')) {
            $stakeholders = $stakeholders->where('tipe', $request->query('tipe'));
        }

        // Paginasi manual
        $perPage = (int) $request->query('per_page', 20);
        $page    = (int) $request->query('page', 1);
        $total   = $stakeholders->count();
        $items   = $stakeholders->slice(($page - 1) * $perPage, $perPage)->values();

        return response()->json([
            'status' => 'success',
            'data'   => $items,
            'meta'   => [
                'current_page' => $page,
                'per_page'     => $perPage,
                'total'        => $total,
                'last_page'    => (int) ceil($total / $perPage),
            ],
        ]);
    }

    /**
     * Detail satu stakeholder (read-only, data dari MDM).
     * URL: GET /api/stakeholder/{tipe}/{id}
     *   tipe = orang_tua | siswa
     */
    public function show(Request $request, string $tipe, int $id): JsonResponse
    {
        $user = $request->user();

        if (!in_array($tipe, ['orang_tua', 'siswa'])) {
            return response()->json(['message' => 'Tipe stakeholder tidak valid.'], 422);
        }

        $stakeholder = $this->mdm->findStakeholder($tipe, $id);

        if (!$stakeholder) {
            return response()->json(['message' => 'Stakeholder tidak ditemukan.'], 404);
        }

        // Anti-IDOR: humas_unit / kepala_sekolah hanya boleh lihat stakeholder yang berhubungan dengan unitnya
        if ($user->isUnitScope()) {
            $unitIds = $stakeholder['unit_ids'] ?? [];
            if (!in_array($user->unit_id, $unitIds)) {
                return response()->json([
                    'message' => 'Stakeholder ini tidak terhubung dengan unit Anda.',
                ], 403);
            }
        }

        // Riwayat 360° CRM untuk stakeholder ini sesuai Data Scope pengguna
        $interaksi = Interaksi::forUser($user)
            ->where('master_stakeholder_id', $id)
            ->with('masukan:id,interaksi_id,judul_masukan,jenis_masukan,status_masukan,prioritas')
            ->latest('tanggal_interaksi')
            ->limit(20)
            ->get();

        $chat = ChatSession::forUser($user)
            ->where('master_stakeholder_id', $id)
            ->latest('last_message_at')
            ->limit(10)
            ->get(['id', 'kode_sesi', 'unit_id', 'topik', 'status', 'last_message_at']);

        return response()->json([
            'status'   => 'success',
            'data'     => $stakeholder,
            'timeline' => [
                'interaksi' => $interaksi,
                'chat'      => $chat,
            ],
        ]);
    }

    /**
     * Daftar karyawan aktif dari MDM — digunakan untuk memilih PIC kegiatan.
     * Semua role yang punya akses bisa menggunakan endpoint ini.
     */
    public function karyawanAktif(Request $request): JsonResponse
    {
        $user = $request->user();

        if (!$this->mdm->isAvailable()) {
            return response()->json([
                'status'  => 'unavailable',
                'message' => 'Layanan Master Data sedang tidak dapat dihubungi.',
                'data'    => [],
            ], 503);
        }

        // Tampilkan seluruh guru & karyawan aktif dari MDM agar Humas dapat menunjuk PIC lintas/antar unit maupun unit sendiri.
        // Prioritaskan urutan: karyawan di unit pengguna lebih dulu, lalu jabatan guru, lalu abjad nama.
        if ($request->boolean('unit_only') && $user->isUnitScope() && $user->unit_id) {
            $karyawan = $this->mdm->getKaryawanAktifByUnit($user->unit_id);
        } else {
            $karyawan = $this->mdm->getKaryawanAktif();
        }

        // Peta user_id lokal berdasarkan mdm_karyawan_id agar PIC langsung terhubung ke akun portal internal
        $userByKaryawan = User::whereNotNull('mdm_karyawan_id')
            ->pluck('id', 'mdm_karyawan_id');

        // Format ringkas untuk PIC picker di frontend
        $result = collect($karyawan)->map(fn($k) => [
            'id'                   => $k['id'],
            'mdm_karyawan_id'      => $k['id'],
            'user_id'              => $userByKaryawan->get($k['id']),
            'nama'                 => $k['nama'] ?? $k['name'] ?? '(Tanpa Nama)',
            'email'                => $k['email'] ?? null,
            'unit_id'              => $k['unit_id'] ?? null,
            'unit'                 => $k['unit']['nama_unit'] ?? $k['unit'] ?? null,
            'jabatan'              => $k['jabatan'] ?? $k['role'] ?? null,
            'kategori_kepegawaian' => $k['kategori_kepegawaian'] ?? null,
        ])
        ->sortBy(function ($k) use ($user) {
            $isGuru = strtolower((string) ($k['jabatan'] ?? '')) === 'guru'
                || str_contains(strtolower((string) ($k['kategori_kepegawaian'] ?? '')), 'guru')
                ? 0 : 1;
            $isSameUnit = ($user->unit_id && ($k['unit_id'] ?? null) === $user->unit_id) ? 0 : 1;
            return "{$isGuru}-{$isSameUnit}-" . mb_strtolower($k['nama']);
        })
        ->values();

        // Filter nama jika ada pencarian
        if ($request->filled('q')) {
            $q = mb_strtolower($request->query('q'));
            $result = $result->filter(fn($k) => str_contains(mb_strtolower($k['nama']), $q))->values();
        }

        return response()->json([
            'status' => 'success',
            'data'   => $result,
        ]);
    }

    /**
     * Status koneksi MDM — digunakan frontend untuk tampilkan banner peringatan.
     */
    public function status(): JsonResponse
    {
        $available = $this->mdm->isAvailable();

        return response()->json([
            'status'    => $available ? 'online' : 'offline',
            'available' => $available,
            'message'   => $available
                ? 'Layanan Master Data tersedia.'
                : 'Layanan Master Data sedang tidak dapat dihubungi.',
        ]);
    }

    /**
     * Daftar unit pendidikan dari Master Data Management (MDM).
     */
    public function units(): JsonResponse
    {
        $units = collect($this->mdm->getUnits())->map(fn($u) => [
            'id'             => $u['id'],
            'kode_unit'      => $u['kode_unit'] ?? null,
            'nama_unit'      => $u['nama_unit'] ?? '-',
            'jenjang'        => $u['jenjang'] ?? null,
            'kepala_sekolah' => $u['kepala_sekolah'] ?? null,
            'is_aktif'       => $u['is_aktif'] ?? true,
        ])->values();

        return response()->json([
            'status' => 'success',
            'data'   => $units,
        ]);
    }
}
