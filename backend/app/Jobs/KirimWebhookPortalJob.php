<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class KirimWebhookPortalJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    /**
     * Jeda antar percobaan ulang (detik): 1, 5, 15, 30, 60 menit sesuai panduan Portal Wali Murid.
     */
    public function backoff(): array
    {
        return [60, 300, 900, 1800, 3600];
    }

    public function __construct(
        public string $ticketId,
        public string $msgId,
        public string $isi,
        public ?string $status,
        public string $dikirimPada,
    ) {}

    public function handle(): void
    {
        $url = $this->resolveWebhookUrl();
        $secret = (string) config('services.wali_murid.webhook_secret');

        if (empty($url) || empty($secret)) {
            return;
        }

        $timestamp = (string) time();
        $payload = array_filter([
            'humas_ticket_id' => Str::limit($this->ticketId, 64, ''),
            'humas_msg_id'    => Str::limit($this->msgId, 64, ''),
            'isi'             => Str::limit($this->isi, 4990, '...'),
            'status'          => $this->status,
            'dikirim_pada'    => $this->dikirimPada,
        ], fn ($v) => $v !== null);

        $rawBody = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);

        $response = Http::acceptJson()
            ->withHeaders([
                'X-Humas-Timestamp' => $timestamp,
                'X-Humas-Signature' => $signature,
            ])
            ->connectTimeout(5)
            ->timeout(10)
            ->withBody($rawBody, 'application/json')
            ->post($url);

        if ($response->successful()) {
            return;
        }

        // 401/404/422 = kesalahan pengaturan atau data; jangan retry terus-menerus
        if (in_array($response->status(), [401, 404, 422], true)) {
            Log::error('Webhook Portal Wali Murid ditolak', [
                'status'    => $response->status(),
                'ticket_id' => $this->ticketId,
                'msg_id'    => $this->msgId,
                'body'      => Str::limit($response->body(), 300),
            ]);
            $this->fail(new RuntimeException('Webhook portal ditolak: ' . $response->status()));

            return;
        }

        throw new RuntimeException('Portal menjawab ' . $response->status());
    }

    private function resolveWebhookUrl(): ?string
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
}
