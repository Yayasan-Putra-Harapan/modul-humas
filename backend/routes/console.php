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

Artisan::command('humas:seed-if-empty', function () {
    $this->call('db:seed', ['--class' => Database\Seeders\AdminModulSeeder::class, '--force' => true]);

    $isEmpty = App\Models\Interaksi::count() === 0
        && App\Models\PerencanaanKegiatan::count() === 0
        && App\Models\Publikasi::count() === 0
        && App\Models\Survei::count() === 0
        && App\Models\ProspekPpdb::count() === 0;

    if ($isEmpty) {
        $this->call('db:seed', ['--class' => Database\Seeders\SampleDataSeeder::class, '--force' => true]);
        $this->info('Database transaksi kosong berhasil diisi dengan data awal realistis.');
    } else {
        $this->info('Database sudah memiliki data transaksi; pengisian otomatis dilewati.');
    }
})->purpose('Isi data awal realistis hanya jika seluruh tabel transaksi masih kosong');