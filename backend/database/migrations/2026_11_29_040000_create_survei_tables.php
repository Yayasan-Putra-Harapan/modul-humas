<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('survei', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('unit_id')->nullable()->index();
            $table->foreignId('pembuat_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('judul');
            $table->text('deskripsi')->nullable();
            $table->json('pertanyaan'); // [{"id":"q1","teks":"...","tipe":"rating|teks"}]
            $table->string('status', 30)->default('draft'); // draft, aktif, ditutup
            $table->date('tanggal_mulai')->nullable();
            $table->date('tanggal_selesai')->nullable();
            $table->timestamps();
        });

        Schema::create('survei_respon', function (Blueprint $table) {
            $table->id();
            $table->foreignId('survei_id')
                ->constrained('survei')
                ->cascadeOnDelete();
            $table->string('nama_responden');
            $table->unsignedBigInteger('master_stakeholder_id')->nullable();
            $table->json('jawaban'); // {"q1": 5, "q2": "Bagus"}
            $table->decimal('rata_rata_skor', 4, 2)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('survei_respon');
        Schema::dropIfExists('survei');
    }
};
