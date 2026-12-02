<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FaqHumas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FaqController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = FaqHumas::forUser($user)->latest();

        if ($request->filled('q')) {
            $q = $request->query('q');
            $query->where(function ($sub) use ($q) {
                $sub->where('pertanyaan', 'like', "%{$q}%")
                    ->orWhere('jawaban', 'like', "%{$q}%")
                    ->orWhere('kategori', 'like', "%{$q}%");
            });
        }

        return response()->json([
            'status' => 'success',
            'data'   => $query->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'kategori'   => 'nullable|string|max:100',
            'pertanyaan' => 'required|string|max:255',
            'jawaban'    => 'required|string',
            'unit_id'    => 'nullable|integer',
        ]);

        $unitId = $user->hasRole('humas_unit')
            ? $user->unit_id
            : ($validated['unit_id'] ?? null);

        $faq = FaqHumas::create([
            'unit_id'         => $unitId,
            'pembuat_user_id' => $user->id,
            'kategori'        => $validated['kategori'] ?? 'Umum',
            'pertanyaan'      => $validated['pertanyaan'],
            'jawaban'         => $validated['jawaban'],
        ]);

        return response()->json([
            'status'  => 'success',
            'message' => 'Template FAQ berhasil disimpan.',
            'data'    => $faq,
        ], 201);
    }

    public function destroy(Request $request, FaqHumas $faq): JsonResponse
    {
        $user = $request->user();

        if ($user->isUnitScope() && $faq->unit_id !== $user->unit_id) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $faq->delete();

        return response()->json([
            'status'  => 'success',
            'message' => 'Template FAQ berhasil dihapus.',
        ]);
    }
}
