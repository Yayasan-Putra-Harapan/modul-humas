<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Survei;
use App\Models\SurveiRespon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SurveiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = Survei::forUser($user)
            ->with('pembuat:id,name,role')
            ->withCount('respon')
            ->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        return response()->json([
            'status' => 'success',
            'data'   => $query->paginate(15),
        ]);
    }

    public function show(Request $request, Survei $survei): JsonResponse
    {
        $user = $request->user();

        if ($user->isUnitScope() && $survei->unit_id !== $user->unit_id) {
            return response()->json(['message' => 'Akses ditolak untuk survei unit lain.'], 403);
        }

        return response()->json([
            'status' => 'success',
            'data'   => $survei->load('pembuat:id,name,role')->loadCount('respon'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'judul'           => 'required|string|max:255',
            'deskripsi'       => 'nullable|string',
            'unit_id'         => 'nullable|integer',
            'pertanyaan'      => 'required|array|min:1',
            'pertanyaan.*.id' => 'required|string',
            'pertanyaan.*.teks' => 'required|string',
            'pertanyaan.*.tipe' => 'required|in:rating,teks',
            'status'          => 'nullable|in:draft,aktif,ditutup',
            'tanggal_mulai'   => 'nullable|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
        ]);

        $unitId = $user->hasRole('humas_unit')
            ? $user->unit_id
            : ($validated['unit_id'] ?? null);

        $survei = Survei::create([
            'unit_id'         => $unitId,
            'pembuat_user_id' => $user->id,
            'judul'           => $validated['judul'],
            'deskripsi'       => $validated['deskripsi'] ?? null,
            'pertanyaan'      => $validated['pertanyaan'],
            'status'          => $validated['status'] ?? 'aktif',
            'tanggal_mulai'   => $validated['tanggal_mulai'] ?? null,
            'tanggal_selesai' => $validated['tanggal_selesai'] ?? null,
        ]);

        return response()->json([
            'status'  => 'success',
            'message' => 'Survei berhasil dibuat.',
            'data'    => $survei,
        ], 201);
    }

    public function update(Request $request, Survei $survei): JsonResponse
    {
        $user = $request->user();

        if ($user->isUnitScope() && $survei->unit_id !== $user->unit_id) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $validated = $request->validate([
            'judul'           => 'sometimes|string|max:255',
            'deskripsi'       => 'nullable|string',
            'pertanyaan'      => 'sometimes|array|min:1',
            'status'          => 'sometimes|in:draft,aktif,ditutup',
            'tanggal_mulai'   => 'nullable|date',
            'tanggal_selesai' => 'nullable|date',
        ]);

        $survei->update($validated);

        return response()->json([
            'status'  => 'success',
            'message' => 'Survei berhasil diperbarui.',
            'data'    => $survei,
        ]);
    }

    public function destroy(Request $request, Survei $survei): JsonResponse
    {
        $user = $request->user();

        if ($user->isUnitScope() && $survei->unit_id !== $user->unit_id) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $survei->delete();

        return response()->json([
            'status'  => 'success',
            'message' => 'Survei berhasil dihapus.',
        ]);
    }

    /**
     * Mengirimkan respon survei dari responden/stakeholder.
     */
    public function submitRespon(Request $request, Survei $survei): JsonResponse
    {
        if ($survei->status !== 'aktif') {
            return response()->json(['message' => 'Survei ini sudah tidak aktif.'], 422);
        }

        $validated = $request->validate([
            'nama_responden'        => 'required|string|max:255',
            'master_stakeholder_id' => 'nullable|integer',
            'jawaban'               => 'required|array',
        ]);

        $respon = $survei->catatRespon(
            $validated['nama_responden'],
            $validated['jawaban'],
            $validated['master_stakeholder_id'] ?? null,
            'Portal Internal',
            $request->user()?->id
        );

        return response()->json([
            'status'  => 'success',
            'message' => 'Terima kasih, respon survei berhasil disimpan dan disinkronkan.',
            'data'    => $respon,
        ], 201);
    }

    /**
     * Melihat rekap hasil survei (terproteksi permission:survei.view_results & Anti-IDOR).
     */
    public function hasil(Request $request, Survei $survei): JsonResponse
    {
        $user = $request->user();

        if ($user->isUnitScope() && $survei->unit_id !== $user->unit_id) {
            return response()->json(['message' => 'Akses ditolak untuk melihat hasil survei unit lain.'], 403);
        }

        $respons = $survei->respon()->latest()->get();
        $skorRataRata = $respons->whereNotNull('rata_rata_skor')->avg('rata_rata_skor');

        $rekapPertanyaan = collect($survei->pertanyaan ?? [])->map(function ($p) use ($respons) {
            $id = $p['id'];
            if (($p['tipe'] ?? '') === 'rating') {
                $nilai = $respons->map(fn ($r) => $r->jawaban[$id] ?? null)
                    ->filter(fn ($v) => is_numeric($v))
                    ->map(fn ($v) => (float) $v);

                return [
                    'id'              => $id,
                    'teks'            => $p['teks'],
                    'tipe'            => 'rating',
                    'jumlah_jawaban'  => $nilai->count(),
                    'rata_rata'       => $nilai->isNotEmpty() ? round($nilai->avg(), 2) : null,
                ];
            }

            $jawabanTeks = $respons->map(fn ($r) => $r->jawaban[$id] ?? null)
                ->filter(fn ($v) => is_string($v) && trim($v) !== '')
                ->values();

            return [
                'id'             => $id,
                'teks'           => $p['teks'],
                'tipe'           => 'teks',
                'jumlah_jawaban' => $jawabanTeks->count(),
                'rata_rata'      => null,
            ];
        })->values();

        return response()->json([
            'status' => 'success',
            'data'   => [
                'survei'           => $survei,
                'total_respon'     => $respons->count(),
                'rata_rata_skor'   => $skorRataRata !== null ? round($skorRataRata, 2) : null,
                'rekap_pertanyaan' => $rekapPertanyaan,
                'respon'           => $respons,
            ],
        ]);
    }
}
