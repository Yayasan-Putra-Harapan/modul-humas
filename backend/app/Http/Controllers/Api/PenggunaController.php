<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MasterDataService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PenggunaController extends Controller
{
    protected MasterDataService $masterData;

    public function __construct(MasterDataService $masterData)
    {
        $this->masterData = $masterData;
    }

    /**
     * Mengambil daftar karyawan aktif dari MDM.
     */
    public function karyawanAktif()
    {
        try {
            $data = $this->masterData->getKaryawanAktif();

            $akunTerdaftar = User::whereNotNull('mdm_karyawan_id')
                ->get()
                ->keyBy('mdm_karyawan_id');

            $karyawan = collect($data)->map(function ($item) use ($akunTerdaftar) {
                $akun = $akunTerdaftar->get($item['id']);

                return [
                    'id' => $item['id'],
                    'nip' => $item['nip'] ?? null,
                    'nama' => $item['nama'],
                    'email' => $item['email'] ?? null,
                    'unit_id' => $item['unit_id'] ?? null,
                    'unit' => $item['unit']['nama_unit'] ?? null,
                    'jabatan' => $item['role'] ?? null,
                    'roles' => $item['roles'] ?? array_values(array_filter([$item['role'] ?? null])),
                    'kategori_kepegawaian' => $item['kategori_kepegawaian'] ?? (($item['role'] ?? null) === 'guru' ? 'Guru' : 'Karyawan / Staf'),
                    'sumber_mdm' => $item['sumber_mdm'] ?? 'karyawan',
                    'is_aktif' => $item['is_aktif'] ?? false,
                    'sudah_memiliki_akun' => (bool) $akun,
                    'user_id' => $akun?->id,
                    'role_humas' => $akun?->role,
                    'akses_aktif' => $akun ? (bool) $akun->akses_aktif : false,
                ];
            })->values();

            return response()->json([
                'success' => true,
                'data' => $karyawan,
            ]);

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data karyawan dari MDM.',
            ], 502);
        }
    }

    /**
     * Membuat akun pengguna Modul Humas.
     */
    public function buatAkun(Request $request)
    {
        $validated = $request->validate([
            'mdm_karyawan_id' => [
                'required',
                'integer',
                'unique:users,mdm_karyawan_id',
            ],

            'role' => [
                'required',
                'string',
                Rule::in([
                    'humas_yayasan',
                    'humas_unit',
                    'kepala_sekolah',
                    'ketua_yayasan',
                    'staf_internal',
                ]),
            ],
        ]);

        try {
            // Mengambil data karyawan langsung dari MDM.
            $dataKaryawan = collect(
                $this->masterData->getKaryawanAktif()
            )->firstWhere('id', $validated['mdm_karyawan_id']);

            if (!$dataKaryawan || !($dataKaryawan['is_aktif'] ?? false)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Karyawan tidak ditemukan atau tidak aktif di MDM.',
                ], 422);
            }

            if (empty($dataKaryawan['email'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Karyawan belum memiliki email di MDM.',
                ], 422);
            }

            if (User::where('email', $dataKaryawan['email'])->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Email tersebut sudah digunakan.',
                ], 422);
            }

            /*
             * Penentuan role:
             * Role struktural mengikuti MDM.
             * Role Humas dipilih oleh Admin Modul.
             */
            $roleMdm = $dataKaryawan['role'] ?? null;

            if (in_array($roleMdm, [
                'kepala_sekolah',
                'ketua_yayasan',
            ], true)) {
                $roleAkun = $roleMdm;
            } else {
                if (!in_array($validated['role'], [
                    'humas_unit',
                    'humas_yayasan',
                    'staf_internal',
                ], true)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Role struktural hanya dapat ditentukan berdasarkan data MDM.',
                    ], 422);
                }

                $roleAkun = $validated['role'];
            }

            // Menentukan cakupan unit.
            if (in_array($roleAkun, [
                'humas_yayasan',
                'ketua_yayasan',
            ], true)) {
                $unitId = null;
            } else {
                $unitId = $dataKaryawan['unit_id'] ?? null;
            }

            if (
                in_array($roleAkun, [
                    'humas_unit',
                    'kepala_sekolah',
                    'staf_internal',
                ], true) &&
                !$unitId
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data unit karyawan belum tersedia di MDM.',
                ], 422);
            }

            // Membuat akun dan menetapkan role dalam satu transaksi.
            $user = DB::transaction(function () use (
                $dataKaryawan,
                $unitId,
                $roleAkun
            ) {
                $passwordAcak = Str::random(64);

                $user = User::create([
                    'name' => $dataKaryawan['nama'],
                    'email' => $dataKaryawan['email'],
                    'password' => Hash::make($passwordAcak),
                    'mdm_karyawan_id' => $dataKaryawan['id'],
                    'unit_id' => $unitId,
                    'role' => $roleAkun,
                    'wajib_ganti_password' => false,
                    'akses_aktif' => true,
                ]);

                $user->assignRole($roleAkun);

                return $user;
            });

            return response()->json([
                'success' => true,
                'message' => 'Akun Modul Humas berhasil dibuat.',
                'data' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'mdm_karyawan_id' => $user->mdm_karyawan_id,
                    'unit_id' => $user->unit_id,
                    'role' => $roleAkun,
                    'akses_aktif' => $user->akses_aktif,
                ],
            ], 201);

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat akun pengguna.',
            ], 500);
        }
    }

    /**
     * Mengubah role pengguna Modul Humas (misal: Guru/Staf ditunjuk menjadi Humas Unit).
     */
    public function ubahRole(Request $request, User $user)
    {
        if ($user->hasRole('admin_modul')) {
            return response()->json([
                'success' => false,
                'message' => 'Role Admin Modul tidak dapat diubah.',
            ], 422);
        }

        $validated = $request->validate([
            'role' => [
                'required',
                'string',
                Rule::in([
                    'humas_yayasan',
                    'humas_unit',
                    'kepala_sekolah',
                    'ketua_yayasan',
                    'staf_internal',
                ]),
            ],
        ]);

        // Role struktural (Kepala Sekolah / Ketua Yayasan) harus sesuai jabatan pada MDM
        $karyawan = null;
        if (in_array($validated['role'], ['kepala_sekolah', 'ketua_yayasan'], true)) {
            if (!$user->mdm_karyawan_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Role struktural hanya dapat diberikan kepada akun yang tertaut ke MDM.',
                ], 422);
            }

            $karyawan = $this->masterData->findKaryawan((int) $user->mdm_karyawan_id);
            if (!$karyawan || ($karyawan['role'] ?? null) !== $validated['role']) {
                return response()->json([
                    'success' => false,
                    'message' => 'Role struktural hanya dapat ditentukan sesuai jabatan pada data MDM.',
                ], 422);
            }
        }

        // Ambil unit_id terbaru dari MDM untuk role cakupan unit bila sebelumnya null
        $unitId = $user->unit_id;
        if (in_array($validated['role'], ['humas_unit', 'kepala_sekolah', 'staf_internal'], true)) {
            if (!$unitId && $user->mdm_karyawan_id) {
                $karyawan ??= $this->masterData->findKaryawan((int) $user->mdm_karyawan_id);
                $unitId = $karyawan['unit_id'] ?? null;
            }
            if (!$unitId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unit karyawan belum tersedia di MDM untuk role tingkat unit.',
                ], 422);
            }
        } else {
            $unitId = null;
        }

        DB::transaction(function () use ($user, $validated, $unitId) {
            $user->update([
                'role'    => $validated['role'],
                'unit_id' => $unitId,
            ]);
            $user->syncRoles([$validated['role']]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Role pengguna berhasil diperbarui.',
            'data'    => $user->fresh(),
        ]);
    }

    /**
     * Mengaktifkan atau menonaktifkan akses login pengguna di Modul Humas.
     */
    public function toggleAkses(User $user)
    {
        if ($user->hasRole('admin_modul')) {
            return response()->json([
                'success' => false,
                'message' => 'Akses Admin Modul tidak dapat dinonaktifkan.',
            ], 422);
        }

        $user->update([
            'akses_aktif' => !$user->akses_aktif,
        ]);

        if (!$user->akses_aktif) {
            $user->tokens()->delete();
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
        }

        return response()->json([
            'success' => true,
            'message' => $user->akses_aktif
                ? 'Akses pengguna berhasil diaktifkan.'
                : 'Akses pengguna berhasil dinonaktifkan.',
            'data'    => [
                'id'          => $user->id,
                'akses_aktif' => (bool) $user->akses_aktif,
            ],
        ]);
    }
}
