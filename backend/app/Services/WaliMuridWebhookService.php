<?php

namespace App\Services;

use App\Jobs\KirimWebhookPortalJob;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WaliMuridWebhookService
{
    /**
     * Petakan status ChatSession internal Modul Humas ke status tiket Portal Wali Murid.
     */
    public static function mapSessionStatus(?string $status): string
    {
        return match ($status) {
            'berlangsung' => 'diproses',
            'selesai'     => 'selesai',
            default       => 'baru',
        };
    }

    /**
     * Tentukan apakah konfigurasi webhook HMAC-SHA256 untuk Portal Wali Murid tersedia.
     */
    public function isConfigured(): bool
    {
        return !empty($this->resolveWebhookUrl())
            && !empty(config('services.wali_murid.webhook_secret'));
    }

    /**
     * Cek apakah sesi percakapan ini berasal dari atau terhubung ke Portal Wali Murid v1.
     */
    public function isPortalWalmurSession(ChatSession $session): bool
    {
        return !empty($session->external_wali_ref)
            || str_starts_with((string) $session->kode_sesi, 'PWM-');
    }

    /**
     * Resolve URL webhook tujuan ke endpoint /webhook/humas Portal Wali Murid.
     */
    public function resolveWebhookUrl(): ?string
    {
        $explicit = config('services.wali_murid.webhook_url');
        if (!empty($explicit)) {
            return rtrim((string) $explicit, '/');
        }

        $baseUrl = config('services.wali_murid.base_url');
        if (empty($baseUrl)) {
            return null;
        }

        $trimmed = rtrim((string) $baseUrl, '/');
        if (str_ends_with($trimmed, '/api')) {
            $trimmed = substr($trimmed, 0, -4);
        }

        return $trimmed . '/webhook/humas';
    }

    /**
     * Kirim balasan / pembaruan status ke Portal Wali Murid dengan signature HMAC-SHA256.
     */
    public function sendTicketUpdate(
        string $ticketId,
        string $msgId,
        string $isi,
        ?string $status = null,
        ?\DateTimeInterface $sentAt = null
    ): bool {
        $url = $this->resolveWebhookUrl();
        $secret = (string) config('services.wali_murid.webhook_secret');

        if (empty($url) || empty($secret)) {
            return false;
        }

        $dikirimPada = ($sentAt ?? now())->format(\DateTimeInterface::ATOM);

        if (config('services.wali_murid.webhook_async')) {
            KirimWebhookPortalJob::dispatch($ticketId, $msgId, $isi, $status, $dikirimPada)
                ->afterCommit();

            return true;
        }

        $timestamp = (string) now()->timestamp;
        $payload = array_filter([
            'humas_ticket_id' => Str::limit($ticketId, 64, ''),
            'humas_msg_id'    => Str::limit($msgId, 64, ''),
            'isi'             => Str::limit($isi, 4990, '...'),
            'status'          => $status,
            'dikirim_pada'    => $dikirimPada,
        ], fn ($v) => $v !== null);

        $rawBody = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);

        try {
            $response = Http::acceptJson()
                ->withHeaders([
                    'X-Humas-Timestamp' => $timestamp,
                    'X-Humas-Signature' => $signature,
                ])
                ->timeout(8)
                ->withBody($rawBody, 'application/json')
                ->post($url);

            if (!$response->successful()) {
                Log::warning('Webhook ke Portal Wali Murid gagal', [
                    'ticket_id' => $ticketId,
                    'msg_id'    => $msgId,
                    'status'    => $response->status(),
                    'body'      => Str::limit($response->body(), 300),
                ]);

                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning("Gagal mengirim webhook ke Portal Wali Murid: {$e->getMessage()}", [
                'ticket_id' => $ticketId,
                'msg_id'    => $msgId,
            ]);

            return false;
        }
    }

    /**
     * Kirim pesan ChatMessage ke Portal Wali Murid (memastikan external_msg_id terisi).
     */
    public function sendChatMessage(ChatSession $session, ChatMessage $message): bool
    {
        if (empty($message->external_msg_id)) {
            $message->update([
                'external_msg_id' => 'M-' . (string) Str::ulid(),
            ]);
            $message->refresh();
        }

        return $this->sendTicketUpdate(
            $session->kode_sesi,
            $message->external_msg_id,
            $message->pesan,
            self::mapSessionStatus($session->status),
            $message->created_at
        );
    }
}
