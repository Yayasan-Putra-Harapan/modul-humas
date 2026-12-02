<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class MdmAuthService
{
    private function url(string $endpoint): string
    {
        return rtrim(config('services.mdm.base_url'), '/')
            . '/' . ltrim($endpoint, '/');
    }

    /**
     * Login pengguna melalui MDM.
     */
    public function login(string $login, string $password): array
    {
        $response = Http::acceptJson()
            ->asJson()
            ->timeout(15)
            ->post($this->url('auth/login'), [
                'login' => $login,
                'password' => $password,
                'device_name' => 'Modul Humas',
            ]);

        if (!$response->successful()) {
            $mdmMessage = $response->json('message');

            throw new RuntimeException(
                is_string($mdmMessage) && $mdmMessage !== ''
                    ? "Autentikasi MDM gagal: {$mdmMessage}"
                    : 'Username atau password MDM tidak sesuai.'
            );
        }

        $data = $response->json('data');

        if (
            !is_array($data) ||
            empty($data['token']) ||
            empty($data['user'])
        ) {
            throw new RuntimeException(
                'Respons autentikasi MDM tidak valid.'
            );
        }

        return [
            'token' => $data['token'],
            'user' => $data['user'],
        ];
    }

    /**
     * Mengambil profil pengguna berdasarkan token.
     */
    public function me(string $token): array
    {
        $response = Http::acceptJson()
            ->withToken($token)
            ->timeout(15)
            ->get($this->url('auth/me'));

        if (!$response->successful()) {
            throw new RuntimeException(
                'Gagal mengambil profil pengguna dari MDM.'
            );
        }

        $user = $response->json('data');

        if (!is_array($user) || !isset($user['id'])) {
            throw new RuntimeException(
                'Data profil MDM tidak valid.'
            );
        }

        return $user;
    }

    /**
     * Logout dan mencabut token pengguna di MDM.
     */
    public function logout(string $token): bool
    {
        $response = Http::acceptJson()
            ->withToken($token)
            ->timeout(15)
            ->post($this->url('auth/logout'));

        return $response->successful();
    }
}
