<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
use Illuminate\Support\Facades\Http;

Artisan::command('mdm:test', function () {
    $response = Http::acceptJson()
        ->withToken(config('services.mdm.token'))
        ->get(config('services.mdm.base_url') . '/orang-tua');

    $this->info('HTTP Status: ' . $response->status());

    if ($response->successful()) {
        $this->info('Koneksi MDM berhasil!');
        $this->info('Jumlah data: ' . count($response->json('data', [])));
    } else {
        $this->error('Koneksi MDM gagal.');
        $this->line($response->body());
    }
});