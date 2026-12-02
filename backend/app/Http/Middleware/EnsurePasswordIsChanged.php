<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordIsChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return $next($request);
        }

        // Aturan ganti password lokal hanya berlaku untuk Admin Modul.
        if (
            $user->hasRole('admin_modul') &&
            $user->wajib_ganti_password
        ) {
            $allowedRoutes = [
                'api/user',
                'api/ganti-password',
            ];

            if (!in_array($request->path(), $allowedRoutes, true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Silakan ganti password terlebih dahulu.',
                    'wajib_ganti_password' => true,
                ], 403);
            }
        }

        return $next($request);
    }
}
