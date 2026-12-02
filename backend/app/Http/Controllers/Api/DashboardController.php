<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Interaksi;
use App\Models\Masukan;
use App\Models\PerencanaanKegiatan;
use App\Models\Publikasi;
use App\Models\Survei;
use App\Models\SurveiRespon;
use App\Models\User;
use App\Services\MasterDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Menyajikan ringkasan dashboard sesuai role dan cakupan unit (Bab 4.1).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasRole('admin_modul')) {
            $mdm = app(MasterDataService::class);
            $mdmOnline = $mdm->isAvailable();
            $karyawanMdm = $mdmOnline ? $mdm->getKaryawanAktif() : [];
            $unitsMdm = $mdmOnline ? $mdm->getUnits() : [];

            $usersQuery = User::where('role', '!=', 'admin_modul');
            $totalAkun = (clone $usersQuery)->count();
            $akunAktif = (clone $usersQuery)->where('akses_aktif', true)->count();
            $akunNonaktif = (clone $usersQuery)->where('akses_aktif', false)->count();
            $sudahTertautMdm = User::whereNotNull('mdm_karyawan_id')->count();

            $distribusiRole = [
                'humas_unit'     => User::where('role', 'humas_unit')->count(),
                'humas_yayasan'  => User::where('role', 'humas_yayasan')->count(),
                'kepala_sekolah' => User::where('role', 'kepala_sekolah')->count(),
                'ketua_yayasan'  => User::where('role', 'ketua_yayasan')->count(),
                'staf_internal'  => User::where('role', 'staf_internal')->count(),
            ];

            $recentUsers = User::where('role', '!=', 'admin_modul')
                ->latest()
                ->limit(6)
                ->get(['id', 'name', 'email', 'role', 'unit_id', 'mdm_karyawan_id', 'akses_aktif', 'created_at']);

            return response()->json([
                'status'           => 'success',
                'role'             => $user->role,
                'unit_id'          => $user->unit_id,
                'is_yayasan_scope' => false,
                'admin_summary'    => [
                    'mdm_online'           => $mdmOnline,
                    'total_karyawan_mdm'   => count($karyawanMdm),
                    'total_unit_mdm'       => count($unitsMdm),
                    'total_akun_terdaftar' => $totalAkun,
                    'akun_aktif'           => $akunAktif,
                    'akun_nonaktif'        => $akunNonaktif,
                    'belum_punya_akun'     => max(0, count($karyawanMdm) - $sudahTertautMdm),
                    'distribusi_role'      => $distribusiRole,
                    'recent_users'         => $recentUsers,
                ],
            ]);
        }

        if ($user->hasRole('staf_internal')) {
            $picBase = PerencanaanKegiatan::where('pic_user_id', $user->id);

            $totalTugasPic = (clone $picBase)
                ->whereIn('status', ['menunggu_persetujuan', 'disetujui', 'berjalan', 'selesai'])
                ->count();
            $picMenunggu = (clone $picBase)
                ->where('status', 'menunggu_persetujuan')
                ->count();
            $picSiap = (clone $picBase)
                ->whereIn('status', ['disetujui', 'berjalan'])
                ->count();
            $picSelesai = (clone $picBase)
                ->where('status', 'selesai')
                ->count();

            $tugasTerbaru = (clone $picBase)
                ->whereIn('status', ['menunggu_persetujuan', 'disetujui', 'berjalan', 'selesai'])
                ->orderBy('tanggal_mulai')
                ->limit(5)
                ->get([
                    'id',
                    'nama_kegiatan',
                    'lingkup',
                    'unit_pengaju_id',
                    'tanggal_mulai',
                    'tanggal_selesai',
                    'status',
                    'keputusan_evaluasi',
                ]);

            $laporanBase = Masukan::whereHas('interaksi', function ($q) use ($user) {
                $q->where('master_user_id', $user->id);
            });

            return response()->json([
                'status'           => 'success',
                'role'             => $user->role,
                'unit_id'          => $user->unit_id,
                'is_yayasan_scope' => false,
                'pic_summary'      => [
                    'total_tugas_pic'      => $totalTugasPic,
                    'menunggu_persetujuan' => $picMenunggu,
                    'siap_dilaksanakan'    => $picSiap,
                    'selesai'              => $picSelesai,
                    'total_laporan_saya'   => (clone $laporanBase)->count(),
                    'tugas_terbaru'        => $tugasTerbaru,
                ],
            ]);
        }

        $totalInteraksi = Interaksi::forUser($user)->count();
        $masukanBaru = Masukan::forUser($user)->where('status_masukan', 'baru')->count();
        $totalMasukan = Masukan::forUser($user)->count();
        $kegiatanAktif = PerencanaanKegiatan::forUser($user)
            ->whereIn('status', ['menunggu_persetujuan', 'disetujui', 'berjalan'])
            ->count();
        $totalPublikasi = Publikasi::forUser($user)->count();
        $publikasiMenunggu = Publikasi::forUser($user)->where('status_publikasi', 'menunggu_persetujuan')->count();
        $surveiIds = Survei::forUser($user)->pluck('id');
        $totalResponSurvei = SurveiRespon::whereIn('survei_id', $surveiIds)->count();
        $rataRataSurvei = SurveiRespon::whereIn('survei_id', $surveiIds)->whereNotNull('rata_rata_skor')->avg('rata_rata_skor');

        // Ringkasan aktivitas terbaru
        $recentInteraksi = Interaksi::forUser($user)->latest('tanggal_interaksi')->limit(5)->get();
        $recentMasukan = Masukan::forUser($user)->latest()->limit(5)->get();
        $recentKegiatan = PerencanaanKegiatan::forUser($user)->latest()->limit(5)->get();

        return response()->json([
            'status' => 'success',
            'role' => $user->role,
            'unit_id' => $user->unit_id,
            'is_yayasan_scope' => $user->isYayasanScope(),
            'summary' => [
                'total_interaksi' => $totalInteraksi,
                'masukan_baru' => $masukanBaru,
                'total_masukan' => $totalMasukan,
                'kegiatan_aktif' => $kegiatanAktif,
                'total_publikasi' => $totalPublikasi,
                'publikasi_menunggu' => $publikasiMenunggu,
                'total_respon_survei' => $totalResponSurvei,
                'rata_rata_survei' => $rataRataSurvei !== null ? round((float) $rataRataSurvei, 2) : null,
            ],
            'recent' => [
                'interaksi' => $recentInteraksi,
                'masukan' => $recentMasukan,
                'kegiatan' => $recentKegiatan,
            ],
        ]);
    }
}
