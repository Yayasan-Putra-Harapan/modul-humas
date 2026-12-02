<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\Interaksi;
use App\Models\Masukan;
use App\Models\Notifikasi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WaliMuridIntegrasiController extends Controller
{
    /**
     * Memeriksa otorisasi permintaan integrasi:
     * Menerima header X-Integration-Token yang valid ATAU pengguna Sanctum yang terautentikasi.
     */
    private function isAuthorized(Request $request): bool
    {
        $expectedToken = config('services.wali_murid.token');
        $providedToken = $request->header('X-Integration-Token');

        if ($expectedToken && $providedToken && hash_equals($expectedToken, $providedToken)) {
            return true;
        }

        return auth('sanctum')->check();
    }

    /**
     * Menerima penerusan tiket dari Modul Wali Murid menjadi Interaksi + Masukan (Bab 4.4).
     * Idempoten berdasarkan tiket_wali_murid_id.
     */
    public function terimaTiket(Request $request): JsonResponse
    {
        if (!$this->isAuthorized($request)) {
            return response()->json(['message' => 'Token integrasi tidak valid atau tidak terautentikasi.'], 401);
        }

        $validated = $request->validate([
            'tiket_wali_murid_id'   => 'required|string|max:100',
            'unit_id'               => 'nullable|integer',
            'master_stakeholder_id' => 'nullable|integer',
            'nama_pengirim'         => 'required|string|max:255',
            'kontak_pengirim'       => 'nullable|string|max:100',
            'jenis_masukan'         => 'nullable|string|max:50',
            'judul_masukan'         => 'required|string|max:255',
            'isi_masukan'           => 'required|string',
            'prioritas'             => 'nullable|string|in:rendah,normal,tinggi,mendesak',
        ]);

        // Cek idempotensi agar tiket yang sama tidak dibuat ganda
        $existing = Masukan::where('tiket_wali_murid_id', $validated['tiket_wali_murid_id'])->first();
        if ($existing) {
            return response()->json([
                'status'  => 'success',
                'message' => 'Tiket sudah pernah diteruskan sebelumnya.',
                'data'    => $existing->load('interaksi'),
            ], 200);
        }

        $masukan = DB::transaction(function () use ($validated, $request) {
            $userId = auth('sanctum')->id() ?? 0;

            $interaksi = Interaksi::create([
                'master_stakeholder_id' => $validated['master_stakeholder_id'] ?? null,
                'master_user_id'        => $userId,
                'unit_id'               => $validated['unit_id'] ?? null,
                'tanggal_interaksi'     => now(),
                'jenis_interaksi'       => 'Tiket Wali Murid',
                'topik_interaksi'       => $validated['judul_masukan'],
                'deskripsi'             => "Tiket diteruskan dari Modul Wali Murid oleh {$validated['nama_pengirim']}.",
                'sumber_interaksi'      => 'Modul Wali Murid',
            ]);

            return Masukan::create([
                'interaksi_id'        => $interaksi->id,
                'tiket_wali_murid_id' => $validated['tiket_wali_murid_id'],
                'jenis_masukan'       => $validated['jenis_masukan'] ?? 'Keluhan',
                'judul_masukan'       => $validated['judul_masukan'],
                'isi_masukan'         => $validated['isi_masukan'],
                'sumber_masukan'      => 'Modul Wali Murid',
                'nama_pengirim'       => $validated['nama_pengirim'],
                'kontak_pengirim'     => $validated['kontak_pengirim'] ?? null,
                'prioritas'           => $validated['prioritas'] ?? 'normal',
                'status_masukan'      => 'baru',
            ]);
        });

        // Kirim notifikasi tiket masuk ke Humas terkait
        if (!empty($validated['unit_id'])) {
            Notifikasi::kirimUntukRole('humas_unit', (int) $validated['unit_id'], 'Tiket Wali Murid Baru', "Tiket dari {$validated['nama_pengirim']}: {$validated['judul_masukan']}", 'masukan', "/masukan/{$masukan->id}");
        } else {
            Notifikasi::kirimUntukRole('humas_yayasan', null, 'Tiket Wali Murid Baru', "Tiket dari {$validated['nama_pengirim']}: {$validated['judul_masukan']}", 'masukan', "/masukan/{$masukan->id}");
        }

        return response()->json([
            'status'  => 'success',
            'message' => 'Tiket Wali Murid berhasil diteruskan ke Modul Humas.',
            'data'    => $masukan->load('interaksi'),
        ], 201);
    }

    /**
     * Mengambil status penanganan tiket untuk ditampilkan kembali di Modul Wali Murid.
     */
    public function statusTiket(Request $request, string $tiketId): JsonResponse
    {
        if (!$this->isAuthorized($request)) {
            return response()->json(['message' => 'Token integrasi tidak valid atau tidak terautentikasi.'], 401);
        }

        $masukan = Masukan::where('tiket_wali_murid_id', $tiketId)
            ->with(['tindakLanjut', 'interaksi'])
            ->first();

        if (!$masukan) {
            return response()->json(['message' => 'Tiket tidak ditemukan di Modul Humas.'], 404);
        }

        return response()->json([
            'status' => 'success',
            'data'   => [
                'tiket_wali_murid_id' => $masukan->tiket_wali_murid_id,
                'masukan_id'          => $masukan->id,
                'status_masukan'      => $masukan->status_masukan,
                'arahan_pimpinan'     => $masukan->arahan_pimpinan,
                'tindak_lanjut'       => $masukan->tindakLanjut->map(fn ($tl) => [
                    'tanggal' => $tl->tanggal_tindak_lanjut,
                    'catatan' => $tl->catatan_tindak_lanjut,
                    'status'  => $tl->status_tindak_lanjut,
                ]),
                'updated_at'          => $masukan->updated_at,
            ],
        ]);
    }

    /**
     * Menerima pesan Live Chat masuk dari Modul Wali Murid / stakeholder eksternal.
     */
    public function terimaPesanChat(Request $request): JsonResponse
    {
        if (!$this->isAuthorized($request)) {
            return response()->json(['message' => 'Token integrasi tidak valid atau tidak terautentikasi.'], 401);
        }

        $validated = $request->validate([
            'kode_sesi'             => 'nullable|string|max:50',
            'unit_id'               => 'nullable|integer',
            'master_stakeholder_id' => 'nullable|integer',
            'nama_pengirim'         => 'required|string|max:255',
            'tipe_pengirim'         => 'nullable|string|in:wali_murid,calon_siswa,masyarakat',
            'kontak_pengirim'       => 'nullable|string|max:100',
            'topik'                 => 'nullable|string|max:255',
            'pesan'                 => 'required|string',
        ]);

        $result = DB::transaction(function () use ($validated) {
            $session = null;
            if (!empty($validated['kode_sesi'])) {
                $session = ChatSession::where('kode_sesi', $validated['kode_sesi'])->first();
            }

            $isNew = false;
            if (!$session) {
                $isNew = true;
                $session = ChatSession::create([
                    'kode_sesi'             => $validated['kode_sesi'] ?? ('CHAT-' . now()->format('Ymd') . '-' . strtoupper(Str::random(5))),
                    'unit_id'               => $validated['unit_id'] ?? null,
                    'master_stakeholder_id' => $validated['master_stakeholder_id'] ?? null,
                    'nama_pengirim'         => $validated['nama_pengirim'],
                    'tipe_pengirim'         => $validated['tipe_pengirim'] ?? 'wali_murid',
                    'kontak_pengirim'       => $validated['kontak_pengirim'] ?? null,
                    'topik'                 => $validated['topik'] ?? 'Pertanyaan Wali Murid',
                    'status'                => 'terbuka',
                    'last_message_at'       => now(),
                ]);
            } else {
                $session->update([
                    'status'          => $session->status === 'selesai' ? 'terbuka' : $session->status,
                    'last_message_at' => now(),
                ]);
            }

            $message = ChatMessage::create([
                'chat_session_id' => $session->id,
                'sender_type'     => 'stakeholder',
                'sender_user_id'  => null,
                'sender_name'     => $validated['nama_pengirim'],
                'pesan'           => $validated['pesan'],
                'is_read'         => false,
            ]);

            // Otomatis catat & sinkronkan ke tabel Interaksi
            $session->syncToInteraksi();

            return compact('session', 'message', 'isNew');
        });

        return response()->json([
            'status'  => 'success',
            'message' => $result['isNew'] ? 'Sesi chat baru dibuat & dicatat ke Interaksi.' : 'Pesan berhasil ditambahkan.',
            'data'    => [
                'session' => $result['session']->fresh(['messages', 'interaksi']),
                'message' => $result['message'],
            ],
        ], $result['isNew'] ? 201 : 200);
    }

    /**
     * Endpoint untuk Modul Wali Murid menarik (pull) riwayat pesan & status sesi chat.
     */
    public function riwayatChat(Request $request, string $kodeSesi): JsonResponse
    {
        if (!$this->isAuthorized($request)) {
            return response()->json(['message' => 'Token integrasi tidak valid atau tidak terautentikasi.'], 401);
        }

        $session = ChatSession::where('kode_sesi', $kodeSesi)
            ->with(['messages', 'assignedUser:id,name,role'])
            ->first();

        if (!$session) {
            return response()->json(['message' => 'Sesi chat tidak ditemukan.'], 404);
        }

        return response()->json([
            'status' => 'success',
            'data'   => [
                'kode_sesi'       => $session->kode_sesi,
                'interaksi_id'    => $session->interaksi_id,
                'status'          => $session->status,
                'assigned_user'   => $session->assignedUser?->name,
                'last_message_at' => $session->last_message_at,
                'messages'        => $session->messages->map(fn ($m) => [
                    'id'          => $m->id,
                    'sender_type' => $m->sender_type,
                    'sender_name' => $m->sender_name,
                    'pesan'       => $m->pesan,
                    'created_at'  => $m->created_at,
                ]),
            ],
        ]);
    }
}
