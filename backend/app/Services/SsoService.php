<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SsoService
{
    public function __construct(
        private readonly MasterDataService $masterData,
    ) {}

    /**
     * Periksa apakah integrasi OIDC SSO Yayasan telah dikonfigurasi dan aktif.
     */
    public function isEnabled(): bool
    {
        $explicit = config('services.sso.enabled');
        if ($explicit !== null && $explicit !== '' && !filter_var($explicit, FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        return $this->baseUrl() !== ''
            && $this->clientId() !== ''
            && $this->clientSecret() !== '';
    }

    public function baseUrl(): string
    {
        return rtrim((string) config('services.sso.base_url', 'https://sso.putraharapan.my.id'), '/');
    }

    public function internalUrl(): string
    {
        $internal = trim((string) config('services.sso.internal_url', ''));

        return $internal !== '' ? rtrim($internal, '/') : $this->baseUrl();
    }

    public function clientId(): string
    {
        return trim((string) config('services.sso.client_id', ''));
    }

    public function clientSecret(): string
    {
        return trim((string) config('services.sso.client_secret', ''));
    }

    public function redirectUri(): string
    {
        return trim((string) config('services.sso.redirect_uri', ''));
    }

    public function frontendUrl(): string
    {
        return rtrim((string) config('services.sso.frontend_url', 'http://localhost:3000'), '/');
    }

    /**
     * Bangun URL otorisasi OIDC (/oauth/authorize) beserta state, nonce, dan PKCE S256.
     */
    public function buildAuthorizeUrl(string $state, string $nonce, string $codeChallenge): string
    {
        $query = http_build_query([
            'response_type'         => 'code',
            'client_id'             => $this->clientId(),
            'redirect_uri'          => $this->redirectUri(),
            'scope'                 => 'openid profile email mdm',
            'state'                 => $state,
            'nonce'                 => $nonce,
            'code_challenge'        => $codeChallenge,
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);

        return $this->baseUrl() . '/oauth/authorize?' . $query;
    }

    /**
     * Bangun URL RP-Initiated Logout (/oauth/logout) di portal SSO.
     */
    public function buildLogoutUrl(): ?string
    {
        if (!$this->isEnabled()) {
            return null;
        }

        return $this->baseUrl() . '/oauth/logout?' . http_build_query([
            'client_id' => $this->clientId(),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Tukar authorization code dengan token (access_token, refresh_token, id_token).
     *
     * @return array<string, mixed>
     */
    public function exchangeCode(string $code, ?string $codeVerifier = null): array
    {
        $payload = [
            'grant_type'    => 'authorization_code',
            'client_id'     => $this->clientId(),
            'client_secret' => $this->clientSecret(),
            'redirect_uri'  => $this->redirectUri(),
            'code'          => $code,
        ];

        if ($codeVerifier) {
            $payload['code_verifier'] = $codeVerifier;
        }

        $response = Http::asForm()
            ->acceptJson()
            ->timeout(15)
            ->post($this->internalUrl() . '/oauth/token', $payload);

        if (!$response->successful()) {
            $desc = $response->json('error_description') ?: $response->json('message') ?: 'Penukaran kode SSO gagal.';
            throw new RuntimeException((string) $desc);
        }

        $data = $response->json();
        if (!is_array($data) || empty($data['id_token'])) {
            throw new RuntimeException('Respons token SSO tidak memuat id_token yang valid.');
        }

        return $data;
    }

    /**
     * Verifikasi tanda tangan RS256 dan klaim wajib (iss, aud, exp, iat, nonce) pada id_token.
     * Menangani header JWT tanpa kid dengan fallback ke kunci pertama pada JWKS.
     *
     * @return array<string, mixed>
     */
    public function verifyIdToken(string $idToken, ?string $expectedNonce = null): array
    {
        $parts = explode('.', $idToken);
        if (count($parts) !== 3) {
            throw new RuntimeException('Format id_token SSO tidak valid.');
        }

        [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;
        $header = json_decode($this->base64UrlDecode($encodedHeader), true);
        $claims = json_decode($this->base64UrlDecode($encodedPayload), true);
        $signature = $this->base64UrlDecode($encodedSignature);

        if (!is_array($header) || !is_array($claims) || $signature === '') {
            throw new RuntimeException('Isi id_token SSO tidak dapat dibaca.');
        }

        if (($header['alg'] ?? null) !== 'RS256') {
            throw new RuntimeException('Algoritma id_token SSO harus RS256.');
        }

        $signingInput = $encodedHeader . '.' . $encodedPayload;
        $kid = isset($header['kid']) && is_string($header['kid']) ? $header['kid'] : null;

        if (!$this->verifySignatureWithJwks($signingInput, $signature, $kid, false)) {
            // Segarkan cache JWKS sekali jika terjadi rotasi kunci di server SSO
            if (!$this->verifySignatureWithJwks($signingInput, $signature, $kid, true)) {
                throw new RuntimeException('Tanda tangan id_token SSO tidak valid.');
            }
        }

        $expectedIssuer = $this->baseUrl();
        $actualIssuer = rtrim((string) ($claims['iss'] ?? ''), '/');
        if ($actualIssuer === '' || $actualIssuer !== $expectedIssuer) {
            throw new RuntimeException('Issuer id_token SSO tidak sesuai.');
        }

        $aud = $claims['aud'] ?? null;
        $audValid = is_array($aud)
            ? in_array($this->clientId(), $aud, true)
            : ((string) $aud === $this->clientId());
        if (!$audValid) {
            throw new RuntimeException('Audience id_token SSO tidak sesuai.');
        }

        $now = time();
        $exp = isset($claims['exp']) ? (int) $claims['exp'] : 0;
        if ($exp <= $now - 60) {
            throw new RuntimeException('Sesi id_token SSO telah kedaluwarsa.');
        }

        if (isset($claims['iat']) && (int) $claims['iat'] > $now + 300) {
            throw new RuntimeException('Waktu penerbitan id_token SSO tidak wajar.');
        }

        if ($expectedNonce !== null && $expectedNonce !== '') {
            $actualNonce = (string) ($claims['nonce'] ?? '');
            if ($actualNonce === '' || !hash_equals($expectedNonce, $actualNonce)) {
                throw new RuntimeException('Nonce id_token SSO tidak cocok.');
            }
        }

        if (empty($claims['sub'])) {
            throw new RuntimeException('Klaim sub tidak ditemukan pada id_token SSO.');
        }

        return $claims;
    }

    /**
     * Ambil klaim tambahan dari /oauth/userinfo (best-effort) untuk melengkapi id_token.
     *
     * @return array<string, mixed>
     */
    public function fetchUserInfo(string $accessToken): array
    {
        if ($accessToken === '') {
            return [];
        }

        try {
            $response = Http::acceptJson()
                ->withToken($accessToken)
                ->timeout(10)
                ->get($this->internalUrl() . '/oauth/userinfo');

            if ($response->successful() && is_array($response->json())) {
                return $response->json();
            }
        } catch (\Throwable) {
            // Gunakan klaim id_token jika userinfo tidak terjangkau
        }

        return [];
    }

    /**
     * Temukan akun lokal Modul Humas berdasarkan klaim SSO, atau buat otomatis sebagai staf_internal
     * agar guru/staf aktif MDM langsung bisa mengakses Portal Guru & PIC tanpa registrasi manual.
     *
     * @param  array<string, mixed>  $claims
     */
    public function findOrProvisionFromClaims(array $claims): User
    {
        $sub = trim((string) ($claims['sub'] ?? ''));
        if ($sub === '') {
            throw new RuntimeException('Identitas SSO (sub) tidak valid.');
        }

        if (array_key_exists('is_aktif', $claims) && !$claims['is_aktif']) {
            throw new RuntimeException('Akun Anda tidak aktif di Master Data / SSO.');
        }

        $email = isset($claims['email']) && is_string($claims['email']) && trim($claims['email']) !== ''
            ? trim($claims['email'])
            : null;
        $username = isset($claims['username']) && is_string($claims['username']) && trim($claims['username']) !== ''
            ? trim($claims['username'])
            : null;
        $name = trim((string) ($claims['name'] ?? $claims['nickname'] ?? $username ?? 'Pengguna SSO')) ?: 'Pengguna SSO';
        $claimUnitId = isset($claims['unit_id']) && is_numeric($claims['unit_id'])
            ? (int) $claims['unit_id']
            : null;

        $user = User::where('sso_sub', $sub)->first();

        if (!$user && $email) {
            $user = User::whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->first();
        }

        $matchedKaryawan = null;
        if (!$user || !$user->mdm_karyawan_id || $claimUnitId === null) {
            $matchedKaryawan = $this->findMatchingMdmKaryawan($email, $username);
        }

        $matchedKaryawanId = isset($matchedKaryawan['id']) ? (int) $matchedKaryawan['id'] : null;

        if (!$user && $matchedKaryawanId) {
            $user = User::where('mdm_karyawan_id', $matchedKaryawanId)->first();
        }

        if ($user) {
            if (!$user->akses_aktif) {
                throw new RuntimeException('Akses Anda ke Modul Humas dinonaktifkan oleh Admin Modul.');
            }

            return DB::transaction(function () use ($user, $sub, $name, $email, $claimUnitId, $matchedKaryawan, $matchedKaryawanId) {
                $updates = ['name' => $name];

                if ($user->sso_sub !== $sub && !User::where('sso_sub', $sub)->where('id', '!=', $user->id)->exists()) {
                    $updates['sso_sub'] = $sub;
                }

                if ($email && strcasecmp($user->email, $email) !== 0 && !User::whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->where('id', '!=', $user->id)->exists()) {
                    $updates['email'] = $email;
                }

                if (!$user->mdm_karyawan_id && $matchedKaryawanId && !User::where('mdm_karyawan_id', $matchedKaryawanId)->exists()) {
                    $updates['mdm_karyawan_id'] = $matchedKaryawanId;
                }

                $resolvedUnitId = $claimUnitId ?? (isset($matchedKaryawan['unit_id']) ? (int) $matchedKaryawan['unit_id'] : null);
                if ($resolvedUnitId !== null && $user->unit_id === null && !in_array($user->role, ['admin_modul', 'humas_yayasan', 'ketua_yayasan'], true)) {
                    $updates['unit_id'] = $resolvedUnitId;
                }

                if ($user->getRoleNames()->isEmpty()) {
                    $updates['role'] = 'staf_internal';
                    $user->update($updates);
                    $user->assignRole('staf_internal');
                } else {
                    $user->update($updates);
                }

                return $user->fresh();
            });
        }

        $resolvedUnitId = $claimUnitId ?? (isset($matchedKaryawan['unit_id']) ? (int) $matchedKaryawan['unit_id'] : null);

        return DB::transaction(function () use ($sub, $name, $email, $matchedKaryawanId, $resolvedUnitId) {
            $safeKaryawanId = ($matchedKaryawanId && !User::where('mdm_karyawan_id', $matchedKaryawanId)->exists())
                ? $matchedKaryawanId
                : null;

            $user = User::create([
                'name'                 => $name,
                'email'                => $email ?: ($sub . '@sso.local'),
                'password'             => null,
                'sso_sub'              => $sub,
                'mdm_karyawan_id'      => $safeKaryawanId,
                'unit_id'              => $resolvedUnitId,
                'role'                 => 'staf_internal',
                'wajib_ganti_password' => false,
                'akses_aktif'          => true,
            ]);

            $user->assignRole('staf_internal');

            return $user;
        });
    }

    /**
     * Sediakan akun staf_internal otomatis dari profil/data karyawan MDM
     * (dipakai saat login MDM langsung maupun saat penunjukan PIC kegiatan).
     *
     * @param  array<string, mixed>  $karyawanData
     */
    public function provisionInternalStaffFromMdm(array $karyawanData, int $karyawanId): User
    {
        $existing = User::where('mdm_karyawan_id', $karyawanId)->first();
        if ($existing) {
            return $existing;
        }

        $rawEmail = $karyawanData['email']
            ?? $karyawanData['karyawan']['email']
            ?? $karyawanData['guru']['email']
            ?? null;
        $email = is_string($rawEmail) && trim($rawEmail) !== ''
            ? trim($rawEmail)
            : null;

        if ($email) {
            $byEmail = User::whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->first();
            if ($byEmail) {
                if (!$byEmail->mdm_karyawan_id) {
                    $byEmail->update(['mdm_karyawan_id' => $karyawanId]);
                }

                return $byEmail->fresh();
            }
        }

        $nama = trim((string) (
            $karyawanData['nama']
            ?? $karyawanData['name']
            ?? $karyawanData['karyawan']['nama']
            ?? $karyawanData['guru']['nama']
            ?? "Staf #{$karyawanId}"
        )) ?: "Staf #{$karyawanId}";

        $unitId = $karyawanData['unit_id']
            ?? $karyawanData['karyawan']['unit_id']
            ?? $karyawanData['guru']['unit_id']
            ?? null;

        return DB::transaction(function () use ($karyawanId, $nama, $email, $unitId) {
            $user = User::create([
                'name'                 => $nama,
                'email'                => $email ?: "karyawan-{$karyawanId}@mdm.local",
                'password'             => null,
                'mdm_karyawan_id'      => $karyawanId,
                'unit_id'              => is_numeric($unitId) ? (int) $unitId : null,
                'role'                 => 'staf_internal',
                'wajib_ganti_password' => false,
                'akses_aktif'          => true,
            ]);

            $user->assignRole('staf_internal');

            return $user;
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findMatchingMdmKaryawan(?string $email, ?string $username): ?array
    {
        if (!$email && !$username) {
            return null;
        }

        try {
            $list = collect($this->masterData->getKaryawanAktif());

            if ($email) {
                $byEmail = $list->first(
                    fn ($item) => !empty($item['email']) && strcasecmp((string) $item['email'], $email) === 0
                );
                if ($byEmail) {
                    return $byEmail;
                }
            }

            if ($username) {
                return $list->first(
                    fn ($item) => !empty($item['nip']) && strcasecmp((string) $item['nip'], $username) === 0
                );
            }
        } catch (\Throwable) {
            // MDM sedang tidak tersedia tidak boleh menggagalkan login SSO
        }

        return null;
    }

    private function verifySignatureWithJwks(string $signingInput, string $signature, ?string $kid, bool $forceRefresh): bool
    {
        $cacheKey = 'sso:jwks:' . md5($this->internalUrl());
        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        $jwks = Cache::remember($cacheKey, 3600, function () {
            $response = Http::acceptJson()
                ->timeout(10)
                ->get($this->internalUrl() . '/.well-known/jwks.json');

            return $response->successful() ? $response->json() : null;
        });

        $keys = is_array($jwks['keys'] ?? null) ? $jwks['keys'] : [];
        if ($keys === []) {
            if ($forceRefresh) {
                return false;
            }
            Cache::forget($cacheKey);

            return false;
        }

        $selectedJwk = null;
        if ($kid !== null && $kid !== '') {
            foreach ($keys as $jwk) {
                if (($jwk['kid'] ?? null) === $kid) {
                    $selectedJwk = $jwk;
                    break;
                }
            }
        }

        if ($selectedJwk === null) {
            $selectedJwk = $keys[0];
        }

        $pem = $this->jwkToPem($selectedJwk);
        if (!$pem) {
            return false;
        }

        return openssl_verify($signingInput, $signature, $pem, OPENSSL_ALGO_SHA256) === 1;
    }

    /**
     * Konversi JWK RSA (n, e) menjadi format SubjectPublicKeyInfo PEM standar.
     *
     * @param  array<string, mixed>  $jwk
     */
    private function jwkToPem(array $jwk): ?string
    {
        if (($jwk['kty'] ?? null) !== 'RSA' || empty($jwk['n']) || empty($jwk['e'])) {
            return null;
        }

        $modulus = $this->base64UrlDecode((string) $jwk['n']);
        $exponent = $this->base64UrlDecode((string) $jwk['e']);
        if ($modulus === '' || $exponent === '') {
            return null;
        }

        $rsaPublicKey = $this->derSequence(
            $this->derInteger($modulus) . $this->derInteger($exponent)
        );

        // AlgorithmIdentifier: rsaEncryption (1.2.840.113549.1.1.1) + NULL
        $algorithmIdentifier = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
        $subjectPublicKey = "\x03" . $this->derLength(1 + strlen($rsaPublicKey)) . "\x00" . $rsaPublicKey;
        $spki = $this->derSequence($algorithmIdentifier . $subjectPublicKey);

        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($spki), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }

    private function derInteger(string $unsignedBytes): string
    {
        $trimmed = ltrim($unsignedBytes, "\x00");
        if ($trimmed === '') {
            $trimmed = "\x00";
        }

        if ((ord($trimmed[0]) & 0x80) !== 0) {
            $trimmed = "\x00" . $trimmed;
        }

        return "\x02" . $this->derLength(strlen($trimmed)) . $trimmed;
    }

    private function derSequence(string $content): string
    {
        return "\x30" . $this->derLength(strlen($content)) . $content;
    }

    private function derLength(int $length): string
    {
        if ($length < 128) {
            return chr($length);
        }

        $bytes = '';
        $temp = $length;
        while ($temp > 0) {
            $bytes = chr($temp & 0xff) . $bytes;
            $temp >>= 8;
        }

        return chr(0x80 | strlen($bytes)) . $bytes;
    }

    private function base64UrlDecode(string $value): string
    {
        $remainder = strlen($value) % 4;
        if ($remainder > 0) {
            $value .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        return $decoded === false ? '' : $decoded;
    }
}
