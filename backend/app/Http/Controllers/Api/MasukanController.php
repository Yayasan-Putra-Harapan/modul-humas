<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Masukan;
use App\Models\Notifikasi;
use App\Models\TindakLanjut;
use App\Services\MasterDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MasukanController extends Controller
{
    /**
     * Menampilkan daftar masukan sesuai cakupan unit pengguna.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = Masukan::forUser($user)
            ->with([
                'interaksi',
                'pemberiArahan:id,name,role',
                'tindakLanjut',
            ])
            ->latest();

        if ($request->filled('status')) {
            $query->where('status_masukan', $request->query('status'));
        }

        if ($request->filled('prioritas')) {
            $query->where('prioritas', $request->query('prioritas'));
        }

        $masukan = $query->paginate(15);

        return response()->json([
            'status' => 'success',
            'data' => $masukan,
        ]);
    }

    /**
     * Menampilkan detail satu masukan dengan proteksi Anti-IDOR.
     */
    public function show(Request $request, Masukan $masukan): JsonResponse
    {
        $user = $request->user();

        $masukan->load(['interaksi', 'pemberiArahan:id,name,role', 'tindakLanjut']);

        if ($user->isUnitScope() && $masukan->interaksi) {
            $allowedUnitIds = $user->hasRole('kepala_sekolah') && $user->unit_id
                ? app(MasterDataService::class)->getSupervisedUnitIdsFor($user->unit_id)
                : [$user->unit_id];

            if (!in_array((int) $masukan->interaksi->unit_id, array_map('intval', $allowedUnitIds), true)) {
                return response()->json([
                    'message' => 'Anda tidak memiliki hak akses untuk melihat masukan dari unit lain.',
                ], 403);
            }
        }

        return response()->json([
            'status' => 'success',
            'data' => $masukan,
        ]);
    }

    /**
     * Mencatat masukan baru dari stakeholder (Humas Unit / Humas Yayasan).
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'interaksi_id' => 'required|exists:interaksi,id',
            'jenis_masukan' => 'required|string|max:50',
            'judul_masukan' => 'required|string|max:255',
            'isi_masukan' => 'required|string',
            'sumber_masukan' => 'required|string|max:100',
            'prioritas' => 'nullable|string|in:rendah,normal,tinggi,mendesak',
        ]);

        $validated['prioritas'] = $validated['prioritas'] ?? 'normal';
        $validated['status_masukan'] = 'baru';

        $masukan = Masukan::create($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Masukan stakeholder berhasil dicatat.',
            'data' => $masukan,
        ], 201);
    }

    /**
     * Memberikan arahan pimpinan atas masukan (Kepala Sekolah untuk unit, Ketua Yayasan untuk yayasan).
     */
    public function giveDirection(Request $request, Masukan $masukan): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'arahan_pimpinan' => 'required|string',
        ]);

        $masukan->load('interaksi');

        // Validasi otoritas pimpinan (Bab 4.4)
        if ($user->hasRole('kepala_sekolah')) {
            $supervisedIds = $user->unit_id
                ? app(MasterDataService::class)->getSupervisedUnitIdsFor($user->unit_id)
                : [];
            if (!$masukan->interaksi || !in_array((int) $masukan->interaksi->unit_id, array_map('intval', $supervisedIds), true)) {
                return response()->json([
                    'message' => 'Kepala Sekolah hanya dapat memberikan arahan pada masukan di unitnya sendiri.',
                ], 403);
            }
        } elseif (!$user->hasRole('ketua_yayasan')) {
            return response()->json([
                'message' => 'Hanya pimpinan (Kepala Sekolah / Ketua Yayasan) yang berwenang memberikan arahan.',
            ], 403);
        }

        $masukan->update([
            'arahan_pimpinan' => $validated['arahan_pimpinan'],
            'pemberi_arahan_user_id' => $user->id,
            'status_masukan' => $masukan->status_masukan === 'baru' ? 'diproses' : $masukan->status_masukan,
        ]);

        if ($masukan->interaksi && $masukan->interaksi->status === 'tercatat') {
            $masukan->interaksi->update(['status' => 'perlu_tindak_lanjut']);
        }

        // Kirim notifikasi ke Humas terkait
        $unitId = $masukan->interaksi?->unit_id;
        if ($unitId) {
            Notifikasi::kirimUntukRole('humas_unit', $unitId, 'Arahan Pimpinan Baru', "Arahan baru untuk masukan: {$masukan->judul_masukan}", 'arahan', "/masukan/{$masukan->id}");
        } else {
            Notifikasi::kirimUntukRole('humas_yayasan', null, 'Arahan Pimpinan Baru', "Arahan baru untuk masukan: {$masukan->judul_masukan}", 'arahan', "/masukan/{$masukan->id}");
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Arahan pimpinan berhasil disimpan.',
            'data' => $masukan->fresh(['pemberiArahan']),
        ]);
    }

    /**
     * Mencatat pelaksanaan tindak lanjut atas masukan (Humas Unit / Humas Yayasan).
     */
    public function storeTindakLanjut(Request $request, Masukan $masukan): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'tanggal_tindak_lanjut' => 'required|date',
            'deskripsi_tindak_lanjut' => 'required|string',
            'hasil_tindak_lanjut' => 'nullable|string',
            'status' => 'required|string|in:proses,selesai',
        ]);

        $tindakLanjut = TindakLanjut::create([
            'masukan_id' => $masukan->id,
            'master_user_id' => $user->id,
            'tanggal_tindak_lanjut' => $validated['tanggal_tindak_lanjut'],
            'deskripsi_tindak_lanjut' => $validated['deskripsi_tindak_lanjut'],
            'hasil_tindak_lanjut' => $validated['hasil_tindak_lanjut'] ?? null,
            'status' => $validated['status'],
        ]);

        // Jika tindak lanjut selesai, perbarui status masukan & interaksi menjadi 'selesai'
        if ($validated['status'] === 'selesai') {
            $masukan->update(['status_masukan' => 'selesai']);
            if ($masukan->interaksi) {
                $masukan->interaksi->update(['status' => 'selesai']);
            }
        } else {
            $masukan->update(['status_masukan' => 'diproses']);
            if ($masukan->interaksi) {
                $masukan->interaksi->update(['status' => 'perlu_tindak_lanjut']);
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Tindak lanjut masukan berhasil dicatat.',
            'data' => $tindakLanjut,
        ], 201);
    }
}
