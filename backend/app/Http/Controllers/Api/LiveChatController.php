<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\Interaksi;
use App\Models\Masukan;
use App\Models\User;
use App\Services\WaliMuridWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class LiveChatController extends Controller
{
    /**
     * Daftar sesi Live Chat sesuai cakupan unit pengguna.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = ChatSession::forUser($user)
            ->with([
                'assignedUser:id,name,role,unit_id',
                'masukan:id,judul_masukan,status_masukan,tiket_wali_murid_id',
                'messages' => fn ($q) => $q->latest()->limit(1),
            ])
            ->withCount([
                'messages as unread_count' => fn ($q) => $q
                    ->where('sender_type', 'stakeholder')
                    ->where('is_read', false),
            ])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id');

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('q')) {
            $q = $request->query('q');
            $query->where(function ($sub) use ($q) {
                $sub->where('nama_pengirim', 'like', "%{$q}%")
                    ->orWhere('topik', 'like', "%{$q}%")
                    ->orWhere('kode_sesi', 'like', "%{$q}%");
            });
        }

        return response()->json([
            'status' => 'success',
            'data'   => $query->paginate(20),
        ]);
    }

    /**
     * Detail percakapan + seluruh riwayat pesan (Anti-IDOR per unit).
     */
    public function show(Request $request, ChatSession $chatSession): JsonResponse
    {
        $user = $request->user();

        if (!$this->canAccessSession($user, $chatSession)) {
            return response()->json([
                'message' => 'Anda tidak memiliki hak akses untuk melihat percakapan unit lain.',
            ], 403);
        }

        // Tandai pesan dari stakeholder sebagai sudah dibaca
        $chatSession->messages()
            ->where('sender_type', 'stakeholder')
            ->where('is_read', false)
            ->update(['is_read' => true]);

        $chatSession->load([
            'assignedUser:id,name,role,unit_id',
            'masukan:id,judul_masukan,status_masukan,tiket_wali_murid_id',
            'messages',
        ]);

        return response()->json([
            'status' => 'success',
            'data'   => $chatSession,
        ]);
    }

    /**
     * Membuat sesi chat baru secara internal (mis. simulasi atau pencatatan awal).
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'nama_pengirim'         => 'required|string|max:255',
            'tipe_pengirim'         => 'nullable|string|in:wali_murid,calon_siswa,masyarakat',
            'kontak_pengirim'       => 'nullable|string|max:100',
            'topik'                 => 'required|string|max:255',
            'unit_id'               => 'nullable|integer',
            'master_stakeholder_id' => 'nullable|integer',
            'pesan_awal'            => 'nullable|string',
        ]);

        $unitId = $user->hasRole('humas_unit')
            ? $user->unit_id
            : ($validated['unit_id'] ?? null);

        $session = ChatSession::create([
            'kode_sesi'             => 'CHAT-' . now()->format('Ymd') . '-' . strtoupper(Str::random(5)),
            'unit_id'               => $unitId,
            'master_stakeholder_id' => $validated['master_stakeholder_id'] ?? null,
            'nama_pengirim'         => $validated['nama_pengirim'],
            'tipe_pengirim'         => $validated['tipe_pengirim'] ?? 'wali_murid',
            'kontak_pengirim'       => $validated['kontak_pengirim'] ?? null,
            'topik'                 => $validated['topik'],
            'assigned_user_id'      => $user->id,
            'status'                => 'berlangsung',
            'last_message_at'       => now(),
        ]);

        if (!empty($validated['pesan_awal'])) {
            ChatMessage::create([
                'chat_session_id' => $session->id,
                'sender_type'     => 'humas',
                'sender_user_id'  => $user->id,
                'sender_name'     => $user->name,
                'pesan'           => $validated['pesan_awal'],
                'is_read'         => true,
            ]);
        }

        // Otomatis catat sesi baru ke tabel Interaksi
        $session->syncToInteraksi($user->id);

        return response()->json([
            'status'  => 'success',
            'message' => 'Sesi percakapan berhasil dibuat & dicatat ke Interaksi.',
            'data'    => $session->fresh(['assignedUser:id,name,role,unit_id', 'messages', 'interaksi']),
        ], 201);
    }

    /**
     * Mengirim balasan pesan oleh Humas.
     */
    public function sendMessage(Request $request, ChatSession $chatSession): JsonResponse
    {
        $user = $request->user();

        if (!$this->canAccessSession($user, $chatSession)) {
            return response()->json(['message' => 'Akses ditolak untuk unit lain.'], 403);
        }

        $validated = $request->validate([
            'pesan' => 'required|string',
        ]);

        $message = ChatMessage::create([
            'chat_session_id' => $chatSession->id,
            'external_msg_id' => 'M-' . strtoupper((string) Str::ulid()),
            'sender_type'     => 'humas',
            'sender_user_id'  => $user->id,
            'sender_name'     => $user->name,
            'pesan'           => $validated['pesan'],
            'is_read'         => true,
        ]);

        $chatSession->update([
            'status'           => $chatSession->status === 'terbuka' ? 'berlangsung' : $chatSession->status,
            'assigned_user_id' => $chatSession->assigned_user_id ?? $user->id,
            'last_message_at'  => now(),
        ]);

        if ($chatSession->masukan_id) {
            Masukan::where('id', $chatSession->masukan_id)
                ->where('status_masukan', 'baru')
                ->update(['status_masukan' => 'diproses']);
        } else {
            Masukan::where('tiket_wali_murid_id', $chatSession->kode_sesi)
                ->where('status_masukan', 'baru')
                ->update(['status_masukan' => 'diproses']);
        }

        // Sinkronkan isi percakapan terbaru ke Interaksi
        $chatSession->syncToInteraksi($user->id);

        // Kirim notifikasi balasan ke Portal Wali Murid (Webhook HMAC v1 atau endpoint legacy)
        $webhook = app(WaliMuridWebhookService::class);
        if ($webhook->isPortalWalmurSession($chatSession)) {
            $webhook->sendChatMessage($chatSession, $message);
        } else {
            $this->notifyWaliMurid($chatSession, $message);
        }

        return response()->json([
            'status'  => 'success',
            'message' => 'Pesan berhasil dikirim.',
            'data'    => $message,
        ], 201);
    }

    /**
     * Menugaskan percakapan ke petugas Humas tertentu (khusus Humas Yayasan / Admin).
     */
    public function assign(Request $request, ChatSession $chatSession): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'assigned_user_id' => 'required|exists:users,id',
        ]);

        $assignee = User::findOrFail($validated['assigned_user_id']);

        $chatSession->update([
            'assigned_user_id' => $assignee->id,
            'unit_id'          => $assignee->unit_id ?? $chatSession->unit_id,
            'status'           => $chatSession->status === 'terbuka' ? 'berlangsung' : $chatSession->status,
            'last_message_at'  => now(),
        ]);

        ChatMessage::create([
            'chat_session_id' => $chatSession->id,
            'sender_type'     => 'sistem',
            'sender_user_id'  => $user->id,
            'sender_name'     => 'Sistem',
            'pesan'           => "Percakapan ditugaskan ke {$assignee->name} oleh {$user->name}.",
            'is_read'         => true,
        ]);

        return response()->json([
            'status'  => 'success',
            'message' => "Percakapan berhasil ditugaskan ke {$assignee->name}.",
            'data'    => $chatSession->fresh(['assignedUser:id,name,role,unit_id', 'messages']),
        ]);
    }

    /**
     * Mengambil alih percakapan (khusus Humas Yayasan).
     */
    public function takeOver(Request $request, ChatSession $chatSession): JsonResponse
    {
        $user = $request->user();

        $chatSession->update([
            'assigned_user_id' => $user->id,
            'status'           => 'berlangsung',
            'last_message_at'  => now(),
        ]);

        ChatMessage::create([
            'chat_session_id' => $chatSession->id,
            'sender_type'     => 'sistem',
            'sender_user_id'  => $user->id,
            'sender_name'     => 'Sistem',
            'pesan'           => "Percakapan diambil alih oleh {$user->name} (Humas Yayasan).",
            'is_read'         => true,
        ]);

        return response()->json([
            'status'  => 'success',
            'message' => 'Percakapan berhasil diambil alih.',
            'data'    => $chatSession->fresh(['assignedUser:id,name,role,unit_id', 'messages']),
        ]);
    }

    /**
     * Menutup sesi percakapan.
     */
    public function tutup(Request $request, ChatSession $chatSession): JsonResponse
    {
        $user = $request->user();

        if (!$this->canAccessSession($user, $chatSession)) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $chatSession->update([
            'status'          => 'selesai',
            'last_message_at' => now(),
        ]);

        $penutup = "Sesi percakapan ditutup oleh {$user->name}.";

        ChatMessage::create([
            'chat_session_id' => $chatSession->id,
            'sender_type'     => 'sistem',
            'sender_user_id'  => $user->id,
            'sender_name'     => 'Sistem',
            'pesan'           => $penutup,
            'is_read'         => true,
        ]);

        $masukan = $chatSession->masukan
            ?? Masukan::where('tiket_wali_murid_id', $chatSession->kode_sesi)->first();
        if ($masukan) {
            $masihTerbuka = ChatSession::where('masukan_id', $masukan->id)
                ->where('status', '!=', 'selesai')
                ->exists();

            if (!$masihTerbuka) {
                $masukan->update(['status_masukan' => 'selesai']);
                if ($masukan->interaksi) {
                    $masukan->interaksi->update(['status' => 'selesai']);
                }
            }
        }

        $webhook = app(WaliMuridWebhookService::class);
        if ($webhook->isPortalWalmurSession($chatSession)) {
            $webhook->sendTicketUpdate(
                $chatSession->kode_sesi,
                'CLOSE-' . $chatSession->id . '-' . now()->timestamp,
                $penutup,
                'selesai',
                now()
            );
        }

        return response()->json([
            'status'  => 'success',
            'message' => 'Sesi percakapan berhasil ditutup.',
            'data'    => $chatSession->fresh(['assignedUser:id,name,role,unit_id', 'masukan:id,judul_masukan,status_masukan,tiket_wali_murid_id', 'messages']),
        ]);
    }

    /**
     * Mengonversi sesi Live Chat menjadi catatan Interaksi, Masukan baru, atau menggabungkannya ke Masukan yang sudah ada.
     */
    public function konversi(Request $request, ChatSession $chatSession): JsonResponse
    {
        $user = $request->user();

        if (!$this->canAccessSession($user, $chatSession)) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $validated = $request->validate([
            'target'        => 'required|in:interaksi,masukan',
            'masukan_id'    => 'nullable|integer|exists:masukan,id',
            'jenis_masukan' => 'nullable|string|max:50',
            'prioritas'     => 'nullable|in:rendah,normal,tinggi,mendesak',
        ]);

        // Validasi akses unit jika menggabungkan ke Masukan induk yang sudah ada
        $targetMasukan = null;
        if (!empty($validated['masukan_id'])) {
            $targetMasukan = Masukan::with('interaksi')->findOrFail((int) $validated['masukan_id']);
            if ($user->isUnitScope() && $targetMasukan->interaksi && $targetMasukan->interaksi->unit_id !== $user->unit_id) {
                return response()->json(['message' => 'Tidak berhak menggabungkan ke masukan unit lain.'], 403);
            }
        }

        $ringkasanPesan = $chatSession->messages()
            ->whereIn('sender_type', ['stakeholder', 'humas'])
            ->get()
            ->map(fn ($m) => "[{$m->sender_name}]: {$m->pesan}")
            ->implode("\n");

        $result = DB::transaction(function () use ($user, $chatSession, $validated, $ringkasanPesan, $targetMasukan) {
            // Gunakan kembali Interaksi yang sudah tersinkronisasi agar tidak duplikat
            $interaksi = $chatSession->syncToInteraksi($user->id);

            $masukan = null;
            $sistemPesan = null;

            if ($validated['target'] === 'masukan') {
                if ($targetMasukan) {
                    $oldMasukan = $chatSession->masukan;

                    $chatSession->update(['masukan_id' => $targetMasukan->id]);
                    if ($targetMasukan->status_masukan === 'selesai' && $chatSession->status !== 'selesai') {
                        $targetMasukan->update(['status_masukan' => 'diproses']);
                    }

                    // Bersihkan Masukan otomatis lama jika belum ditindaklanjuti dan tidak dipakai sesi lain
                    if (
                        $oldMasukan &&
                        $oldMasukan->id !== $targetMasukan->id &&
                        !ChatSession::where('masukan_id', $oldMasukan->id)->exists() &&
                        empty($oldMasukan->arahan_pimpinan) &&
                        !$oldMasukan->tindakLanjut()->exists()
                    ) {
                        $oldMasukan->delete();
                    }

                    $masukan = $targetMasukan->fresh();
                    $sistemPesan = "Percakapan digabungkan ke Masukan #{$masukan->id} ({$masukan->judul_masukan}) oleh {$user->name}.";
                } else {
                    $masukan = $chatSession->masukan
                        ?? $interaksi->masukan
                        ?? Masukan::create([
                            'interaksi_id'        => $interaksi->id,
                            'tiket_wali_murid_id' => str_starts_with((string) $chatSession->kode_sesi, 'PWM-') ? $chatSession->kode_sesi : null,
                            'jenis_masukan'       => $validated['jenis_masukan'] ?? 'Keluhan',
                            'judul_masukan'       => $chatSession->topik,
                            'isi_masukan'         => $ringkasanPesan ?: $chatSession->topik,
                            'sumber_masukan'      => str_starts_with((string) $chatSession->kode_sesi, 'PWM-') ? 'Portal Wali Murid' : 'Live Chat',
                            'nama_pengirim'       => $chatSession->nama_pengirim,
                            'kontak_pengirim'     => $chatSession->kontak_pengirim,
                            'prioritas'           => $validated['prioritas'] ?? 'normal',
                            'status_masukan'      => 'baru',
                        ]);

                    if (!$chatSession->masukan_id) {
                        $chatSession->update(['masukan_id' => $masukan->id]);
                    }

                    $interaksi->update(['status' => 'perlu_tindak_lanjut']);
                    $sistemPesan = "Percakapan dikonversi ke Masukan & Tindak Lanjut oleh {$user->name}.";
                }
            } else {
                $sistemPesan = "Percakapan dikonversi ke Catatan Interaksi oleh {$user->name}.";
            }

            ChatMessage::create([
                'chat_session_id' => $chatSession->id,
                'sender_type'     => 'sistem',
                'sender_user_id'  => $user->id,
                'sender_name'     => 'Sistem',
                'pesan'           => $sistemPesan,
                'is_read'         => true,
            ]);

            return ['interaksi' => $interaksi, 'masukan' => $masukan];
        });

        return response()->json([
            'status'  => 'success',
            'message' => 'Percakapan berhasil dikonversi.',
            'data'    => $result,
        ], 201);
    }

    /**
     * Daftar petugas Humas yang tersedia untuk fitur Assign.
     */
    public function petugasList(): JsonResponse
    {
        $petugas = User::role(['humas_unit', 'humas_yayasan'])
            ->select('id', 'name', 'email', 'role', 'unit_id')
            ->orderBy('name')
            ->get();

        return response()->json([
            'status' => 'success',
            'data'   => $petugas,
        ]);
    }

    /**
     * Kirim balasan Live Chat ke webhook Modul Wali Murid (jika base_url dikonfigurasi).
     */
    private function notifyWaliMurid(ChatSession $session, ChatMessage $message): void
    {
        $baseUrl = config('services.wali_murid.base_url');
        $token   = config('services.wali_murid.token');

        if (empty($baseUrl)) {
            return;
        }

        try {
            Http::acceptJson()
                ->withHeaders(['X-Integration-Token' => $token])
                ->timeout(5)
                ->post(rtrim($baseUrl, '/') . '/integrasi/humas/chat-balasan', [
                    'kode_sesi'   => $session->kode_sesi,
                    'status'      => $session->status,
                    'sender_name' => $message->sender_name,
                    'pesan'       => $message->pesan,
                    'sent_at'     => $message->created_at?->toIso8601String(),
                ]);
        } catch (\Throwable $e) {
            Log::warning("Gagal mengirim balasan chat ke Modul Wali Murid: {$e->getMessage()}");
        }
    }

    private function canAccessSession(User $user, ChatSession $session): bool
    {
        if ($user->isYayasanScope() || $user->can('chat.view_all')) {
            return true;
        }

        return $session->unit_id === $user->unit_id
            || $session->assigned_user_id === $user->id;
    }
}
