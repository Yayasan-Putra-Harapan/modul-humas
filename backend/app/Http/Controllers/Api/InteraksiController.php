<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Interaksi;
use App\Models\Masukan;
use App\Models\Notifikasi;
use App\Services\MasterDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InteraksiController extends Controller
{
    /**
     * Menampilkan daftar interaksi sesuai cakupan unit pengguna.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = Interaksi::forUser($user)->with('masukan')->latest('tanggal_interaksi');

        if ($request->filled('jenis')) {
            $query->where('jenis_interaksi', $request->query('jenis'));
        }

        if ($request->filled('bidang')) {
            $query->where('bidang_humas', $request->query('bidang'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $interaksi = $query->paginate(15);

        return response()->json([
            'status' => 'success',
            'data' => $interaksi,
        ]);
    }

    /**
     * Menampilkan detail interaksi dengan proteksi Anti-IDOR.
     */
    public function show(Request $request, Interaksi $interaksi): JsonResponse
    {
        $user = $request->user();

        if ($user->isUnitScope()) {
            $allowedUnitIds = $user->hasRole('kepala_sekolah') && $user->unit_id
                ? app(MasterDataService::class)->getSupervisedUnitIdsFor($user->unit_id)
                : [$user->unit_id];

            if (!in_array((int) $interaksi->unit_id, array_map('intval', $allowedUnitIds), true)) {
                return response()->json([
                    'message' => 'Anda tidak memiliki hak akses untuk melihat data interaksi unit lain.',
                ], 403);
            }
        }

        $interaksi->load(['masukan.tindakLanjut.petugas:id,name', 'masukan.pemberiArahan:id,name']);

        return response()->json([
            'status' => 'success',
            'data' => $interaksi,
        ]);
    }

    /**
     * Mencatat interaksi baru dengan stakeholder.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'master_stakeholder_id' => 'nullable|integer',
            'unit_id' => 'nullable|integer',
            'tanggal_interaksi' => 'required|date',
            'jenis_interaksi' => 'required|string|max:100',
            'bidang_humas' => 'nullable|string|max:60',
            'topik_interaksi' => 'required|string|max:255',
            'deskripsi' => 'nullable|string',
            'sumber_interaksi' => 'required|string|max:100',
            'status' => 'nullable|string|in:tercatat,perlu_tindak_lanjut,selesai',
        ]);

        if ($user->hasRole('humas_unit')) {
            $validated['unit_id'] = $user->unit_id;
        }

        $validated['master_user_id'] = $user->id;
        $validated['status'] = $validated['status'] ?? 'tercatat';

        $interaksi = Interaksi::create($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Interaksi dengan stakeholder berhasil dicatat.',
            'data' => $interaksi,
        ], 201);
    }

    /**
     * Memperbarui catatan atau status interaksi.
     */
    public function update(Request $request, Interaksi $interaksi): JsonResponse
    {
        $user = $request->user();

        if ($user->isUnitScope() && $interaksi->unit_id !== $user->unit_id) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $validated = $request->validate([
            'tanggal_interaksi' => 'sometimes|date',
            'jenis_interaksi' => 'sometimes|string|max:100',
            'bidang_humas' => 'nullable|string|max:60',
            'topik_interaksi' => 'sometimes|string|max:255',
            'deskripsi' => 'nullable|string',
            'sumber_interaksi' => 'sometimes|string|max:100',
            'status' => 'sometimes|string|in:tercatat,perlu_tindak_lanjut,selesai',
        ]);

        $interaksi->update($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Data interaksi berhasil diperbarui.',
            'data' => $interaksi->fresh('masukan'),
        ]);
    }

    /**
     * Mengonversi/menautkan interaksi menjadi Masukan untuk ditindaklanjuti.
     */
    public function eskalasiKeMasukan(Request $request, Interaksi $interaksi): JsonResponse
    {
        $user = $request->user();

        if ($user->isUnitScope() && $interaksi->unit_id !== $user->unit_id) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        if ($interaksi->masukan) {
            return response()->json([
                'status' => 'success',
                'message' => 'Interaksi ini sudah tertaut ke data Masukan.',
                'data' => $interaksi->load('masukan'),
            ]);
        }

        $validated = $request->validate([
            'jenis_masukan' => 'nullable|string|max:50',
            'judul_masukan' => 'nullable|string|max:255',
            'isi_masukan' => 'nullable|string',
            'prioritas' => 'nullable|in:rendah,normal,tinggi,mendesak',
        ]);

        $masukan = DB::transaction(function () use ($interaksi, $validated, $user) {
            $m = Masukan::create([
                'interaksi_id'   => $interaksi->id,
                'jenis_masukan'  => $validated['jenis_masukan'] ?? $interaksi->jenis_interaksi,
                'judul_masukan'  => $validated['judul_masukan'] ?? $interaksi->topik_interaksi,
                'isi_masukan'    => $validated['isi_masukan'] ?? ($interaksi->deskripsi ?: $interaksi->topik_interaksi),
                'sumber_masukan' => $interaksi->sumber_interaksi,
                'nama_pengirim'  => $user->name,
                'prioritas'      => $validated['prioritas'] ?? 'normal',
                'status_masukan' => 'baru',
            ]);

            $interaksi->update(['status' => 'perlu_tindak_lanjut']);
            return $m;
        });

        if ($interaksi->unit_id) {
            Notifikasi::kirimUntukRole('kepala_sekolah', $interaksi->unit_id, 'Masukan Baru dari Interaksi', "Masukan baru: {$masukan->judul_masukan}", 'masukan', "/masukan/{$masukan->id}");
        } else {
            Notifikasi::kirimUntukRole('ketua_yayasan', null, 'Masukan Baru dari Interaksi', "Masukan baru: {$masukan->judul_masukan}", 'masukan', "/masukan/{$masukan->id}");
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Interaksi berhasil dieskalasi menjadi Masukan.',
            'data' => $interaksi->fresh(['masukan.tindakLanjut', 'masukan.pemberiArahan:id,name']),
        ], 201);
    }

    /**
     * Menghapus catatan interaksi (Humas Unit terbatas, Humas Yayasan penuh).
     */
    public function destroy(Request $request, Interaksi $interaksi): JsonResponse
    {
        $user = $request->user();

        if ($user->hasRole('humas_unit') && $interaksi->unit_id !== $user->unit_id) {
            return response()->json([
                'message' => 'Humas Unit hanya dapat menghapus data interaksi unitnya sendiri.',
            ], 403);
        }

        $interaksi->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Data interaksi berhasil dihapus.',
        ]);
    }
}
