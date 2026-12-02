<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('persetujuan_publikasi', function (Blueprint $table) {
            $table->id();

            // Publikasi yang diajukan
            $table->foreignId('publikasi_id')
                ->constrained('publikasi')
                ->cascadeOnDelete();

            // Kepala Sekolah yang memberikan persetujuan
            // Mengacu pada ID karyawan dari MDM
            $table->unsignedBigInteger('master_user_id');

            // Status persetujuan
            $table->string('status_persetujuan', 30)
                ->default('menunggu');

            // Catatan dari pihak yang menyetujui
            $table->text('catatan')->nullable();

            // Waktu keputusan diberikan
            $table->timestamp('tanggal_persetujuan')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('persetujuan_publikasi');
    }
};
