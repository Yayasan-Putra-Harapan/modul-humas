<?php

use App\Models\PerencanaanKegiatan;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    (new RoleSeeder())->run();
    (new PermissionSeeder())->run();
    (new RolePermissionSeeder())->run();
    app()[PermissionRegistrar::class]->forgetCachedPermissions();
    Cache::flush();

    config()->set('services.sso.enabled', true);
    config()->set('services.sso.base_url', 'https://sso.putraharapan.my.id');
    config()->set('services.sso.internal_url', 'https://sso.putraharapan.my.id');
    config()->set('services.sso.client_id', 'humas-client-id');
    config()->set('services.sso.client_secret', 'humas-client-secret');
    config()->set('services.sso.redirect_uri', 'https://humas.putraharapan.my.id/auth/callback');
    config()->set('services.sso.frontend_url', 'https://humas.putraharapan.my.id');
});

function base64UrlEncodeTest(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

/**
 * Buat pasangan kunci RSA 2048-bit dan JWKS serta pembuat JWT RS256 untuk simulasi server SSO Yayasan.
 *
 * @return array{privateKey: \OpenSSLAsymmetricKey, jwks: array<string, mixed>, sign: callable}
 */
function createMockSsoKeys(bool $includeKid = false): array
{
    $args = [
        'private_key_bits' => 2048,
        'private_key_type' => OPENSSL_KEYTYPE_RSA,
    ];

    $resource = @openssl_pkey_new($args);
    if ($resource === false) {
        $candidates = array_merge(
            glob('C:/laragon/bin/php/*/extras/ssl/openssl.cnf') ?: [],
            glob('C:/laragon/bin/apache/*/conf/openssl.cnf') ?: []
        );
        foreach ($candidates as $cnf) {
            $resource = @openssl_pkey_new($args + ['config' => $cnf]);
            if ($resource !== false) {
                break;
            }
        }
    }

    if ($resource === false) {
        throw new \RuntimeException('Gagal membuat kunci RSA pengujian OpenSSL: ' . (openssl_error_string() ?: 'unknown'));
    }

    $details = openssl_pkey_get_details($resource);

    $jwk = [
        'kty' => 'RSA',
        'alg' => 'RS256',
        'use' => 'sig',
        'kid' => 'sso-key-1',
        'n'   => base64UrlEncodeTest($details['rsa']['n']),
        'e'   => base64UrlEncodeTest($details['rsa']['e']),
    ];

    $sign = function (array $claims) use ($resource, $includeKid): string {
        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        if ($includeKid) {
            $header['kid'] = 'sso-key-1';
        }

        $h = base64UrlEncodeTest(json_encode($header, JSON_THROW_ON_ERROR));
        $p = base64UrlEncodeTest(json_encode($claims, JSON_THROW_ON_ERROR));
        $sig = '';
        openssl_sign("{$h}.{$p}", $sig, $resource, OPENSSL_ALGO_SHA256);

        return "{$h}.{$p}." . base64UrlEncodeTest($sig);
    };

    return [
        'privateKey' => $resource,
        'jwks'       => ['keys' => [$jwk]],
        'sign'       => $sign,
    ];
}

test('endpoint status sso membaca konfigurasi aktif atau nonaktif', function () {
    $this->getJson('/api/auth/sso/status')
        ->assertOk()
        ->assertJson([
            'enabled' => true,
        ]);

    config()->set('services.sso.client_id', '');
    $this->getJson('/api/auth/sso/status')
        ->assertOk()
        ->assertJson([
            'enabled' => false,
        ]);
});

test('auth redirect membangun url otorisasi oidc dengan state, nonce, scope mdm, dan pkce s256', function () {
    $res = $this->get('/auth/redirect');

    $res->assertRedirect();
    $location = (string) $res->headers->get('Location');
    $parsed = parse_url($location);
    parse_str($parsed['query'] ?? '', $query);

    expect($parsed['scheme'] . '://' . $parsed['host'] . $parsed['path'])
        ->toBe('https://sso.putraharapan.my.id/oauth/authorize');
    expect($query['response_type'] ?? null)->toBe('code');
    expect($query['client_id'] ?? null)->toBe('humas-client-id');
    expect($query['redirect_uri'] ?? null)->toBe('https://humas.putraharapan.my.id/auth/callback');
    expect($query['scope'] ?? null)->toBe('openid profile email mdm');
    expect($query['code_challenge_method'] ?? null)->toBe('S256');
    expect($query['state'] ?? '')->not->toBeEmpty();
    expect($query['nonce'] ?? '')->not->toBeEmpty();
    expect($query['code_challenge'] ?? '')->not->toBeEmpty();
});

test('callback sso tanpa header kid otomatis membuat akun staf_internal dan memberi akses portal guru & pic', function () {
    $sso = createMockSsoKeys(false); // Tanpa kid header sesuai dokumentasi SSO Yayasan

    config()->set('services.mdm.base_url', 'https://mdm.test/api/v1');
    config()->set('services.mdm.token', 'mdm-token');

    $capturedNonce = '';

    Http::fake([
        'https://mdm.test/api/v1/guru*' => Http::response([
            'data' => [
                [
                    'id'       => 88,
                    'nip'      => 'GR-088',
                    'nama'     => 'Ustadzah Aisyah',
                    'email'    => 'aisyah@putraharapan.sch.id',
                    'unit_id'  => 4,
                    'role'     => 'guru',
                    'is_aktif' => true,
                ],
            ],
            'meta' => ['last_page' => 1],
        ], 200),
        'https://mdm.test/api/v1/karyawan*' => Http::response([
            'data' => [],
            'meta' => ['last_page' => 1],
        ], 200),
        'https://sso.putraharapan.my.id/.well-known/jwks.json' => Http::response($sso['jwks'], 200),
        'https://sso.putraharapan.my.id/oauth/token' => function (HttpClientRequest $req) use ($sso, &$capturedNonce) {
            $idToken = ($sso['sign'])([
                'sub'      => '501',
                'iss'      => 'https://sso.putraharapan.my.id',
                'aud'      => 'humas-client-id',
                'exp'      => time() + 900,
                'iat'      => time(),
                'nonce'    => $capturedNonce,
                'name'     => 'Ustadzah Aisyah',
                'email'    => 'aisyah@putraharapan.sch.id',
                'role'     => 'guru',
                'unit_id'  => 4,
                'is_aktif' => true,
            ]);

            return Http::response([
                'token_type'   => 'Bearer',
                'expires_in'   => 900,
                'access_token' => 'sso-access-token-123',
                'id_token'     => $idToken,
            ], 200);
        },
        'https://sso.putraharapan.my.id/oauth/userinfo' => Http::response([
            'sub'      => '501',
            'name'     => 'Ustadzah Aisyah',
            'email'    => 'aisyah@putraharapan.sch.id',
            'role'     => 'guru',
            'roles'    => ['guru'],
            'unit_id'  => 4,
            'is_aktif' => true,
        ], 200),
    ]);

    $redirectRes = $this->get('/auth/redirect');
    parse_str((string) parse_url((string) $redirectRes->headers->get('Location'), PHP_URL_QUERY), $authQuery);
    $capturedNonce = (string) ($authQuery['nonce'] ?? '');

    $callbackRes = $this->get('/auth/callback?code=auth-code-123&state=' . urlencode($authQuery['state']));

    $callbackRes->assertRedirect('https://humas.putraharapan.my.id/portal-internal');
    $this->assertAuthenticated();

    $user = User::where('sso_sub', '501')->first();
    expect($user)->not->toBeNull();
    expect($user->role)->toBe('staf_internal');
    expect($user->hasRole('staf_internal'))->toBeTrue();
    expect($user->mdm_karyawan_id)->toBe(88);
    expect($user->unit_id)->toBe(4);
    expect($user->akses_aktif)->toBeTrue();

    // Guru langsung bisa mengakses Portal Guru & PIC tanpa aktivasi manual Admin Modul
    $this->getJson('/api/portal-internal/ringkasan')
        ->assertOk()
        ->assertJsonStructure(['data' => ['laporan_saya', 'tugas_pic']]);

    // Logout mengembalikan sso_logout_url untuk single logout
    $this->postJson('/logout')
        ->assertOk()
        ->assertJson([
            'sso_logout_url' => 'https://sso.putraharapan.my.id/oauth/logout?client_id=humas-client-id',
        ]);
});

test('callback sso tetap mempertahankan role humas_unit yang sudah diplot admin modul dan menolak state tidak cocok', function () {
    $sso = createMockSsoKeys(true);

    $humasUnit = User::factory()->create([
        'name'                 => 'Humas SMP Lama',
        'email'                => 'humas.smp@putraharapan.sch.id',
        'mdm_karyawan_id'      => 14,
        'unit_id'              => 4,
        'role'                 => 'humas_unit',
        'akses_aktif'          => true,
        'wajib_ganti_password' => false,
    ]);
    $humasUnit->assignRole('humas_unit');

    $capturedNonce = '';

    Http::fake([
        'https://sso.putraharapan.my.id/.well-known/jwks.json' => Http::response($sso['jwks'], 200),
        'https://sso.putraharapan.my.id/oauth/token' => function () use ($sso, &$capturedNonce) {
            return Http::response([
                'access_token' => 'sso-access-humas',
                'id_token'     => ($sso['sign'])([
                    'sub'      => '14',
                    'iss'      => 'https://sso.putraharapan.my.id',
                    'aud'      => 'humas-client-id',
                    'exp'      => time() + 900,
                    'iat'      => time(),
                    'nonce'    => $capturedNonce,
                    'name'     => 'Humas SMP Updated',
                    'email'    => 'humas.smp@putraharapan.sch.id',
                    'role'     => 'staf',
                    'unit_id'  => 4,
                    'is_aktif' => true,
                ]),
            ], 200);
        },
        'https://sso.putraharapan.my.id/oauth/userinfo' => Http::response([], 200),
    ]);

    // State tidak cocok -> ditolak 419
    $this->get('/auth/redirect');
    $this->get('/auth/callback?code=abc&state=ngawur')->assertStatus(419);

    // State valid -> login ke akun humas_unit yang sama tanpa turun ke staf_internal
    $redirectRes = $this->get('/auth/redirect');
    parse_str((string) parse_url((string) $redirectRes->headers->get('Location'), PHP_URL_QUERY), $authQuery);
    $capturedNonce = (string) ($authQuery['nonce'] ?? '');

    $this->get('/auth/callback?code=abc&state=' . urlencode($authQuery['state']))
        ->assertRedirect('https://humas.putraharapan.my.id/');

    $humasUnit->refresh();
    expect($humasUnit->sso_sub)->toBe('14');
    expect($humasUnit->name)->toBe('Humas SMP Updated');
    expect($humasUnit->hasRole('humas_unit'))->toBeTrue();
});

test('callback sso menolak id_token dengan tanda tangan palsu', function () {
    $sso = createMockSsoKeys(false);
    $otherKeys = createMockSsoKeys(false);
    $capturedNonce = '';

    Http::fake([
        'https://sso.putraharapan.my.id/.well-known/jwks.json' => Http::response($sso['jwks'], 200),
        'https://sso.putraharapan.my.id/oauth/token' => function () use ($otherKeys, &$capturedNonce) {
            return Http::response([
                'access_token' => 'tok',
                'id_token'     => ($otherKeys['sign'])([
                    'sub'   => '999',
                    'iss'   => 'https://sso.putraharapan.my.id',
                    'aud'   => 'humas-client-id',
                    'exp'   => time() + 900,
                    'iat'   => time(),
                    'nonce' => $capturedNonce,
                ]),
            ], 200);
        },
    ]);

    $redirectRes = $this->get('/auth/redirect');
    parse_str((string) parse_url((string) $redirectRes->headers->get('Location'), PHP_URL_QUERY), $authQuery);
    $capturedNonce = (string) ($authQuery['nonce'] ?? '');

    $badSigRes = $this->get('/auth/callback?code=abc&state=' . urlencode($authQuery['state']));
    $badSigRes->assertRedirect();
    expect(urldecode((string) $badSigRes->headers->get('Location')))->toContain('Tanda tangan');
    $this->assertGuest();
});

test('callback sso menolak akun yang dinonaktifkan admin modul', function () {
    $sso = createMockSsoKeys(false);
    $capturedNonce = '';

    $disabled = User::factory()->create([
        'email'       => 'nonaktif@putraharapan.sch.id',
        'sso_sub'     => '777',
        'role'        => 'staf_internal',
        'akses_aktif' => false,
    ]);
    $disabled->assignRole('staf_internal');

    Http::fake([
        'https://sso.putraharapan.my.id/.well-known/jwks.json' => Http::response($sso['jwks'], 200),
        'https://sso.putraharapan.my.id/oauth/token' => function () use ($sso, &$capturedNonce) {
            return Http::response([
                'access_token' => 'tok',
                'id_token'     => ($sso['sign'])([
                    'sub'      => '777',
                    'iss'      => 'https://sso.putraharapan.my.id',
                    'aud'      => 'humas-client-id',
                    'exp'      => time() + 900,
                    'iat'      => time(),
                    'nonce'    => $capturedNonce,
                    'email'    => 'nonaktif@putraharapan.sch.id',
                    'is_aktif' => true,
                ]),
            ], 200);
        },
        'https://sso.putraharapan.my.id/oauth/userinfo' => Http::response([], 200),
    ]);

    $redirectRes = $this->get('/auth/redirect');
    parse_str((string) parse_url((string) $redirectRes->headers->get('Location'), PHP_URL_QUERY), $authQuery);
    $capturedNonce = (string) ($authQuery['nonce'] ?? '');

    $disabledRes = $this->get('/auth/callback?code=abc&state=' . urlencode($authQuery['state']));
    $disabledRes->assertRedirect();
    expect(urldecode((string) $disabledRes->headers->get('Location')))->toContain('dinonaktifkan');
    $this->assertGuest();
});

test('penunjukan pic dari mdm otomatis membuatkan akun staf_internal sehingga pic langsung terhubung', function () {
    config()->set('services.mdm.base_url', 'https://mdm.test/api/v1');
    config()->set('services.mdm.token', 'mdm-token');

    Http::fake([
        'https://mdm.test/api/v1/guru*' => Http::response([
            'data' => [
                [
                    'id'       => 301,
                    'nip'      => 'GR-301',
                    'nama'     => 'Pak Bilal',
                    'email'    => 'bilal@putraharapan.sch.id',
                    'unit_id'  => 5,
                    'role'     => 'guru',
                    'is_aktif' => true,
                ],
            ],
            'meta' => ['last_page' => 1],
        ], 200),
        'https://mdm.test/api/v1/karyawan*' => Http::response(['data' => [], 'meta' => ['last_page' => 1]], 200),
    ]);

    $humasSma = User::factory()->create(['unit_id' => 5, 'role' => 'humas_unit', 'akses_aktif' => true]);
    $humasSma->assignRole('humas_unit');
    Sanctum::actingAs($humasSma);

    $kegRes = $this->postJson('/api/perencanaan', [
        'nama_kegiatan'       => 'Seminar Parenting SMA',
        'lingkup'             => 'unit',
        'bidang_humas'        => 'parenting',
        'tanggal_mulai'       => '2026-12-20',
        'pic_mdm_karyawan_id' => 301,
    ])->assertStatus(201);

    $picUser = User::where('mdm_karyawan_id', 301)->first();
    expect($picUser)->not->toBeNull();
    expect($picUser->role)->toBe('staf_internal');
    expect(PerencanaanKegiatan::find($kegRes->json('data.id'))->pic_user_id)->toBe($picUser->id);
});

test('login langsung memakai kredensial mdm otomatis membuatkan akun staf_internal bagi guru/staf aktif', function () {
    config()->set('services.mdm.base_url', 'https://mdm.test/api/v1');
    config()->set('services.mdm.token', 'mdm-token');

    Http::fake([
        'https://mdm.test/api/v1/auth/login' => Http::response([
            'data' => [
                'token' => 'mdm-user-token',
                'user'  => ['id' => 902, 'email' => 'guru.baru@putraharapan.sch.id'],
            ],
        ], 200),
        'https://mdm.test/api/v1/auth/me' => Http::response([
            'data' => [
                'id'          => 902,
                'karyawan_id' => 302,
                'name'        => 'Bu Nadya',
                'email'       => 'guru.baru@putraharapan.sch.id',
                'unit_id'     => 3,
                'is_aktif'    => true,
            ],
        ], 200),
    ]);

    $this->postJson('/login', [
        'login'    => 'guru.baru@putraharapan.sch.id',
        'password' => 'rahasia-mdm',
    ])->assertOk();

    $nadya = User::where('mdm_karyawan_id', 302)->first();
    expect($nadya)->not->toBeNull();
    expect($nadya->role)->toBe('staf_internal');
    expect($nadya->unit_id)->toBe(3);
});
