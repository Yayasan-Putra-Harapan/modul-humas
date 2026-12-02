<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('perencanaan_kegiatan', function (Blueprint $table) {
            $table->id();
            $table->string('nama_kegiatan');
            $table->text('tujuan')->nullable();
            $table->string('lingkup', 50)->default('unit'); // unit, yayasan, lintas_unit, lintas_unit_besar
            $table->unsignedBigInteger('unit_pengaju_id')->nullable()->index();
            $table->json('unit_terlibat_ids')->nullable();
            $table->date('tanggal_mulai');
            $table->date('tanggal_selesai')->nullable();
            $table->string('pic_name')->nullable();
            $table->unsignedBigInteger('pic_user_id')->nullable();
            $table->decimal('anggaran', 15, 2)->nullable();
            $table->text('deskripsi')->nullable();
            $table->string('status', 30)->default('draft'); // draft, menunggu_persetujuan, disetujui, ditolak, berjalan, selesai
            $table->foreignId('pengaju_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->text('catatan_evaluasi')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('perencanaan_kegiatan');
    }
};
