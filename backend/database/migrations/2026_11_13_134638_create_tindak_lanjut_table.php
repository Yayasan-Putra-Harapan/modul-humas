
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tindak_lanjut', function (Blueprint $table) {
            $table->id();

            // Relasi ke tabel Masukan
            $table->foreignId('masukan_id')
                ->constrained('masukan')
                ->cascadeOnDelete();

            // Referensi pengguna dari Master Data
            $table->unsignedBigInteger('master_user_id');

            // Informasi tindak lanjut
            $table->dateTime('tanggal_tindak_lanjut');
            $table->text('deskripsi_tindak_lanjut');
            $table->text('hasil_tindak_lanjut')->nullable();
            $table->string('status', 30)->default('proses');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tindak_lanjut');
    }
};
