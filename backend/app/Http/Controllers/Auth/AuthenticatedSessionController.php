<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\MdmAuthService;
use App\Services\SsoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class AuthenticatedSessionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(
        LoginRequest $request,
        MdmAuthService $mdmAuth,
        SsoService $sso
    ): JsonResponse|RedirectResponse {
        $request->ensureIsNotRateLimited();

        $login = trim($request->input('login'));
        $password = $request->input('password');

        // 1. Periksa apakah akun merupakan Admin Modul lokal.
        $admin = User::where('email', $login)
            ->get()
            ->first(fn (User $user) => $user->hasRole('admin_modul'));

        if ($admin) {
            if (
                !$admin->akses_aktif ||
                !Hash::check($password, $admin->password)
            ) {
                RateLimiter::hit($request->throttleKey());

                throw ValidationException::withMessages([
                    'login' => 'Username atau password tidak sesuai.',
                ]);
            }

            RateLimiter::clear($request->throttleKey());

            Auth::guard('web')->login($admin);
            $request->session()->regenerate();

            return $this->authenticatedResponse($request);
        }

        // 2. Login akun karyawan melalui SSO Master Data Management (MDM).
        $mdmToken = null;

        try {
            $result = $mdmAuth->login($login, $password);
            $mdmToken = $result['token'];

            // Ambil profil terbaru dari MDM.
            $profile = $mdmAuth->me($mdmToken);

            $karyawanId = $profile['karyawan_id']
                ?? $profile['guru_id']
                ?? $profile['karyawan']['id']
                ?? $profile['guru']['id']
                ?? null;

            if (!$karyawanId) {
                throw new \RuntimeException('Profil MDM tidak memiliki ID pegawai/guru.');
            }

            // Pastikan akun dan data karyawan/guru masih aktif.
            if (
                (array_key_exists('is_aktif', $profile) && !$profile['is_aktif']) ||
                (
                    isset($profile['karyawan']['is_aktif']) &&
                    !$profile['karyawan']['is_aktif']
                ) ||
                (
                    isset($profile['guru']['is_aktif']) &&
                    !$profile['guru']['is_aktif']
                )
            ) {
                throw new \RuntimeException('Akun MDM tidak aktif.');
            }

            // Cocokkan ID karyawan MDM dengan akun lokal Modul Humas; guru/staf aktif otomatis mendapat akses Portal Guru & PIC.
            $user = User::where('mdm_karyawan_id', $karyawanId)->first();

            if (!$user) {
                $user = $sso->provisionInternalStaffFromMdm($profile, (int) $karyawanId);
            }

            if (!$user->akses_aktif || $user->getRoleNames()->isEmpty()) {
                throw new \RuntimeException('Akses Anda ke Modul Humas dinonaktifkan oleh Admin Modul.');
            }

            // Login berhasil: simpan token MDM di session Laravel.
            Auth::guard('web')->login($user);

            $request->session()->put('mdm_access_token', $mdmToken);
            $request->session()->regenerate();

            RateLimiter::clear($request->throttleKey());

            return $this->authenticatedResponse($request);

        } catch (Throwable $e) {
            // Jika token MDM sudah diperoleh, cabut kembali saat login gagal.
            if ($mdmToken) {
                try {
                    $mdmAuth->logout($mdmToken);
                } catch (Throwable $logoutError) {
                    // Tetap lanjutkan penanganan kegagalan login.
                }
            }

            RateLimiter::hit($request->throttleKey());

            throw ValidationException::withMessages([
                'login' => $e instanceof \RuntimeException
                    ? $e->getMessage()
                    : 'Gagal menghubungi server autentikasi MDM.',
            ]);
        }
    }

    private function authenticatedResponse(
        Request $request
    ): JsonResponse|RedirectResponse {
        $user = $request->user();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Login berhasil.',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'roles' => $user->getRoleNames(),
                    'wajib_ganti_password' => (bool) $user->wajib_ganti_password,
                ],
            ]);
        }

        return redirect()->intended(route('dashboard', absolute: false));
    }

    public function destroy(
        Request $request,
        MdmAuthService $mdmAuth,
        SsoService $sso
    ): JsonResponse|RedirectResponse {
        $wasSsoLogin = (bool) $request->session()->get('sso_logged_in', false);

        // Logout dari MDM jika pengguna menggunakan akun MDM.
        $mdmToken = $request->session()->get('mdm_access_token');

        if ($mdmToken) {
            try {
                $mdmAuth->logout($mdmToken);
            } catch (Throwable $e) {
                // Logout lokal tetap dilakukan jika MDM tidak merespons.
            }
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json([
                'message'        => 'Logout berhasil.',
                'sso_logout_url' => $wasSsoLogin ? $sso->buildLogoutUrl() : null,
            ]);
        }

        return redirect('/');
    }
}
