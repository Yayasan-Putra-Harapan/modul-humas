<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class GantiPasswordController extends Controller
{
    public function update(Request $request)
    {
        $validated = $request->validate([
            'password_lama' => [
                'required',
                'string',
            ],
            'password_baru' => [
                'required',
                'string',
                'confirmed',
                Password::min(8),
            ],
        ]);

        $user = $request->user();

        // Periksa password lama
        if (!Hash::check($validated['password_lama'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Password lama tidak sesuai.',
            ], 422);
        }

        // Simpan password baru dan nonaktifkan kewajiban ganti password
        $user->password = Hash::make($validated['password_baru']);
        $user->wajib_ganti_password = false;
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Password berhasil diperbarui.',
        ]);
    }
}
