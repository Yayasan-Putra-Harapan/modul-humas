<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\Masukan;
use App\Models\Notifikasi;
use App\Models\User;
use App\Services\MasterDataService;
use App\Services\WaliMuridWebhookService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PortalWalmurV1Controller extends Controller
{
    public function __construct(
        private readonly MasterDataService $masterData,
    ) {}
    /**
     * Validasi Bearer token (atau X-Integration-Token) dari Portal Wali Murid.
     */
    private function isAuthorized(Request $request): bool
    {
        $expectedToken = (string) config('services.wali_murid.token');
        if ($expectedToken === '') {
            return false;
        }

        $providedToken = $request->bearerToken() ?: (string) $request->header('X-Integration-Token', '');
        if ($providedToken === '') {
            return false;
        }

        return hash_equals($expectedToken, $providedToken);
    }

    private function unauthorizedResponse(): JsonResponse
    {
        return response()->json([
            'message' => 'Token integrasi Portal Wali Murid tidak valid.',
        ], 401);
    }

    /**
     * GET /api/v1/status — pemeriksaan koneksi (portal:cek-koneksi).
     */
    public function status(Request $request): JsonResponse
    {
        if (!$this->isAuthorized($request)) {
            return $this->unauthorizedResponse();
        }

        return response()->json([
            'status'  => 'ok',
            'layanan' => 'humas',
        ]);
    }

    /**
     * POST /api/v1/tiket — membuat tiket & sesi Live Chat baru dari Portal Wali Murid.
     * Idempoten berdasarkan client_msg_id.
     */
    public function storeTiket(Request $request): JsonResponse
    {
        if (!$this->isAuthorized($request)) {
            return $this->unauthorizedResponse();
        }

        $validated = $request->validate([
            'client_msg_id'    => 'required|string|max:64',
            'kategori'         => 'required|string|max:50',
            'judul'            => 'required|string|max:255',
            'isi'              => 'required|string|max:5000',
            'wali_ref'         => 'required|string|max:64',
            'anak_ref'         => 'nullable|string|max:64',
            'unit_id'          => 'nullable|integer',
            'unit'             => 'nullable|string|max:30',
            'jenjang'          => 'nullable|string|max:30',
            'nama_pengirim'    => 'nullable|string|max:255',
            'kontak_pengirim'  => 'nullable|string|max:100',
            'lampiran'         => 'nullable|array|max:10',
            'lampiran.*.nama'  => 'required_with:lampiran|string|max:255',
            'lampiran.*.mime'  => 'nullable|string|max:100',
            'lampiran.*.ukuran'=> 'nullable|integer|min:0',
        ]);

        // Cek idempotensi berdasarkan client_msg_id
        $existingMsg = ChatMessage::with('session')
            ->where('client_msg_id', $validated['client_msg_id'])
            ->first();

        if ($existingMsg && $existingMsg->session) {
            $msgId = $existingMsg->external_msg_id ?: ('M-' . strtoupper((string) Str::ulid()));
            if (!$existingMsg->external_msg_id) {
                $existingMsg->update(['external_msg_id' => $msgId]);
            }

            return response()->json([
                'ticket_id' => $existingMsg->session->kode_sesi,
                'msg_id'    => $msgId,
            ], 200);
        }

        try {
            $result = DB::transaction(function () use ($validated) {
                // Double-check inside transaction
                $duplicate = ChatMessage::with('session')
                    ->where('client_msg_id', $validated['client_msg_id'])
                    ->lockForUpdate()
                    ->first();

                if ($duplicate && $duplicate->session) {
                    return [
                        'created' => false,
                        'session' => $duplicate->session,
                        'message' => $duplicate,
                    ];
                }

                $kodeSesi = 'PWM-' . strtoupper((string) Str::ulid());
                $msgId    = 'M-' . strtoupper((string) Str::ulid());

                $unitId = $validated['unit_id'] ?? $this->masterData->resolveUnitIdByKode(
                    $validated['unit'] ?? $validated['jenjang'] ?? null
                );

                $waliShort = strtoupper(substr($validated['wali_ref'], 0, 8));
                $namaPengirim = !empty($validated['nama_pengirim'])
                    ? $validated['nama_pengirim']
                    : "Wali Murid (#{$waliShort})";

                $session = ChatSession::create([
                    'kode_sesi'         => $kodeSesi,
                    'unit_id'           => $unitId,
                    'external_wali_ref' => $validated['wali_ref'],
                    'external_anak_ref' => $validated['anak_ref'] ?? null,
                    'nama_pengirim'     => $namaPengirim,
                    'tipe_pengirim'     => 'wali_murid',
                    'kontak_pengirim'   => $validated['kontak_pengirim'] ?? null,
                    'topik'             => $validated['judul'],
                    'kategori'          => $validated['kategori'],
                    'status'            => 'terbuka',
                    'last_message_at'   => now(),
                ]);

                $message = ChatMessage::create([
                    'chat_session_id' => $session->id,
                    'client_msg_id'   => $validated['client_msg_id'],
                    'external_msg_id' => $msgId,
                    'sender_type'     => 'stakeholder',
                    'sender_user_id'  => null,
                    'sender_name'     => $namaPengirim,
                    'pesan'           => $validated['isi'],
                    'lampiran'        => $validated['lampiran'] ?? null,
                    'is_read'         => false,
                ]);

                $interaksi = $session->syncToInteraksi(0);

                // Cek apakah sudah ada Masukan aktif bertopik/judul sama di cakupan unit yang sama
                $normalizedJudul = mb_strtolower(trim($validated['judul']));
                $existingMasukan = Masukan::whereIn('status_masukan', ['baru', 'diproses'])
                    ->whereRaw('LOWER(TRIM(judul_masukan)) = ?', [$normalizedJudul])
                    ->whereHas('interaksi', function ($q) use ($unitId) {
                        if ($unitId === null) {
                            $q->whereNull('unit_id');
                        } else {
                            $q->where('unit_id', (int) $unitId);
                        }
                    })
                    ->latest('id')
                    ->first();

                if ($existingMasukan) {
                    $session->update(['masukan_id' => $existingMasukan->id]);
                } else {
                    $masukan = Masukan::create([
                        'interaksi_id'        => $interaksi->id,
                        'tiket_wali_murid_id' => $kodeSesi,
                        'jenis_masukan'       => ucfirst(strtolower($validated['kategori'])),
                        'judul_masukan'       => $validated['judul'],
                        'isi_masukan'         => $validated['isi'],
                        'sumber_masukan'      => 'Portal Wali Murid',
                        'nama_pengirim'       => $namaPengirim,
                        'kontak_pengirim'     => $validated['kontak_pengirim'] ?? null,
                        'prioritas'           => strtolower($validated['kategori']) === 'darurat' ? 'mendesak' : 'normal',
                        'status_masukan'      => 'baru',
                    ]);

                    $session->update(['masukan_id' => $masukan->id]);
                }

                return [
                    'created' => true,
                    'session' => $session,
                    'message' => $message,
                ];
            });
        } catch (UniqueConstraintViolationException) {
            $duplicate = ChatMessage::with('session')
                ->where('client_msg_id', $validated['client_msg_id'])
                ->firstOrFail();

            return response()->json([
                'ticket_id' => $duplicate->session->kode_sesi,
                'msg_id'    => $duplicate->external_msg_id,
            ], 200);
        }

        /** @var ChatSession $session */
        $session = $result['session'];
        /** @var ChatMessage $message */
        $message = $result['message'];

        if ($result['created']) {
            $hasUnitHumas = !empty($session->unit_id) && User::role('humas_unit')
                ->where('akses_aktif', true)
                ->where('unit_id', (int) $session->unit_id)
                ->exists();

            if ($hasUnitHumas) {
                Notifikasi::kirimUntukRole(
                    'humas_unit',
                    (int) $session->unit_id,
                    'Tiket & Live Chat Portal Wali Murid',
                    "{$session->nama_pengirim}: {$session->topik}",
                    'chat',
                    '/live-chat'
                );
            } else {
                Notifikasi::kirimUntukRole(
                    'humas_yayasan',
                    null,
                    'Tiket & Live Chat Portal Wali Murid',
                    "{$session->nama_pengirim}: {$session->topik}",
                    'chat',
                    '/live-chat'
                );
            }
        }

        return response()->json([
            'ticket_id' => $session->kode_sesi,
            'msg_id'    => $message->external_msg_id,
        ], $result['created'] ? 201 : 200);
    }

    /**
     * POST /api/v1/tiket/{ticketId}/pesan — menerima pesan lanjutan dari Portal Wali Murid.
     * Idempoten berdasarkan client_msg_id.
     */
    public function storePesan(Request $request, string $ticketId): JsonResponse
    {
        if (!$this->isAuthorized($request)) {
            return $this->unauthorizedResponse();
        }

        $validated = $request->validate([
            'client_msg_id'    => 'required|string|max:64',
            'isi'              => 'required|string|max:5000',
            'lampiran'         => 'nullable|array|max:10',
            'lampiran.*.nama'  => 'required_with:lampiran|string|max:255',
            'lampiran.*.mime'  => 'nullable|string|max:100',
            'lampiran.*.ukuran'=> 'nullable|integer|min:0',
        ]);

        $session = ChatSession::where('kode_sesi', $ticketId)->first();
        if (!$session) {
            return response()->json(['message' => 'Tiket tidak ditemukan.'], 404);
        }

        // Idempotensi berdasarkan client_msg_id
        $existingMsg = ChatMessage::where('client_msg_id', $validated['client_msg_id'])->first();
        if ($existingMsg) {
            $msgId = $existingMsg->external_msg_id ?: ('M-' . strtoupper((string) Str::ulid()));
            if (!$existingMsg->external_msg_id) {
                $existingMsg->update(['external_msg_id' => $msgId]);
            }

            return response()->json([
                'msg_id' => $msgId,
            ], 200);
        }

        $message = DB::transaction(function () use ($validated, $session) {
            $duplicate = ChatMessage::where('client_msg_id', $validated['client_msg_id'])
                ->lockForUpdate()
                ->first();

            if ($duplicate) {
                return $duplicate;
            }

            $msgId = 'M-' . strtoupper((string) Str::ulid());

            $created = ChatMessage::create([
                'chat_session_id' => $session->id,
                'client_msg_id'   => $validated['client_msg_id'],
                'external_msg_id' => $msgId,
                'sender_type'     => 'stakeholder',
                'sender_user_id'  => null,
                'sender_name'     => $session->nama_pengirim,
                'pesan'           => $validated['isi'],
                'lampiran'        => $validated['lampiran'] ?? null,
                'is_read'         => false,
            ]);

            $newSessionStatus = $session->status === 'selesai' ? 'terbuka' : $session->status;
            $session->update([
                'status'          => $newSessionStatus,
                'last_message_at' => now(),
            ]);

            $session->syncToInteraksi(0);

            // Jika masukan terkait berstatus selesai, buka kembali agar ditindaklanjuti
            if ($session->masukan_id) {
                Masukan::where('id', $session->masukan_id)
                    ->where('status_masukan', 'selesai')
                    ->update(['status_masukan' => 'diproses']);
            } else {
                Masukan::where('tiket_wali_murid_id', $session->kode_sesi)
                    ->where('status_masukan', 'selesai')
                    ->update(['status_masukan' => 'diproses']);
            }

            return $created;
        });

        // Notifikasi ke petugas yang ditugaskan atau Humas terkait
        if ($session->assigned_user_id) {
            Notifikasi::kirim(
                $session->assigned_user_id,
                'Pesan Baru Portal Wali Murid',
                "{$session->nama_pengirim}: " . Str::limit($validated['isi'], 80),
                'chat',
                '/live-chat'
            );
        } elseif (!empty($session->unit_id)) {
            Notifikasi::kirimUntukRole(
                'humas_unit',
                (int) $session->unit_id,
                'Pesan Baru Portal Wali Murid',
                "{$session->nama_pengirim}: " . Str::limit($validated['isi'], 80),
                'chat',
                '/live-chat'
            );
        } else {
            Notifikasi::kirimUntukRole(
                'humas_yayasan',
                null,
                'Pesan Baru Portal Wali Murid',
                "{$session->nama_pengirim}: " . Str::limit($validated['isi'], 80),
                'chat',
                '/live-chat'
            );
        }

        return response()->json([
            'msg_id' => $message->external_msg_id,
        ], 201);
    }

    /**
     * GET /api/v1/tiket/{ticketId} — sinkronisasi / polling cadangan untuk Portal Wali Murid.
     */
    public function showTiket(Request $request, string $ticketId): JsonResponse
    {
        if (!$this->isAuthorized($request)) {
            return $this->unauthorizedResponse();
        }

        $session = ChatSession::with(['messages' => fn ($q) => $q->orderBy('created_at')->orderBy('id')])
            ->where('kode_sesi', $ticketId)
            ->first();

        if (!$session) {
            return response()->json(['message' => 'Tiket tidak ditemukan.'], 404);
        }

        $pesan = $session->messages
            ->whereIn('sender_type', ['stakeholder', 'humas'])
            ->take(500)
            ->values()
            ->map(function (ChatMessage $msg) {
                $extId = $msg->external_msg_id ?: ('LEGACY-' . $msg->id);
                if (!$msg->external_msg_id) {
                    $msg->update(['external_msg_id' => $extId]);
                }

                return [
                    'msg_id' => Str::limit($extId, 64, ''),
                    'dari'   => $msg->sender_type === 'humas' ? 'humas' : 'wali',
                    'isi'    => Str::limit((string) $msg->pesan, 5000, ''),
                ];
            })
            ->all();

        return response()->json([
            'ticket_id' => Str::limit($session->kode_sesi, 64, ''),
            'status'    => WaliMuridWebhookService::mapSessionStatus($session->status),
            'pesan'     => $pesan,
        ]);
    }
}
