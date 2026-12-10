<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\SsoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Throwable;

class SsoController extends Controller
{
    public function __construct(
        private readonly SsoService $sso,
    ) {}

    /**
     * Arahkan browser ke endpoint otorisasi SSO Yayasan Putra Harapan (/oauth/authorize).
     */
    public function redirect(Request $request): RedirectResponse
    {
        if (!$this->sso->isEnabled()) {
            return $this->frontendErrorRedirect('Integrasi SSO Yayasan belum diaktifkan pada server.');
        }

        $state = Str::random(40);
        $nonce = Str::random(40);
        $codeVerifier = Str::random(64);
        $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');

        $request->session()->put('sso_state', $state);
        $request->session()->put('sso_nonce', $nonce);
        $request->session()->put('sso_code_verifier', $codeVerifier);

        $intended = $request->query('redirect');
        if (is_string($intended) && str_starts_with($intended, '/') && !str_starts_with($intended, '//')) {
            $request->session()->put('sso_intended', $intended);
        }

        return redirect()->away(
            $this->sso->buildAuthorizeUrl($state, $nonce, $codeChallenge)
        );
    }

    /**
     * Callback OIDC dari portal SSO: validasi state, tukar code, verifikasi id_token (RS256),
     * sinkronkan/buat otomatis user staf_internal, lalu masuk ke sesi Modul Humas.
     */
    public function callback(Request $request): RedirectResponse
    {
        if (!$this->sso->isEnabled()) {
            return $this->frontendErrorRedirect('Integrasi SSO Yayasan belum diaktifkan pada server.');
        }

        if ($request->filled('error')) {
            $desc = (string) $request->input('error_description', 'Login SSO dibatalkan atau ditolak.');
            return $this->frontendErrorRedirect($desc);
        }

        // Handle return dari logout SSO bila post_logout_redirect_uri diarahkan ke /auth/callback
        if (!$request->has('code') && !$request->has('state')) {
            return redirect()->away($this->sso->frontendUrl() . '/login');
        }

        $expectedState = (string) $request->session()->pull('sso_state', '');
        $providedState = (string) $request->input('state', '');
        abort_if(
            $expectedState === '' || $providedState === '' || !hash_equals($expectedState, $providedState),
            419,
            'State SSO tidak cocok.'
        );

        $expectedNonce = (string) $request->session()->pull('sso_nonce', '');
        $codeVerifier = $request->session()->pull('sso_code_verifier');

        $code = (string) $request->input('code', '');
        if ($code === '') {
            return $this->frontendErrorRedirect('Kode otorisasi SSO tidak ditemukan.');
        }

        try {
            $tokens = $this->sso->exchangeCode($code, is_string($codeVerifier) ? $codeVerifier : null);
            $idClaims = $this->sso->verifyIdToken((string) $tokens['id_token'], $expectedNonce !== '' ? $expectedNonce : null);
            $userInfo = $this->sso->fetchUserInfo((string) ($tokens['access_token'] ?? ''));

            $claims = array_merge($idClaims, array_filter($userInfo, fn ($v) => $v !== null));
            $claims['sub'] = $idClaims['sub'];

            $user = $this->sso->findOrProvisionFromClaims($claims);

            Auth::guard('web')->login($user, true);
            $request->session()->regenerate();
            $request->session()->put('sso_logged_in', true);

            $intended = $request->session()->pull('sso_intended');
            $targetPath = (is_string($intended) && str_starts_with($intended, '/') && !str_starts_with($intended, '//'))
                ? $intended
                : ($user->hasRole('staf_internal') ? '/portal-internal' : '/');

            return redirect()->away($this->sso->frontendUrl() . $targetPath);
        } catch (Throwable $e) {
            report($e);

            return $this->frontendErrorRedirect(
                $e instanceof \RuntimeException
                    ? $e->getMessage()
                    : 'Gagal memproses login SSO Yayasan.'
            );
        }
    }

    private function frontendErrorRedirect(string $message): RedirectResponse
    {
        $url = $this->sso->frontendUrl() . '/login?' . http_build_query([
            'sso_error' => $message,
        ], '', '&', PHP_QUERY_RFC3986);

        return redirect()->away($url);
    }
}
