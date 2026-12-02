<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checklist_aktivitas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('perencanaan_id')
                ->constrained('perencanaan_kegiatan')
                ->cascadeOnDelete();
            $table->string('judul_tugas');
            $table->string('tahap', 30)->default('persiapan'); // persiapan, pelaksanaan, pasca_kegiatan
            $table->string('penanggung_jawab')->nullable();
            $table->date('batas_waktu')->nullable();
            $table->boolean('is_selesai')->default(false);
            $table->dateTime('selesai_pada')->nullable();
            $table->foreignId('selesai_oleh_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->text('catatan')->nullable();
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checklist_aktivitas');
    }
};
