<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('persetujuan_perencanaan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('perencanaan_id')
                ->constrained('perencanaan_kegiatan')
                ->cascadeOnDelete();
            $table->foreignId('pejabat_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('peran_pejabat', 50); // kepala_sekolah, ketua_yayasan
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->string('status_persetujuan', 30)->default('menunggu'); // menunggu, disetujui, ditolak
            $table->text('catatan')->nullable();
            $table->dateTime('tanggal_persetujuan')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('persetujuan_perencanaan');
    }
};
