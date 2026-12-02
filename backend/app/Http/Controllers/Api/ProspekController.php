<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\Interaksi;
use App\Models\ProspekPpdb;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProspekController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = ProspekPpdb::forUser($user)
            ->with([
                'pic:id,name',
                'chatSession:id,kode_sesi,topik,status,last_message_at',
                'interaksi:id,topik_interaksi,status,tanggal_interaksi',
            ])
            ->latest();

        if ($request->filled('tahap')) {
            $query->where('tahap', $request->query('tahap'));
        }

        if ($request->filled('q')) {
            $q = $request->query('q');
            $query->where(function ($sub) use ($q) {
                $sub->where('nama_calon', 'like', "%{$q}%")
                    ->orWhere('asal_sekolah', 'like', "%{$q}%")
                    ->orWhere('kontak', 'like', "%{$q}%");
            });
        }

        return response()->json([
            'status' => 'success',
            'data'   => $query->paginate(30),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'nama_calon'       => 'required|string|max:255',
            'asal_sekolah'     => 'nullable|string|max:255',
            'kontak'           => 'nullable|string|max:100',
            'sumber'           => 'nullable|string|max:50',
            'tahap'            => 'nullable|in:tanya_info,konsultasi,formulir,mendaftar,batal',
            'catatan'          => 'nullable|string',
            'unit_id'          => 'nullable|integer',
            'chat_session_id'  => 'nullable|integer|exists:chat_sessions,id',
            'interaksi_id'     => 'nullable|integer|exists:interaksi,id',
            'jadwal_follow_up' => 'nullable|date',
        ]);

        $unitId = $user->hasRole('humas_unit')
            ? $user->unit_id
            : ($validated['unit_id'] ?? null);

        $sumber = $validated['sumber'] ?? 'Live Chat';

        $prospek = DB::transaction(function () use ($user, $validated, $unitId, $sumber) {
            $interaksiId = $validated['interaksi_id'] ?? null;
            $chatSessionId = $validated['chat_session_id'] ?? null;

            // Buat catatan Interaksi otomatis jika belum tertaut
            if (!$interaksiId) {
                $interaksi = Interaksi::create([
                    'master_user_id'    => $user->id,
                    'unit_id'           => $unitId,
                    'tanggal_interaksi' => now(),
                    'jenis_interaksi'   => 'Informasi PPDB',
                    'topik_interaksi'   => "Prospek PPDB: {$validated['nama_calon']}",
                    'deskripsi'         => $validated['catatan'] ?? "Calon siswa dari {$validated['asal_sekolah']} menanyakan informasi pendaftaran.",
                    'sumber_interaksi'  => $sumber,
                    'status'            => ($validated['tahap'] ?? 'tanya_info') === 'mendaftar' ? 'selesai' : 'perlu_tindak_lanjut',
                ]);
                $interaksiId = $interaksi->id;
            }

            // Jika sumber adalah Live Chat dan belum ada sesi chat, buat sesi chat terkait
            if (stripos($sumber, 'chat') !== false && !$chatSessionId) {
                $session = ChatSession::create([
                    'kode_sesi'        => 'CHAT-PPDB-' . strtoupper(Str::random(6)),
                    'interaksi_id'     => $interaksiId,
                    'unit_id'          => $unitId,
                    'nama_pengirim'    => "Wali {$validated['nama_calon']}",
                    'tipe_pengirim'    => 'Calon Wali Murid',
                    'kontak_pengirim'  => $validated['kontak'] ?? null,
                    'topik'            => "Informasi PPDB — {$validated['nama_calon']}",
                    'assigned_user_id' => $user->id,
                    'status'           => 'berlangsung',
                    'last_message_at'  => now(),
                ]);

                ChatMessage::create([
                    'chat_session_id' => $session->id,
                    'sender_type'     => 'wali_murid',
                    'sender_name'     => "Wali {$validated['nama_calon']}",
                    'pesan'           => $validated['catatan'] ?? "Halo Humas, saya ingin menanyakan informasi pendaftaran siswa baru untuk {$validated['nama_calon']}.",
                    'is_read'         => true,
                ]);

                $chatSessionId = $session->id;
            }

            return ProspekPpdb::create([
                'unit_id'          => $unitId,
                'pic_user_id'      => $user->id,
                'chat_session_id'  => $chatSessionId,
                'interaksi_id'     => $interaksiId,
                'nama_calon'       => $validated['nama_calon'],
                'asal_sekolah'     => $validated['asal_sekolah'] ?? null,
                'kontak'           => $validated['kontak'] ?? null,
                'sumber'           => $sumber,
                'tahap'            => $validated['tahap'] ?? 'tanya_info',
                'catatan'          => $validated['catatan'] ?? null,
                'jadwal_follow_up' => $validated['jadwal_follow_up'] ?? null,
                'status_follow_up' => !empty($validated['jadwal_follow_up']) ? 'terjadwal' : 'belum_dijadwalkan',
            ]);
        });

        return response()->json([
            'status'  => 'success',
            'message' => 'Prospek PPDB berhasil ditambahkan dan tertaut ke interaksi/chat.',
            'data'    => $prospek->load(['pic:id,name', 'chatSession:id,kode_sesi,topik,status', 'interaksi:id,topik_interaksi,status']),
        ], 201);
    }

    public function updateTahap(Request $request, ProspekPpdb $prospek): JsonResponse
    {
        $user = $request->user();

        if ($user->isUnitScope() && $prospek->unit_id !== $user->unit_id) {
            return response()->json(['message' => 'Akses ditolak untuk unit lain.'], 403);
        }

        $validated = $request->validate([
            'tahap'   => 'required|in:tanya_info,konsultasi,formulir,mendaftar,batal',
            'catatan' => 'nullable|string',
        ]);

        $prospek->update($validated);

        if ($prospek->interaksi) {
            $prospek->interaksi->update([
                'status' => in_array($validated['tahap'], ['mendaftar', 'batal'], true) ? 'selesai' : 'perlu_tindak_lanjut',
            ]);
        }

        return response()->json([
            'status'  => 'success',
            'message' => 'Tahap prospek PPDB berhasil diperbarui.',
            'data'    => $prospek->fresh(['pic:id,name', 'chatSession:id,kode_sesi,topik,status', 'interaksi:id,topik_interaksi,status']),
        ]);
    }

    public function updateFollowUp(Request $request, ProspekPpdb $prospek): JsonResponse
    {
        $user = $request->user();

        if ($user->isUnitScope() && $prospek->unit_id !== $user->unit_id) {
            return response()->json(['message' => 'Akses ditolak untuk unit lain.'], 403);
        }

        $validated = $request->validate([
            'jadwal_follow_up'    => 'nullable|date',
            'status_follow_up'    => 'required|in:belum_dijadwalkan,terjadwal,terealisasi,batal',
            'realisasi_follow_up' => 'nullable|string',
        ]);

        $payload = [
            'jadwal_follow_up'    => $validated['jadwal_follow_up'] ?? $prospek->jadwal_follow_up,
            'status_follow_up'    => $validated['status_follow_up'],
            'realisasi_follow_up' => $validated['realisasi_follow_up'] ?? $prospek->realisasi_follow_up,
            'tanggal_realisasi'   => $validated['status_follow_up'] === 'terealisasi' ? now() : $prospek->tanggal_realisasi,
        ];

        $prospek->update($payload);

        if ($prospek->interaksi && !empty($validated['realisasi_follow_up'])) {
            $prospek->interaksi->update([
                'deskripsi' => $validated['realisasi_follow_up'],
                'status'    => $validated['status_follow_up'] === 'terealisasi' ? 'selesai' : 'perlu_tindak_lanjut',
            ]);
        }

        return response()->json([
            'status'  => 'success',
            'message' => 'Jadwal & realisasi follow-up prospek PPDB berhasil disimpan.',
            'data'    => $prospek->fresh(['pic:id,name', 'chatSession:id,kode_sesi,topik,status', 'interaksi:id,topik_interaksi,status']),
        ]);
    }

    public function destroy(Request $request, ProspekPpdb $prospek): JsonResponse
    {
        $user = $request->user();

        if ($user->isUnitScope() && $prospek->unit_id !== $user->unit_id) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $prospek->delete();

        return response()->json([
            'status'  => 'success',
            'message' => 'Prospek PPDB berhasil dihapus.',
        ]);
    }
}
