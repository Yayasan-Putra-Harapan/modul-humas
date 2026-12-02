<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publikasi', function (Blueprint $table) {
            $table->id();

            // Informasi publikasi
            $table->string('judul_publikasi');
            $table->text('isi_publikasi');
            $table->string('jenis_publikasi', 100);

            // Referensi unit dari MDM
            $table->unsignedBigInteger('unit_pengaju_id');
            $table->unsignedBigInteger('cakupan_unit_id');

            // Pembuat publikasi dari MDM
            $table->unsignedBigInteger('master_user_id');

            // Status publikasi
            $table->string('status_publikasi', 30)
                ->default('menunggu_persetujuan');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publikasi');
    }
};
